<?php

namespace App\Services\MobileApps;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class FonimoApiErrors
{
    private const FIELDS = [
        'email_address', 'first_name', 'last_name', 'sip_username', 'sip_password',
        'company_uuid', 'external_id', 'username', 'password', 'email_send', 'softphone_enabled',
    ];

    private const CUSTOMER_FIELDS = [
        'company_name', 'company_email', 'first_name', 'last_name', 'username', 'password',
        'domain', 'sip_domain', 'port', 'protocol', 'realm', 'outbound_proxy', 'external_id',
    ];

    public static function fromResponse(
        string $verb,
        Response $response,
        int $status,
        bool $extension,
        mixed $body,
        #[\SensitiveParameter] array $privateValues
    ): ValidationException {
        // Never forward the response body. Even failed requests can echo both passwords.
        $details = [
            $body['error'] ?? null, $body['errors'] ?? null, $body['message'] ?? null,
            $body['details'] ?? null, $body['data']['errors'] ?? null,
            is_string($body['data'] ?? null) ? $body['data'] : null,
        ];
        $text = strtolower((string) preg_replace('/([a-z])([A-Z])/', '$1_$2', (string) json_encode($details)));
        $names = $extension ? self::FIELDS : self::CUSTOMER_FIELDS;
        $fields = self::matches($text, $names);
        $fields = str_replace(' ', '_', $fields);
        $reasons = self::matches($text, [
            'required', 'empty', 'invalid', 'missing', 'already exists', 'already exist', 'already in use',
            'duplicate', 'unique', 'not found', 'boolean', 'minimum', 'maximum', 'characters',
            'alphanumeric', 'letters', 'digits', 'numbers', 'length', 'at least', 'at most',
            'between', 'exceed', 'longer', 'shorter', 'allowed', 'spaces', 'dots', 'underscores',
        ]);
        $validation = in_array($status, [400, 422], true);
        $rules = $validation ? self::validationRules($details, $names, $privateValues) : [];
        $requestId = $response->header('X-Request-ID');
        Log::warning($extension ? 'Fonimo extension request rejected.' : 'Fonimo customer request rejected.', [
            'method' => $verb,
            'http_status' => $response->status(),
            'api_status' => $status,
            'request_id' => Str::isUuid($requestId) ? $requestId : null,
            'fields' => $fields,
            'reasons' => $reasons,
            'validation' => $rules,
        ]);

        if ($validation) {
            $duplicate = (bool) array_intersect($reasons, ['already exists', 'already exist', 'already in use', 'duplicate']);
            if ($duplicate) {
                if (! $extension) {
                    return ValidationException::withMessages(['provider' => __('This customer already exists in Fonimo. Check the account mapping.')]);
                }
                if (in_array('email_address', $fields, true)) {
                    return ValidationException::withMessages(['voicemail_mail_to' => __('This email address is already in use. Check the mobile app assignment.')]);
                }

                return ValidationException::withMessages(['mobile_app' => __('This mobile app user already exists. Check the assignment before retrying.')]);
            }
            $errors = [];
            foreach (array_unique($fields) as $field) {
                [$key, $fallback] = $extension ? match ($field) {
                    'email_address' => ['voicemail_mail_to', __('Check the email address under Basic Info.')],
                    'first_name' => ['directory_first_name', __('Check the first name under Basic Info.')],
                    'last_name' => ['directory_last_name', __('Check the last name under Basic Info.')],
                    'sip_username' => ['extension', __('Check the extension number under Basic Info.')],
                    'company_uuid', 'external_id' => ['mobile_app', __('Check the mobile app setup for this account.')],
                    'username' => ['mobile_app', __('The mobile app rejected the username. Check the extension number.')],
                    'sip_password' => ['mobile_app', __('The mobile app service rejected the SIP password. Contact your administrator.')],
                    'password' => ['mobile_app', __('The mobile app service rejected the generated password. Contact your administrator.')],
                    default => ['mobile_app', null],
                } : [$field === 'external_id' ? 'provider' : $field, null];
                // The shared notification renders the first message of each key.
                foreach ($rules[$field] ?? array_filter([$fallback]) as $message) {
                    if (! in_array($message, $errors, true)) {
                        $errors[isset($errors[$key]) ? $key.'_'.count($errors) : $key] = $message;
                    }
                }
            }
            if ($errors) {
                return ValidationException::withMessages($errors);
            }
        }

        if (! $extension) {
            $message = match ($status) {
                401 => __('Fonimo rejected the credentials. Check the API key and JWT expiration.'),
                403 => __('Fonimo denied access. Check your Fonimo permissions.'),
                404 => __('Fonimo could not find this customer. Check the account mapping.'),
                409 => __('This customer already exists in Fonimo. Check the account mapping.'),
                400, 422 => __('Fonimo rejected the submitted information. Check the customer settings.'),
                429 => __('Fonimo rate limit reached. Please try again later.'),
                default => __('The customer request failed. Check the account before retrying.'),
            };

            return ValidationException::withMessages(['provider' => $message]);
        }

        $message = match ($status) {
            401 => __('The mobile app credentials were rejected. Contact your administrator.'),
            403 => __('Access to the mobile app service was denied. Contact your administrator.'),
            404 => __('SIP extension not found. Check the extension number and mobile app account.'),
            409 => __('This mobile app user already exists. Check the assignment before retrying.'),
            400, 422 => __('The mobile app service rejected the request. Check the extension and account settings.'),
            429 => __('Too many mobile app requests. Please try again later.'),
            500 => __('The mobile app service returned an internal server error. Check the assignment before retrying.'),
            default => __('The mobile app request failed. Check the assignment before retrying.'),
        };

        return ValidationException::withMessages(['mobile_app' => $message]);
    }

    // Keep the provider's wording and length limits only for recognizable validation
    // sentences. Unknown words, echoed values, markup and stack traces fail closed.
    private static function validationRules(array $details, array $names, #[\SensitiveParameter] array $privateValues): array
    {
        $words = explode(' ', 'a an the this field value must should can cannot may be is are not only contain contains '
            .'include have use of at least most more less than equal to between and or from with without start end begin '
            .'required missing empty invalid valid already exists in unique allowed permitted supported special '
            .'alphanumeric alphabetic numeric alpha lowercase uppercase lower upper case letter letters digit digits '
            .'number numbers characters character symbols length long longer shorter minimum maximum min max exceed '
            .'spaces dots hyphens underscores dash dashes email address string boolean');
        $rules = [];
        foreach (Arr::dot($details) as $path => $message) {
            if (! is_string($message) || strlen($message) > 240 || Str::contains($message, $privateValues, true)) {
                continue;
            }
            $message = preg_replace('/^fonimo\s*[:-]?\s+/i', '', Str::squish($message));
            $field = self::matches(strtolower($message), $names)[0]
                ?? self::matches($path, $names)[0] ?? null;
            if (! $field || preg_match('/[^ -~]|[<>]|\w[@.]\w/', $message)) {
                continue;
            }
            $rule = str_ireplace($field, '', $message);
            preg_match_all('/[a-z0-9]+/', str_ireplace('a-z', '', strtolower($rule)), $tokens);
            $terms = preg_grep('/^\d{1,3}$/D', $tokens[0], PREG_GREP_INVERT);
            if (array_diff($terms, $words) || ! array_intersect($terms, [
                'must', 'should', 'can', 'cannot', 'may', 'is', 'are', 'required', 'invalid', 'allowed', 'only', 'length',
            ])) {
                continue;
            }
            $rules[str_replace(' ', '_', $field)][] = $rule === $message ? ucfirst($field).' '.$message : $message;
        }

        return $rules;
    }

    private static function matches(string $text, array $terms): array
    {
        $patterns = array_map(static fn ($term) => str_replace('_', '[_ ]', preg_quote($term, '/')), $terms);
        preg_match_all('/(?<![\w-])(?:'.implode('|', $patterns).')(?![\w-])/', $text, $matches);

        return array_values(array_unique($matches[0]));
    }
}
