<?php

namespace App\Services\MobileApps;

use App\Models\DefaultSettings;
use App\Models\Extensions;
use App\Models\MobileAppUsers;
use App\Services\RingotelApiService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class RingotelProvider implements MobileAppProviderInterface
{
    public function __construct(private RingotelApiService $api) {}

    public function capabilities(): array
    {
        return ['connections', 'contacts', 'presence', 'devices', 'dnd', 'qr', 'stale_report'];
    }

    public function configured(): bool
    {
        return filled($this->api->getRingotelApiToken());
    }

    public function accountSetting(): string
    {
        return RingotelApiService::ORG_ID_SETTING;
    }

    public function accountDetails(string $domain): array
    {
        return [['label' => __('Organization ID'), 'value' => $this->api->getOrgIdByDomainUuid($domain)]];
    }

    public function settingsSections(): array
    {
        $toggle = fn (string $name, string $label, bool $default, ?string $description = null) => SettingField::make(
            $name, 'toggle', $label, ['default' => $default, 'description' => $description, 'columns' => 6]
        );
        $code = fn (string $name, string $label, string $default) => SettingField::make(
            $name, 'text', $label, ['default' => $default, 'columns' => 6, 'rules' => [$name => ['nullable', 'string', 'max:20']]]
        );
        $link = fn (string $name, string $label) => SettingField::make($name, 'url', $label, ['placeholder' => 'https://']);

        return [
            SettingField::section('api', __('API'), [
                SettingField::make('ringotel_api_token', 'secret', __('API token'), [
                    'description' => __('Used for every Ringotel request, including webhooks.'),
                ]),
            ]),
            SettingField::section('organizations', __('New organizations'), [
                SettingField::make('organization_region', 'select', __('Region'), [
                    'items' => $this->regions(), 'default' => '1', 'columns' => 6,
                ]),
                SettingField::make('package', 'select', __('Package'), [
                    'items' => ['1' => __('Essentials'), '2' => __('Pro')], 'default' => '1', 'columns' => 6,
                ]),
            ], __('Prefilled when you set up Ringotel for an account.')),
            SettingField::section('connection', __('Connection'), [
                SettingField::make('ringotel_conn_protocol', 'select', __('Transport'), [
                    'items' => ['sip' => 'UDP', 'sip-tcp' => 'TCP', 'sips' => 'TLS', 'DNS-NAPTR' => 'DNS-NAPTR'],
                    'default' => 'sip', 'columns' => 6,
                ]),
                SettingField::make('connection_port', 'text', __('SIP port'), [
                    'placeholder' => __('Account SIP port'), 'columns' => 6,
                    'description' => __('Leave blank to use each account’s SIP port.'),
                    'rules' => ['connection_port' => ['nullable', 'integer', 'between:1,65535']],
                ]),
                SettingField::make('ringotel_proxy', 'text', __('Outbound proxy'), [
                    'placeholder' => __('Optional, for example proxy.example.com:5060'),
                ]),
                SettingField::make('max_registrations', 'number', __('Max registrations per user'), [
                    'default' => '3', 'columns' => 6, 'min' => 1, 'max' => 20,
                    'description' => __('Parallel registrations per app user.'),
                ]),
                SettingField::make('registration_ttl', 'number', __('Registration TTL (seconds)'), [
                    'default' => '3600', 'columns' => 6, 'min' => 60, 'max' => 86400,
                ]),
                $toggle('multitenant_mode', __('Multitenant mode'), false),
                $toggle('dont_verify_server_certificate', __('Don’t verify the server certificate'), true),
                $toggle('disable_srtp', __('Disable SRTP'), true),
            ], __('Prefilled when you add a Ringotel connection. Existing connections keep their settings.')),
            SettingField::section('codecs', __('Audio codecs'), [
                SettingField::make('codecs', 'codecs', __('Codecs'), [
                    'storage' => 'custom',
                    'description' => __('Drag to set the order. Enabled codecs are offered in this order.'),
                ]),
                $toggle('app_opus_codec', __('Use Opus between the app and the Ringotel server'), true),
            ]),
            SettingField::section('feature_codes', __('Feature codes'), [
                $code('voicemail_extension', __('Voicemail'), '*97'),
                $code('dnd_on_code', __('Do Not Disturb on'), '*78'),
                $code('dnd_off_code', __('Do Not Disturb off'), '*79'),
                $code('cf_on_code', __('Call forwarding on'), '*72'),
                $code('cf_off_code', __('Call forwarding off'), '*73'),
            ], __('Codes the app dials for voicemail, Do Not Disturb and call forwarding.')),
            SettingField::section('features', __('App features'), [
                $toggle('allow_call_recording', __('Call recording'), false),
                $toggle('allow_video_calls', __('Video calls'), true, __('One-to-one video calls.')),
                $toggle('show_call_settings', __('Call settings'), true, __('Forwarding, voicemail and call waiting.')),
                $toggle('allow_state_change', __('Status changes'), true, __('Online, Do Not Disturb and At the desk.')),
                $toggle('allow_internal_chat', __('Internal chat'), true),
                $toggle('allow_block_contacts', __('Block contacts'), true),
                $toggle('pbx_features', __('PBX features'), true),
                $toggle('disable_iphone_recents', __('Hide calls from iPhone Recents'), true),
                $toggle('voicemail_allow_unsolicited_notifications', __('Unsolicited voicemail notifications'), true),
            ], __('What users can do in the Ringotel app.')),
            SettingField::section('calls', __('Calls and push'), [
                $toggle('one_push', __('Send only one push notification'), false,
                    __('Skip the second push when the first one doesn’t wake the app.')),
                $toggle('desktop_app_delay', __('Delay incoming calls to desktop apps'), false),
                SettingField::make('call_delay', 'number', __('Desktop delay (seconds)'), [
                    'default' => '10', 'columns' => 6, 'max' => 120,
                ]),
            ]),
            SettingField::section('messaging', __('Messaging'), [
                SettingField::make('sms_mode', 'select', __('SMS'), [
                    'items' => ['2' => __('Via API'), '3' => __('Via integrations'), '0' => __('Off')],
                    'default' => '2', 'columns' => 6,
                ]),
                SettingField::make('custom_web_pages', 'pages', __('Custom web pages'), [
                    'default' => '[]',
                    'description' => __('Pages open inside the app. Add $userid$ to a URL to pass the user.'),
                ]),
            ]),
            SettingField::section('welcome_email', __('Welcome email'), [
                $link('apple_store_link', __('App Store')),
                $link('google_play_link', __('Google Play')),
                $link('windows_link', __('Windows')),
                $link('mac_link', __('macOS')),
            ], __('Download links in the Ringotel welcome email.')),
        ];
    }

    public function customSettings(): array
    {
        $saved = DefaultSettings::where('default_setting_category', 'mobile_apps')
            ->where('default_setting_enabled', true)
            ->whereIn('default_setting_subcategory', ['codec_priority', ...array_values(SettingField::CODECS)])
            ->pluck('default_setting_value', 'default_setting_subcategory');

        // Keep the stored order, then append any codec the stored list leaves out.
        $order = array_map('trim', explode(',', (string) ($saved['codec_priority'] ?? '')));
        $order = array_values(array_unique([
            ...array_intersect($order, array_keys(SettingField::CODECS)),
            ...array_keys(SettingField::CODECS),
        ]));

        return ['codecs' => array_map(fn ($codec) => [
            'name' => $codec,
            'enabled' => ($saved[SettingField::CODECS[$codec]] ?? 'false') === 'true',
        ], $order)];
    }

    public function saveCustomSettings(array $values): void
    {
        if (! isset($values['codecs'])) {
            return;
        }
        MobileAppSettings::store('mobile_apps', 'codec_priority', 'text',
            implode(', ', array_column($values['codecs'], 'name')));
        foreach ($values['codecs'] as $codec) {
            MobileAppSettings::store('mobile_apps', SettingField::CODECS[$codec['name']], 'boolean',
                ! empty($codec['enabled']) ? 'true' : 'false');
        }
    }

    private function regions(): array
    {
        // Ringotel's region list is cached by organization setup. Never call the API just to draw this screen.
        $cached = collect(Cache::get('ringotel_regions', []))->mapWithKeys(fn ($region) => [
            (string) $region['value'] => $region['name'],
        ])->all();

        return $cached ?: [
            '1' => __('US East'), '2' => __('US West'), '3' => __('Europe (Frankfurt)'),
            '4' => __('Asia Pacific (Singapore)'), '5' => __('Europe (London)'), '6' => __('India'),
            '7' => __('Australia'), '8' => __('Europe (Dublin)'), '9' => __('Canada (Central)'),
            '10' => __('South Africa'),
        ];
    }

    public function options(string $domain): array
    {
        $org = $this->api->getOrgIdByDomainUuid($domain);
        if (! $org) {
            throw ValidationException::withMessages(['provider' => __('Set up the mobile app for this account first.')]);
        }

        return ['org_id' => $org, 'connections' => collect($this->api->getConnections($org))
            ->map(fn ($item) => ['id' => $item->id, 'name' => $item->name])->values()->all()];
    }

    public function create(Extensions $extension, ?string $connection, bool $active): array
    {
        $options = $this->options($extension->domain_uuid);
        if (! $connection || ! collect($options['connections'])->contains(fn ($row) => (string) $row['id'] === $connection)) {
            throw ValidationException::withMessages(['connection' => __('Choose a mobile app connection for this account.')]);
        }

        $result = $this->api->createUser($this->profile($extension) + [
            'org_id' => $options['org_id'], 'conn_id' => $connection,
            'username' => $extension->extension, 'authname' => $extension->extension,
            'status' => $active ? 1 : -1, 'noemail' => true,
        ]);

        return ['org_id' => $options['org_id'], 'conn_id' => $connection] + $result;
    }

    private function profile(Extensions $extension): array
    {
        return [
            'name' => $extension->effective_caller_id_name ?: $extension->extension,
            'email' => $extension->email ?? '',
            'ext' => $extension->extension,
            'password' => $extension->password,
        ];
    }

    private function identity(MobileAppUsers $user): array
    {
        return ['org_id' => $user->org_id, 'user_id' => $user->user_id];
    }

    public function login(MobileAppUsers $user, string $number): array
    {
        return ['username' => $number];
    }

    public function update(MobileAppUsers $user, Extensions $extension, string $action, string $previousNumber): void
    {
        $this->api->updateUser($this->identity($user) + ['no_email' => true] +
            ($action === 'password' ? ['password' => $extension->password] : $this->profile($extension)));
    }

    public function setActive(MobileAppUsers $user, Extensions $extension, bool $active): array
    {
        if ($active) {
            $response = $this->api->updateUser($this->identity($user) + $this->profile($extension)
                + ['status' => 1, 'no_email' => true]);

            return is_array($response) ? $response : [];
        }

        $this->api->deactivateUser($this->identity($user));
        $contact = collect($this->api->getUsers($user->org_id, $user->conn_id))
            ->firstWhere('username', $extension->extension);

        return ['id' => $contact->id ?? $user->user_id];
    }

    public function reset(MobileAppUsers $user, string $number): array
    {
        return $this->api->resetPassword($this->identity($user) + ['noemail' => true]);
    }

    public function delete(MobileAppUsers $user, string $number): void
    {
        $this->api->deleteUser($this->identity($user));
    }
}
