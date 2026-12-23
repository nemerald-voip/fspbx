<?php

namespace App\Services\MobileApps;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** Correlate a single customer POST without logging request or response bodies. */
final class FonimoCustomerTrace
{
    public const CAPTURE_NEXT = 'fonimo:customer:capture-next';
    public const CAPTURED_RESPONSE = 'fonimo:customer:captured-response';

    private array $context;
    private int $started;

    public function __construct(array $data, array $credentials)
    {
        $this->started = hrtime(true);
        $this->context = ['attempt' => (string) Str::uuid(), 'external_id' => $data['external_id']];
        Log::info('Fonimo customer create started.', $this->context + [
            'format' => 'application/json',
            'api_key_present' => filled($credentials['api_key'] ?? null),
            'jwt_present' => filled($credentials['jwt'] ?? null),
            'fields' => array_keys($data),
            'login_domain' => preg_match('/\A[a-z0-9]{6,30}\z/', $data['domain'] ?? '') ? $data['domain'] : null,
            'sip_domain' => preg_match('/\A[a-zA-Z0-9.:\[\]-]{1,261}\z/', $data['sip_domain'] ?? '') ? $data['sip_domain'] : null,
            'port' => $data['port'] ?? null,
            'protocol' => $data['protocol'] ?? null,
        ]);
    }

    // Armed locally for one response only. Fonimo can return passwords even on success.
    public function captureIfArmed(Response $response): void
    {
        try {
            if (Cache::get(self::CAPTURE_NEXT) !== true) {
                return;
            }

            $encrypted = Crypt::encrypt($this->context + [
                'captured_at' => now()->toIso8601String(),
                'protocol' => $response->toPsrResponse()->getProtocolVersion(),
                'status' => $response->status(),
                'reason' => $response->reason(),
                'headers' => $response->headers(),
                'body' => $response->body(),
            ]);
            // Concurrent creates must not overwrite the first response.
            if (Cache::add(self::CAPTURED_RESPONSE, $encrypted, now()->addDay())) {
                Cache::forget(self::CAPTURE_NEXT);
                Log::info('Fonimo customer response captured securely.', $this->context);
            }
        } catch (\Throwable) {
            // A diagnostic failure must not prevent a successful customer from being linked.
            Log::warning('Unable to capture Fonimo customer response.', $this->context);
        }
    }

    public function record(?Response $response, mixed $body = null): void
    {
        $requestId = $response?->header('X-Request-ID');
        $locationId = basename((string) parse_url((string) $response?->header('Location'), PHP_URL_PATH));
        $type = strtolower(trim(explode(';', (string) $response?->header('Content-Type'))[0]));
        Log::info('Fonimo customer create result.', $this->context + [
            'elapsed_ms' => (int) ((hrtime(true) - $this->started) / 1000000),
            'http_status' => $response?->status(),
            'connection_failed' => $response === null,
            'request_id' => Str::isUuid($requestId) ? $requestId : null,
            'location_uuid' => Str::isUuid($locationId) ? $locationId : null,
            'content_type' => in_array($type, ['application/json', 'text/html', 'text/plain'], true) ? $type : null,
            'response_bytes' => $response ? strlen($response->body()) : null,
            'response' => $this->summary($body),
        ]);
    }

    // A customer response can echo passwords and contact details, even on success.
    // Preserve the location of identifiers, never use a diagnostic ID to pair accounts.
    private function summary(mixed $value, int $depth = 0): array|string
    {
        if (Str::isUuid($value)) {
            return $value;
        }
        if (! is_array($value) || $depth >= 6) {
            return get_debug_type($value);
        }

        $summary = [];
        foreach (array_slice($value, 0, 40, true) as $key => $item) {
            if (in_array($key, ['uuid', 'id', '_id', 'company_id', 'customer_id', 'company_uuid', 'customer_uuid', 'external_id', 'domain_uuid'], true)) {
                $summary[$key] = Str::isUuid($item) || ($key === '_id' && is_string($item) && preg_match('/\A[a-f0-9]{24}\z/i', $item))
                    ? $item : get_debug_type($item);
            } elseif (($key === 'message' && is_array($item))
                || in_array($key, ['data', 'result', 'response', 'payload', 'customer', 'company', 'details', 'user', 'record'], true)) {
                $summary[$key] = $this->summary($item, $depth + 1);
            } elseif (is_int($key) && $key < 5) {
                $summary[$key] = $this->summary($item, $depth + 1);
            } elseif (in_array($key, ['message', 'error', 'errors', 'code', 'status', 'statusCode', 'success'], true)) {
                // Match known reasons and field names without writing arbitrary provider text.
                $terms = ['required', 'invalid', 'already exists', 'duplicate', 'conflict', 'unauthorized',
                    'forbidden', 'success', 'expired', 'api key', 'token', 'client_id', 'domain', 'username', 'company_email', 'external_id', 'password',
                    'sip_domain', 'company_name', 'first_name', 'last_name', 'port', 'protocol'];
                $text = (string) json_encode($item);
                $summary[$key] = is_int($item) || is_bool($item) ? $item
                    : array_values(array_filter($terms, static fn ($term) => stripos($text, $term) !== false));
            }
        }

        return $summary;
    }
}
