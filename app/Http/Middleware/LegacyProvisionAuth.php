<?php

namespace App\Http\Middleware;

use App\Models\Devices;
use App\Services\Provisioning\Legacy\ProvisioningTarget;
use App\Services\Provisioning\ProvisioningAuthPolicy;
use App\Services\Provisioning\ProvisioningSettingsResolver;
use Closure;
use Illuminate\Http\Request;

class LegacyProvisionAuth
{
    public function __construct(
        private ProvisioningSettingsResolver $settings,
        private ProvisioningAuthPolicy $policy,
        private DigestProvisionAuth $auth,
    ) {}

    public function handle(Request $request, Closure $next)
    {
        $target = ProvisioningTarget::resolve($request);
        if (! $target || $target->mac === '000000000000') {
            return response('', 404);
        }

        $matches = Devices::query()->join('v_domains as n', 'n.domain_uuid', '=', 'v_devices.domain_uuid')
            ->where('device_address', $target->mac)
            ->get(['v_devices.*', 'n.domain_name', 'n.domain_enabled']);

        $host = $request->getHost();
        $device = $matches->count() === 1 ? $matches->first() : $matches->firstWhere('domain_name', $host);
        if (! $device || ! filter_var($device->domain_enabled, FILTER_VALIDATE_BOOL) || $device->device_enabled !== 'true') {
            return response('', 404);
        }

        $settings = $this->settings->resolve($device->domain_uuid);
        if (($settings['enabled'] ?? '') !== 'true'
            || (($settings['http_domain_filter'] ?? '') === 'true' && $device->domain_name !== $host)) {
            return response('', 404);
        }

        // A device switched to a Blade template must not gain a weaker
        // credential policy through its old provisioning URL.
        $native = ! $device->device_template && $device->device_template_uuid;
        $useHttp = (($settings['http_auth_enabled'] ?? '') === 'true' || $native)
            && $this->policy->username($settings) !== '';
        if ($useHttp && ! $this->policy->passwords($settings)) {
            return response('', 404);
        }
        $password = (string) ($settings['password'] ?? '');

        $authorized = function (Request $request) use ($target, $settings, $next, $password) {
            if ($password !== '' && (! is_string($request->input('password'))
                || ! hash_equals($password, $request->input('password')))) {
                return response('', 403);
            }
            $request->attributes->set('legacy.target', $target);
            $request->attributes->set('legacy.settings', $settings);

            return $next($request);
        };

        $authSettings = $settings;
        if (! $useHttp) {
            unset($authSettings['http_auth_username']);
        }

        // The standalone script used the PHP session's domain_name as realm.
        // A phone without a browser session received an empty realm.
        return $this->auth->authenticate($request, $authorized, $device, $authSettings, '', legacy: true);
    }
}
