<?php

namespace App\Services\MobileApps;

use App\Models\Extensions;
use App\Models\MobileAppIntegration;
use App\Models\MobileAppUsers;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FonimoProvider implements MobileAppProviderInterface
{
    public function __construct(private FonimoApiService $api) {}

    public function capabilities(): array
    {
        return [];
    }

    public function configured(): bool
    {
        return FonimoApiService::hasCredentials(MobileAppIntegration::find('fonimo')?->credentials);
    }

    public function accountSetting(): string
    {
        return 'fonimo_org_id';
    }

    public function accountDetails(string $domain): array
    {
        try {
            $customer = FonimoCustomerSettings::get($domain);
        } catch (ValidationException $error) {
            return [['label' => __('Status'), 'value' => collect($error->errors())->flatten()->first()]];
        }

        return $customer ? [
            ['label' => __('Fonimo ID'), 'value' => $customer['org_id']],
            ['label' => __('Login domain'), 'value' => $customer['domain'] ?? __('Unavailable')],
        ] : [];
    }

    // The expiry is a local hint for rotation. Fonimo verifies the signature and permissions.
    private function jwtExpiry(string $jwt): ?int
    {
        $payload = explode('.', $jwt)[1] ?? '';
        $claims = json_decode(base64_decode(strtr($payload, '-_', '+/'), true) ?: '', true);

        return is_numeric($claims['exp'] ?? null) ? (int) $claims['exp'] : null;
    }

    public function settingsSections(): array
    {
        $jwt = MobileAppIntegration::find('fonimo')?->credentials['jwt'] ?? '';
        $expires = $jwt === '' ? null : $this->jwtExpiry($jwt);
        $hint = __('Paste the token with or without the Bearer prefix.');
        if ($expires !== null) {
            $date = ['date' => gmdate('Y-m-d H:i', $expires)];
            $hint = $expires <= time()
                ? __('The saved JWT expired on :date UTC. Enter a replacement.', $date)
                : __('The saved JWT expires on :date UTC.', $date);
        }

        return [
            SettingField::section('api', __('API'), [
                SettingField::make('fonimo_url', 'url', __('API base URL'), [
                    'storage' => 'custom',
                    'placeholder' => 'https://',
                    'description' => __('Enter the HTTPS server address without the Swagger documentation path.'),
                    'rules' => ['fonimo_url' => ['nullable', 'url:https', 'max:512']],
                ]),
                SettingField::make('fonimo_api_key', 'secret', __('API key'), ['storage' => 'custom']),
                SettingField::make('fonimo_jwt', 'secret', __('JWT'), [
                    'storage' => 'custom', 'description' => $hint,
                    'rules' => ['fonimo_jwt' => ['nullable', 'string', 'max:16384']],
                ]),
                ...($jwt !== '' ? [SettingField::make('fonimo_remove_jwt', 'toggle', __('Remove saved JWT'), [
                    'storage' => 'custom', 'default' => false,
                ])] : []),
            ], __('Enter an API key, a JWT, or both.')),
            SettingField::section('customers', __('New customers'), [
                SettingField::make('fonimo_default_sip_domain', 'text', __('SIP domain'), [
                    'placeholder' => 'sip.example.com', 'columns' => 6,
                ]),
                SettingField::make('fonimo_default_sip_port', 'number', __('SIP port'), [
                    'min' => 1, 'max' => 65535, 'columns' => 6,
                ]),
                SettingField::make('fonimo_conn_protocol', 'select', __('Transport'), [
                    'items' => ['udp' => 'UDP', 'tcp' => 'TCP', 'tls' => 'TLS'], 'default' => 'udp', 'columns' => 6,
                ]),
                SettingField::make('fonimo_proxy', 'text', __('Outbound proxy'), [
                    'placeholder' => __('Optional, for example proxy.example.com:5060'), 'columns' => 6,
                ]),
            ], __('Prefilled when you set up Fonimo for an account. Existing customers keep their settings.')),
            SettingField::section('welcome_email', __('Welcome email'), [
                SettingField::make('fonimo_apple_store_link', 'url', __('App Store'), ['placeholder' => 'https://']),
                SettingField::make('fonimo_google_play_link', 'url', __('Google Play'), ['placeholder' => 'https://']),
            ], __('Download links added to the Fonimo welcome email when set.')),
        ];
    }

    public function customSettings(): array
    {
        $credentials = MobileAppIntegration::find('fonimo')?->credentials ?? [];

        return [
            'fonimo_url' => $credentials['url'] ?? '',
            'fonimo_api_key' => $credentials['api_key'] ?? '',
            'fonimo_jwt' => $credentials['jwt'] ?? '',
        ];
    }

    public function saveCustomSettings(array $values): void
    {
        $previous = MobileAppIntegration::lockForUpdate()->find('fonimo')?->credentials ?? [];
        $url = rtrim(trim((string) ($values['fonimo_url'] ?? $previous['url'] ?? '')), '/');
        $key = trim((string) ($values['fonimo_api_key'] ?? ''));
        $jwt = trim((string) ($values['fonimo_jwt'] ?? ''));
        $removeJwt = $values['fonimo_remove_jwt'] ?? false;
        if (! $previous && $url === '' && $key === '' && $jwt === '') {
            return;
        }

        $errors = [];
        $changed = ($previous['url'] ?? null) !== $url;
        if ($url === '') {
            $errors['fonimo_url'] = __('Enter the Fonimo API base URL.');
        }
        if ($jwt !== '') {
            $jwt = preg_replace('/^Bearer[ \t]+/i', '', $jwt);
            if ($removeJwt) {
                $errors['fonimo_jwt'] = __('Turn off “Remove saved JWT” to enter a replacement.');
            } elseif (! preg_match('/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/D', $jwt)) {
                $errors['fonimo_jwt'] = __('Enter a valid JWT.');
            } elseif (($expires = $this->jwtExpiry($jwt)) !== null && $expires <= time()) {
                $errors['fonimo_jwt'] = __('This JWT has expired. Enter a replacement.');
            }
        }
        // Blank fields keep saved secrets only for the same server.
        if (! $changed) {
            if ($key === '') {
                $key = $previous['api_key'] ?? '';
            }
            if ($jwt === '' && ! $removeJwt) {
                $jwt = $previous['jwt'] ?? '';
            }
        }
        if ($key === '' && $jwt === '') {
            $errors['fonimo_api_key'] = __('Enter an API key or JWT.');
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $credentials = array_filter(['url' => $url, 'api_key' => $key, 'jwt' => $jwt], fn ($value) => $value !== '');
        MobileAppIntegration::updateOrCreate(['provider' => 'fonimo'], ['credentials' => $credentials]);
    }

    private function account(string $domain, ?string $org = null): array
    {
        try {
            $account = FonimoCustomerSettings::get($domain);
        } catch (ValidationException) {
            // Account linking details belong on the integration settings page.
            $account = null;
        }
        if (empty($account['sip_domain']) || ($org !== null && $account['org_id'] !== $org)) {
            throw ValidationException::withMessages(['provider' => __('Check the mobile app setup for this account.')]);
        }

        return $account;
    }

    public function options(string $domain): array
    {
        $this->api->credentials();

        return ['org_id' => $this->account($domain)['org_id'], 'connections' => []];
    }

    private function loginFor(array $account, string $number): array
    {
        $domain = $account['domain'] ?? null;
        if (blank($domain)) {
            throw ValidationException::withMessages(['mobile_app' => __('The login domain is missing. Check the mobile app setup for this account.')]);
        }

        // The domain is part of the sign-in address. Send only the local username to the API.
        return ['username' => $number.'@'.$domain, 'domain' => $domain];
    }

    public function login(MobileAppUsers $user, string $number): array
    {
        return $this->loginFor($this->account($user->domain_uuid, $user->org_id), $number);
    }

    private function profile(Extensions $extension, bool $creating = false): array
    {
        $email = trim((string) $extension->email);
        $validEmail = filter_var($email, FILTER_VALIDATE_EMAIL);
        if ($creating && ! $validEmail) {
            throw ValidationException::withMessages(['voicemail_mail_to' => __('Enter one valid email address under Basic Info to enable the mobile app.')]);
        }

        // A removed mailbox must not prevent an existing user's extension from being renamed.
        $profile = [
            'first_name' => $extension->directory_first_name ?: ($extension->effective_caller_id_name ?: $extension->extension),
            'sip_username' => $extension->extension,
            'sip_password' => $extension->password,
        ] + ($validEmail ? ['email_address' => $email] : []);
        // A blank optional field on update clears the previously saved name.
        if (! $creating || filled($extension->directory_last_name)) {
            $profile['last_name'] = $extension->directory_last_name ?? '';
        }

        return $profile;
    }

    public function create(Extensions $extension, ?string $connection, bool $active): array
    {
        $account = $this->account($extension->domain_uuid);
        $password = Str::password(20);
        $login = $this->loginFor($account, $extension->extension);
        $response = $this->api->request('POST', '/extension', $this->profile($extension, creating: true) + [
            'company_uuid' => $account['org_id'],
            'external_id' => $extension->domain_uuid,
            'username' => $extension->extension,
            'password' => $password,
            'email_send' => 'false',
            'softphone_enabled' => 'true',
        ]);

        return $login + [
            'org_id' => $account['org_id'], 'id' => $response['uuid'] ?? null, 'status' => 1,
            'password' => $password,
        ];
    }

    private function path(MobileAppUsers $user, string $number): string
    {
        return '/extension/'.rawurlencode($user->domain_uuid).'/'.rawurlencode($number);
    }

    private function change(MobileAppUsers $user, string $number, array $data, bool $syncLogin = false): array
    {
        $account = $this->account($user->domain_uuid, $user->org_id);
        $login = [];
        if ($syncLogin) {
            // A rename addresses the old SIP number and sets both new usernames in one request.
            $data['username'] = $data['sip_username'] ?? $number;
            $login = $this->loginFor($account, $data['username']);
        }
        $response = $this->api->request('PUT', $this->path($user, $number), $data);
        if (isset($response['uuid'], $user->user_id) && $response['uuid'] !== $user->user_id) {
            throw ValidationException::withMessages(['mobile_app' => __('The mobile app returned a different user. Check the account mapping.')]);
        }

        return $login;
    }

    public function update(MobileAppUsers $user, Extensions $extension, string $action, string $previousNumber): void
    {
        match ($action) {
            'password' => $this->change($user, $previousNumber, ['sip_password' => $extension->password]),
            'update' => $this->change($user, $previousNumber, $this->profile($extension), syncLogin: true),
        };
    }

    public function setActive(MobileAppUsers $user, Extensions $extension, bool $active): array
    {
        if (! $active) {
            $this->change($user, $extension->extension, ['softphone_enabled' => 'false']);

            return [];
        }

        $password = Str::password(20);
        $login = $this->change($user, $extension->extension, [
            'softphone_enabled' => 'true', 'password' => $password, 'sip_password' => $extension->password,
        ], syncLogin: true);

        return $login + ['password' => $password];
    }

    public function reset(MobileAppUsers $user, string $number): array
    {
        $password = Str::password(20);
        $login = $this->change($user, $number, ['password' => $password], syncLogin: true);

        return $login + ['password' => $password];
    }

    public function delete(MobileAppUsers $user, string $number): void
    {
        $this->account($user->domain_uuid, $user->org_id);
        $this->api->request('DELETE', $this->path($user, $number));
    }
}
