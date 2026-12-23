<?php

namespace App\Http\Controllers;

use App\Models\Domain;
use App\Models\MobileAppUsers;
use App\Services\MobileApps\FonimoApiService;
use App\Services\MobileApps\FonimoCustomerSettings;
use App\Services\MobileApps\MobileAppAccounts;
use App\Services\MobileApps\MobileAppProviderRegistry;
use App\Services\MobileApps\MobileAppSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MobileAppSettingsController extends Controller
{
    public function __construct(
        private MobileAppProviderRegistry $providers,
        private MobileAppSettings $settings,
        private MobileAppAccounts $accounts,
    ) {}

    private function authorizeAccount(): void
    {
        abort_unless(userCheckPermission('domain_setting_edit') && userCheckPermission('domain_all'), 403);
    }

    private function authorizeGlobal(): void
    {
        abort_unless(userCheckPermission('default_setting_edit'), 403);
    }

    private function providerRule(): array
    {
        return ['nullable', 'string', Rule::in(array_keys($this->providers->labels()))];
    }

    public function summary()
    {
        abort_unless(userCheckPermission('domain_setting_edit') || userCheckPermission('default_setting_edit')
            || userCheckPermission('extension_mobile_app_settings'), 403);

        return response()->json($this->accounts->summary());
    }

    public function settings(string $scope)
    {
        $this->authorizeGlobal();

        return response()->json($this->settings->form($scope));
    }

    public function saveSettings(Request $request, string $scope)
    {
        $this->authorizeGlobal();
        $this->settings->save($scope, $request->all());

        return response()->json(['messages' => ['success' => [__('Settings saved.')]]]);
    }

    public function makeDefault(Request $request)
    {
        $this->authorizeGlobal();
        $provider = $request->validate(['provider' => ['required', ...array_slice($this->providerRule(), 1)]])['provider'];
        if (! $this->providers->driver($provider)->configured()) {
            throw ValidationException::withMessages(['provider' => __('Connect :app before making it the default.', [
                'app' => $this->providers->labels()[$provider],
            ])]);
        }
        $this->providers->saveDefault(null, $provider);

        return response()->json(['messages' => ['success' => [__(':app is now the default for new app users.', [
            'app' => $this->providers->labels()[$provider],
        ])]]]);
    }

    public function account(string $domain)
    {
        $this->authorizeAccount();

        return response()->json($this->accounts->account($domain));
    }

    public function saveAccount(Request $request, string $domain)
    {
        $this->authorizeAccount();
        $data = $request->validate([
            'provider' => $this->providerRule(),
            'user_limit' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ]);
        $this->accounts->save($domain, $data['provider'] ?? null,
            isset($data['user_limit']) ? (int) $data['user_limit'] : null);

        return response()->json(['messages' => ['success' => [__('Account settings saved.')]]]);
    }

    public function bulkProvider(Request $request)
    {
        $this->authorizeAccount();
        $data = $request->validate([
            'domain_uuids' => ['required', 'array', 'max:5000'],
            'domain_uuids.*' => ['uuid'],
            'provider' => $this->providerRule(),
        ]);
        $result = $this->accounts->saveProvider($data['domain_uuids'], $data['provider'] ?? null);
        if (! $result['updated']) {
            throw ValidationException::withMessages(['provider' => $result['skipped']
                ? __('Set up :app for these accounts first.', ['app' => $this->providers->labels()[$data['provider']]])
                : __('No accounts were updated.')]);
        }

        $messages = ['success' => [__('Updated :count account(s).', ['count' => $result['updated']])]];
        if ($result['skipped']) {
            $messages['skipped'] = [__('Skipped :count account(s) where :app isn’t set up.', [
                'count' => $result['skipped'], 'app' => $this->providers->labels()[$data['provider']],
            ])];
        }

        return response()->json(['messages' => $messages]);
    }

    public function customerSettings(Request $request)
    {
        $this->authorizeAccount();
        $request->validate(['domain_uuid' => ['required', 'uuid']]);
        $domain = Domain::whereKey($request->domain_uuid)->firstOrFail();
        $customer = FonimoCustomerSettings::get($domain->getKey());
        $protocol = MobileAppSettings::value('fonimo_conn_protocol', 'udp');

        return response()->json([
            'configured' => (bool) $customer,
            'settings' => $customer ? Arr::except($customer, ['org_id', 'chat_domain']) : [
                'company_name' => $domain->domain_description ?: $domain->domain_name,
                'sip_domain' => MobileAppSettings::value('fonimo_default_sip_domain', ''),
                'domain' => '',
                'port' => MobileAppSettings::value('fonimo_default_sip_port')
                    ?? (get_domain_setting('line_sip_port', $domain->getKey()) ?: '5060'),
                'protocol' => in_array($protocol, ['udp', 'tcp', 'tls'], true) ? $protocol : 'udp',
                'realm' => $domain->domain_name,
                'outbound_proxy' => MobileAppSettings::value('fonimo_proxy'),
            ],
            'users' => MobileAppUsers::where('domain_uuid', $domain->getKey())->where('provider', 'fonimo')->count(),
        ]);
    }

    public function customer(Request $request, FonimoApiService $api)
    {
        $this->authorizeAccount();
        $domain = $request->validate(['domain_uuid' => ['required', 'uuid', 'exists:v_domains,domain_uuid']])['domain_uuid'];

        return Cache::lock("mobile-app:domain:$domain", 120)->block(5, function () use ($request, $domain, $api) {
            $account = FonimoCustomerSettings::get($domain);
            if ($request->isMethod('delete')) {
                abort_unless($account, 404);
                if (MobileAppUsers::where('domain_uuid', $domain)->where('provider', 'fonimo')->exists()) {
                    throw ValidationException::withMessages(['provider' => __('Remove the Fonimo users before deleting this customer.')]);
                }
                $api->deleteCustomer($account['org_id']);
                FonimoCustomerSettings::delete($domain);

                return response()->json(['messages' => ['success' => [__('Fonimo customer deleted.')]]]);
            }

            if ($request->isMethod('post') !== ($account === null)) {
                throw ValidationException::withMessages(['provider' => __('Customer settings changed. Reopen the form.')]);
            }
            if (! $account && FonimoCustomerSettings::organizationIds()->where('domain_uuid', $domain)->exists()) {
                throw ValidationException::withMessages(['provider' => __('Enable the existing Fonimo customer in Domain Settings first.')]);
            }
            $credentialRule = $account ? 'nullable' : 'required';
            $settings = $request->validate([
                'company_name' => ['required', 'string', 'max:255'],
                'first_name' => ['required', 'string', 'max:255'],
                'last_name' => ['required', 'string', 'max:255'],
                'company_email' => ['required', 'email'],
                'username' => [$credentialRule, 'string', 'max:255'],
                'password' => [$credentialRule, 'string', 'min:8', 'max:255', 'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*[0-9])(?=.*[^a-zA-Z0-9]).+$/'],
                'sip_domain' => ['required', 'string', 'max:255'],
                'port' => ['required', 'integer', 'between:1,65535'],
                'protocol' => ['required', 'in:udp,tcp,tls'],
                'realm' => ['nullable', 'string', 'max:255'],
                'outbound_proxy' => ['nullable', 'string', 'max:255'],
            ] + ($account ? [] : [
                'domain' => ['required', 'string', 'regex:/\A[a-z0-9]{6,30}\z/'],
            ]), [
                'domain.regex' => __('Use 6 to 30 lowercase letters or digits.'),
            ], [
                'domain' => __('Login domain'),
                'username' => __('Customer username'),
                'password' => __('Customer password'),
            ]);
            if ($account) {
                // Omit unchanged credentials before serializing empty optional settings as clears.
                if (blank($settings['username'] ?? null) || $settings['username'] === ($account['username'] ?? null)) {
                    unset($settings['username']);
                }
                if (blank($settings['password'] ?? null)) {
                    unset($settings['password']);
                }
            }
            $payload = FonimoCustomerSettings::forApi($settings);
            if ($account) {
                $orgId = $account['org_id'];
                $api->updateCustomer($orgId, array_map(fn ($value) => $value ?? '', $payload));
            } else {
                $result = $api->createCustomer(array_filter($payload, static fn ($value) => filled($value)) + ['external_id' => $domain]);
                $orgId = $result['uuid'];
            }
            FonimoCustomerSettings::save($domain, $orgId, Arr::except($settings, ['password']));
            if (! $account) {
                Log::info('Fonimo customer link saved.', ['external_id' => $domain]);
            }

            return response()->json(['messages' => ['success' => [__('Fonimo customer saved.')]]]);
        });
    }
}
