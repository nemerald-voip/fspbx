<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Illuminate\Http\Request;
use App\Models\MobileAppUsers;
use Illuminate\Support\Facades\Crypt;
use App\Services\MobileApps\MobileAppCredentials;
use App\Services\MobileApps\MobileAppProviderRegistry;
use Illuminate\Support\Facades\Cache;
use App\Models\MobileAppPasswordResetLinks;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class AppsCredentialsController extends Controller
{
    public function showQrCode(Request $request)
    {
        if (!$request->filled('payload')) {
            abort(404);
        }

        try {
            $payload = Crypt::decryptString($request->query('payload'));
        } catch (\Throwable $e) {
            abort(404);
        }

        $qrCode = QrCode::format('png')->generate($payload);

        return response($qrCode, 200)
            ->header('Content-Type', 'image/png')
            // The QR code carries app credentials; keep it out of browser caches.
            ->header('Cache-Control', 'no-store, private');
    }

    private function resolveLink(string $token): array
    {
        $link = MobileAppPasswordResetLinks::where('token', $token)->first();
        abort_unless($link && $link->extension_uuid, 403);
        $extension = $link->extension()->firstOrFail();
        $rows = MobileAppUsers::where('domain_uuid', $extension->domain_uuid)
            ->where('extension_uuid', $link->extension_uuid)
            ->when($link->mobile_app_user_uuid, fn ($query, $id) => $query->whereKey($id))
            ->limit(2)->get();
        $user = $rows->first();
        // Legacy links only identify the extension. Never redirect one to a replacement user.
        abort_unless($rows->count() === 1 && (int) $user->status === 1
            && ($link->mobile_app_user_uuid || ($user->isRingotel() && $user->created_at
                && $link->created_at && $user->created_at->lte($link->created_at))), 403);

        return [$link, $extension, $user];
    }

    public function getPasswordByToken(Request $request): \Inertia\Response
    {
        [$link, $extension, $user] = $this->resolveLink($request->route('token'));
        $login = app(MobileAppProviderRegistry::class)->driver($user->provider)->login($user, $extension->extension);

        return Inertia::render('Auth/MobileAppGetPassword', $login + [
            'display_name' => $extension->effective_caller_id_name,
            'domain' => $link->domain,
            'extension' => $extension->extension,
            'routes' => ['retrieve_password' => route('appsRetrievePasswordByToken', $link->token)],
        ]);
    }

    public function retrievePasswordByToken(Request $request, MobileAppProviderRegistry $providers,
        MobileAppCredentials $credentials): \Illuminate\Http\JsonResponse
    {
        $token = $request->route('token');
        [, $extension] = $this->resolveLink($token);

        return Cache::lock("mobile-app:domain:{$extension->domain_uuid}", 120)->block(5, function () use ($token, $providers, $credentials) {
            [$link, $extension, $user] = $this->resolveLink($token);
            $result = $providers->driver($user->provider)->reset($user, $extension->extension);
            abort_if(empty($result['password']), 502);
            $link->delete();

            return response()->json([
                'qrcode' => $credentials->qr($user, $result),
                'password' => $result['password'],
            ])->header('Cache-Control', 'no-store, private');
        });
    }
}
