<?php

namespace App\Services\MobileApps;

use App\Jobs\SendAppCredentials;
use App\Models\Extensions;
use App\Models\MobileAppPasswordResetLinks;
use App\Models\MobileAppUsers;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class MobileAppCredentials
{
    public function __construct(private MobileAppProviderRegistry $providers) {}

    public function issue(MobileAppUsers $user, Extensions $extension, array $issued): array
    {
        $details = Arr::only($issued, ['domain', 'username', 'password']) + [
            'name' => $extension->effective_caller_id_name,
            'extension' => $extension->extension,
            'username' => $extension->extension,
            'domain' => '',
        ];
        $hidden = filter_var(get_domain_setting('dont_send_user_credentials', $user->domain_uuid), FILTER_VALIDATE_BOOLEAN);
        if ($hidden) {
            $link = new MobileAppPasswordResetLinks();
            $link->extension_uuid = $user->extension_uuid;
            $link->mobile_app_user_uuid = $user->getKey();
            $link->domain = $details['domain'];
            $link->token = Str::random(40);
            $link->save();
            unset($details['password']);
            $details['password_url'] = route('appsGetPasswordByToken', $link->token);
        }
        if ($extension->email && ($hidden || ! empty($details['password']))) {
            SendAppCredentials::dispatch($details + [
                'provider' => $user->provider, 'mobile_app_user_uuid' => $user->getKey(),
                'email' => $extension->email, 'domain_uuid' => $user->domain_uuid,
            ])->onQueue('emails')->afterCommit();
        }
        if (! userCheckPermission('mobile_apps_password_url_show')) {
            unset($details['password_url']);
        }

        return ['user' => $details, 'qrcode' => $this->qr($user, $details)];
    }

    public function qr(MobileAppUsers $user, array $credentials): ?string
    {
        if (empty($credentials['password']) || ! in_array('qr', $this->providers->driver($user->provider)->capabilities(), true)) {
            return null;
        }

        return base64_encode(QrCode::format('png')->generate(json_encode(Arr::only($credentials, ['domain', 'username', 'password']))));
    }
}
