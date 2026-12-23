<?php

namespace App\Services\MobileApps;

use App\Models\MobileAppIntegration;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FonimoApiService
{
    public function credentials(): array
    {
        $credentials = MobileAppIntegration::find('fonimo')?->credentials;
        if (! self::hasCredentials($credentials)) {
            throw ValidationException::withMessages(['provider' => __('Configure the mobile app integration first.')]);
        }

        return $credentials;
    }

    public static function hasCredentials(?array $credentials): bool
    {
        return filled($credentials['url'] ?? null)
            && (filled($credentials['api_key'] ?? null) || filled($credentials['jwt'] ?? null));
    }

    public function request(string $verb, string $path, array $data = []): array
    {
        $credentials = $this->credentials();
        $extension = $path === '/extension' || str_starts_with($path, '/extension/');
        $creatingCustomer = $verb === 'POST' && $path === '/customer';
        if ($creatingCustomer && ! Str::isUuid($data['external_id'] ?? null)) {
            throw new \InvalidArgumentException('Fonimo customer creation requires the FS PBX domain UUID.');
        }
        $trace = $creatingCustomer ? new FonimoCustomerTrace($data, $credentials) : null;
        try {
            $request = Http::baseUrl($credentials['url'])->acceptJson()
                ->withoutRedirecting()->connectTimeout(5)->timeout(20);
            if (filled($credentials['api_key'] ?? null)) {
                $request->withHeaders(['x-api-key' => $credentials['api_key']]);
            }
            if (filled($credentials['jwt'] ?? null)) {
                $request->withToken($credentials['jwt']);
            }
            // Fonimo specifies JSON for creation. Never retry an uncertain POST in a second format.
            $response = $creatingCustomer
                ? $request->asJson()->post($path, $data)
                : $request->asForm()->send($verb, $path, $data ? ['form_params' => $data] : []);
        } catch (ConnectionException) {
            $trace?->record(null);
            if ($creatingCustomer) {
                $this->unconfirmedCustomer($data['external_id']);
            }
            if ($extension) {
                throw ValidationException::withMessages(['mobile_app' => __('The mobile app service did not respond. Check the user before retrying.')]);
            }
            throw ValidationException::withMessages(['provider' => __('Fonimo did not respond. Check the customer before retrying.')]);
        }

        $trace?->captureIfArmed($response);
        $body = $response->json();
        // Some Fonimo servers return the record in message and a status string in data.
        // Decode a JSON-encoded record before both tracing and checking its identity.
        if (is_string($body['message'] ?? null)) {
            $decoded = json_decode($body['message'], true, 16);
            if (is_array($decoded)) {
                $body['message'] = $decoded;
            }
        }
        $trace?->record($response, $body);
        // Fonimo can report a failure in statusCode even with HTTP 200/201.
        // Check this before all success paths, especially deleting a local assignment.
        $status = $response->status();
        if ($response->successful() && is_array($body) && array_key_exists('statusCode', $body)) {
            $status = filter_var($body['statusCode'], FILTER_VALIDATE_INT) ?: 502;
        }
        if ($creatingCustomer && ($status === 409 || $status >= 500)) {
            $this->unconfirmedCustomer($data['external_id'], $response, $status);
        }
        if ($status < 200 || $status >= 300 || isset($body['error']) || ! empty($body['errors'])) {
            throw FonimoApiErrors::fromResponse($verb, $response, $status, $extension, $body, array_filter([
                $data['password'] ?? null, $data['sip_password'] ?? null,
                $credentials['api_key'] ?? null, $credentials['jwt'] ?? null,
                $data['username'] ?? null, $data['sip_username'] ?? null,
                $data['email_address'] ?? null, $data['company_email'] ?? null,
            ], 'is_string'));
        }
        if ($verb === 'POST' && $path === '/extension') {
            FonimoExtensionCapture::captureIfArmed($response, $data);
        }

        if ($verb === 'DELETE' || $this->acknowledged($verb, $extension, $response, $body)) {
            // The account external ID and SIP username identify a Fonimo extension.
            return [];
        }
        $result = $body['data'] ?? null;
        $message = $body['message'] ?? null;
        if (is_array($message) && array_is_list($message)) {
            $message = count($message) === 1 ? $message[0] : null;
        }
        $fromMessage = ($result === null || is_string($result)) && is_array($message);
        if ($fromMessage) {
            $result = $message;
        }
        if ($creatingCustomer) {
            return $this->createdCustomer($response, $data['external_id'], $result, $fromMessage);
        }
        if (! is_array($result) || ! is_string($result['uuid'] ?? null) || blank($result['uuid'])
            || (($extension || $fromMessage) && ! Str::isUuid($result['uuid']))
            || ($extension && in_array($result['uuid'], [$data['company_uuid'] ?? null, $data['external_id'] ?? null], true))) {
            if ($extension) {
                $this->unconfirmedExtension($verb, $response, $body);
            }
            throw ValidationException::withMessages(['provider' => __('The customer update could not be confirmed. Check the account before retrying.')]);
        }
        if ($verb === 'POST' && $path === '/extension') {
            foreach (['external_id', 'company_uuid', 'sip_username'] as $field) {
                if (($fromMessage || array_key_exists($field, $result))
                    && (! isset($data[$field]) || ($result[$field] ?? null) !== $data[$field])) {
                    throw ValidationException::withMessages(['mobile_app' => __('The mobile app returned a different user. Check the account mapping.')]);
                }
            }
        }

        return ['uuid' => $result['uuid']];
    }

    private function acknowledged(string $verb, bool $extension, Response $response, mixed $body): bool
    {
        if (! is_array($body) || array_diff(array_keys($body), ['statusCode', 'data'])
            || ($body['statusCode'] ?? null) !== $response->status() || ! is_string($body['data'] ?? null)) {
            return false;
        }

        return match ([$verb, $extension, $response->status()]) {
            ['POST', true, 201] => $body['data'] === 'SIP device created successfully',
            ['PUT', true, 200] => (bool) preg_match('/\A(?:profile|data|resource|extension|user|sip device|sip user) updated successfully[.!]?\z/i', trim($body['data'])),
            ['PUT', false, 200] => $body['data'] === 'Customer updated successfully',
            default => false,
        };
    }

    private function unconfirmedExtension(string $verb, Response $response, mixed $body): never
    {
        // Only record the envelope shape. User records can contain SIP and app passwords.
        $fields = ['statusCode', 'data', 'message', 'uuid', 'company_uuid', 'external_id', 'sip_username', 'extension', 'user'];
        Log::warning('Fonimo extension response could not be confirmed.', [
            'method' => $verb,
            'http_status' => $response->status(),
            'fields' => array_values(array_intersect($fields, array_keys((array) $body))),
            'data_type' => get_debug_type($body['data'] ?? null),
            'message_type' => get_debug_type($body['message'] ?? null),
        ]);

        $message = match (true) {
            $verb === 'POST' => __('The app user may already exist. Check the account before enabling the app again.'),
            default => __('The mobile app update could not be confirmed. Check the account before retrying.'),
        };

        throw ValidationException::withMessages(['mobile_app' => $message]);
    }

    private function createdCustomer(Response $response, string $externalId, mixed $customer, bool $fromMessage): array
    {
        // The documented response is data.uuid. Only accept a different envelope
        // when the customer record itself confirms the PBX account that sent it.
        if ($fromMessage || ! isset($customer['uuid'])) {
            if (! isset($customer['uuid'])) {
                $customer = $customer['customer'] ?? $customer['company'] ?? ($fromMessage ? $customer : $response->json());
            }
            if (($customer['external_id'] ?? null) !== $externalId || ! Str::isUuid($customer['uuid'] ?? null)) {
                $this->unconfirmedCustomer($externalId, $response);
            }
        }

        $id = $customer['uuid'];
        if (! is_string($id) || blank($id) || $id === $externalId
            || (isset($customer['external_id']) && $customer['external_id'] !== $externalId)) {
            $this->unconfirmedCustomer($externalId, $response);
        }

        return ['uuid' => $id];
    }

    private function unconfirmedCustomer(string $externalId, ?Response $response = null, ?int $status = null): never
    {
        // Log only known field names, never the request, credentials or raw vendor response.
        $body = $response?->json();
        $fields = ['uuid', 'external_id', 'domain_uuid', '_id', 'customer', 'company', 'company_uuid', 'customer_uuid', 'data', 'message', 'error'];
        Log::warning('Fonimo customer creation could not be confirmed.', [
            'external_id' => $externalId,
            'http_status' => $response?->status(),
            'body_type' => get_debug_type($body),
            'data_type' => get_debug_type($body['data'] ?? null),
            'message_type' => get_debug_type($body['message'] ?? null),
            'fields' => array_values(array_intersect($fields, array_keys((array) $body))),
            'data_fields' => array_values(array_intersect($fields, array_keys((array) ($body['data'] ?? null)))),
        ]);

        $message = match ($status ?? $response?->status()) {
            201 => __('Fonimo created the customer, but FS PBX could not verify its UUID. Do not create it again. Ask Fonimo for the customer UUID for external ID :id.', ['id' => $externalId]),
            409 => __('Fonimo reported a conflict. Ask Fonimo to check external ID :id before trying again.', ['id' => $externalId]),
            default => __('The customer may already exist. FS PBX could not confirm the customer UUID. Ask Fonimo to check external ID :id before trying again.', ['id' => $externalId]),
        };
        throw ValidationException::withMessages(['customer_setup' => $message]);
    }

    public function createCustomer(array $data): array
    {
        return $this->request('POST', '/customer', $data);
    }

    public function updateCustomer(string $id, array $data): void
    {
        $result = $this->request('PUT', '/customer/'.rawurlencode($id), $data);
        if (isset($result['uuid']) && $result['uuid'] !== $id) {
            throw ValidationException::withMessages(['provider' => __('Fonimo returned a different customer. Check the account mapping.')]);
        }
    }

    public function deleteCustomer(string $id): void
    {
        $this->request('DELETE', '/customer/'.rawurlencode($id));
    }
}
