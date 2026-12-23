<?php

namespace App\Services\MobileApps;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

/** One successful extension creation, explicitly armed for a single account and SIP username. */
final class FonimoExtensionCapture
{
    public const CAPTURE_NEXT = 'fonimo:extension:capture-next';
    public const CAPTURED_RESPONSE = 'fonimo:extension:captured-response';

    public static function captureIfArmed(Response $response, #[\SensitiveParameter] array $data): void
    {
        try {
            $target = Cache::get(self::CAPTURE_NEXT);
            if (! is_array($target)) {
                return;
            }
            foreach (['external_id', 'company_uuid', 'sip_username'] as $field) {
                if (! isset($target[$field]) || $target[$field] !== ($data[$field] ?? null)) {
                    return;
                }
            }
            // The response may contain passwords. Never log it or save the request.
            $capture = Crypt::encrypt([
                'target' => $target,
                'captured_at' => now()->toIso8601String(),
                'status' => $response->status(),
                'headers' => $response->headers(),
                'body' => $response->body(),
            ]);
            if (Cache::add(self::CAPTURED_RESPONSE, $capture, now()->addHour())) {
                Cache::forget(self::CAPTURE_NEXT);
            }
        } catch (\Throwable) {
            Log::warning('Unable to capture Fonimo extension response.');
        }
    }
}
