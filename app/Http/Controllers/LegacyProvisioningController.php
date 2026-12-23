<?php

namespace App\Http\Controllers;

use App\Services\Provisioning\Legacy\SmartyProvisioner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class LegacyProvisioningController extends Controller
{
    public function serve(Request $request, SmartyProvisioner $renderer): Response
    {
        $device = $request->attributes->get('prov.device');
        $target = $request->attributes->get('legacy.target');
        $settings = $request->attributes->get('legacy.settings');

        if (! $device->device_template && $device->device_template_uuid) {
            $path = $request->route('path');
            if (! $path || $path === 'index.php') {
                $path = $target->file ?: $target->mac.'.cfg';
            }

            return app(ProvisioningController::class)->serve($request, $path);
        }

        $rendered = $renderer->render($device, $settings, $target);
        if ($rendered === null) {
            return response('', 404);
        }

        DB::table('v_devices')->where('domain_uuid', $device->domain_uuid)->where('device_uuid', $device->device_uuid)
            ->update([
                'device_provisioned_date' => now(),
                'device_provisioned_method' => $request->getScheme(),
                'device_provisioned_ip' => $request->ip(),
                'device_provisioned_agent' => (string) $request->userAgent(),
            ]);

        [$file, $body] = $rendered;
        $headers = [
            'Accept-Ranges' => 'bytes',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Type' => 'text/plain',
        ];
        $vendor = strtolower((string) $device->device_vendor);
        if ($request->input('content_type') === 'application/octet-stream') {
            $filename = str_replace(['{$address}', '{$mac}'], $target->mac, $file);
            $headers['Content-Type'] = 'application/octet-stream';
            $headers['Content-Disposition'] = 'attachment; filename="'.addcslashes($filename, '"\\').'"';
            $headers['Content-Description'] = 'File Transfer';
            $headers['Content-Transfer-Encoding'] = 'binary';
        } elseif (! in_array($vendor, ['yealink', 'flyingvoice'], true)
            && ! ($vendor === 'aastra' && str_ends_with($file, '.cfg'))
            && preg_match('/^<\?xml(?:\s+[^>]+\s*)?\?>\s*<(\w+)>.*<\/\1>\s*$/s', $body)) {
            $headers['Content-Type'] = 'text/xml; charset=utf-8';
        }

        $size = strlen($body);
        $status = 200;
        if (preg_match('/^bytes=(\d*)-(\d*)$/D', (string) $request->header('Range'), $range)) {
            $start = $range[1] === '' ? max(0, $size - (int) $range[2]) : (int) $range[1];
            $end = $range[1] === '' || $range[2] === '' ? $size - 1 : min($size - 1, (int) $range[2]);
            if ($start > $end) {
                return response('', 416, ['Content-Range' => "bytes */{$size}"]);
            }
            $headers['Content-Range'] = "bytes {$start}-{$end}/{$size}";
            $body = substr($body, $start, $end - $start + 1);
            $status = 206;
        }
        $headers['Content-Length'] = (string) strlen($body);

        return response($body, $status, $headers);
    }

    /** Older nginx sites served vendor firmware and images directly. */
    public function asset(string $asset): Response
    {
        $directory = match (true) {
            str_ends_with($asset, '.ld') => 'polycom/resources/firmware',
            str_starts_with($asset, 'Yealink') => 'yealink/resources',
            default => 'polycom/resources',
        };
        // Only top-level legacy assets may fall back to the old public directory.
        $sources = basename($asset) === $asset ? [$directory, 'provision'] : [$directory];
        foreach ($sources as $source) {
            $root = realpath(public_path('app/'.$source));
            $path = $root ? realpath($root.'/'.$asset) : false;
            if ($path && str_starts_with($path, $root.'/') && is_file($path) && basename($path) === basename($asset)) {
                return response()->file($path);
            }
        }

        return response('', 404);
    }
}
