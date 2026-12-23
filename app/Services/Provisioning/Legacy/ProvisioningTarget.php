<?php

namespace App\Services\Provisioning\Legacy;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final readonly class ProvisioningTarget
{
    public function __construct(public string $mac, public string $file) {}

    public static function resolve(Request $request): ?self
    {
        $path = preg_replace('#^(?:app/)?provision/*#', '', $request->decodedPath());
        $args = self::arguments($path);
        if ($args === null) {
            return null;
        }

        // Nginx used to append the original query string to its rewrite arguments.
        foreach (['mac', 'address', 'file', 'name', 'ext'] as $key) {
            if ($request->has($key)) {
                if (! is_scalar($request->input($key, '')) && $request->input($key) !== null) {
                    return null;
                }
                $args[$key] = (string) $request->input($key);
            }
        }

        $mac = $args['mac'] ?? $args['address'] ?? '';
        if ($mac === '' && preg_match('/^SEP([a-f0-9]{12})/i', $args['name'] ?? '', $match)) {
            $mac = $match[1];
        }
        if ($mac === '' && ! empty($args['ext'])) {
            $mac = DB::table('v_devices as d')
                ->join('v_device_lines as l', 'l.device_uuid', '=', 'd.device_uuid')
                ->whereColumn('l.domain_uuid', 'd.domain_uuid')
                ->join('v_domains as n', 'n.domain_uuid', '=', 'd.domain_uuid')
                ->where('n.domain_name', $request->getHost())->where('n.domain_enabled', 'true')
                ->where('l.user_id', $args['ext'])->where('d.device_enabled', 'true')
                ->whereIn('d.device_vendor', ['escene', 'grandstream'])->value('d.device_address') ?? '';
        }
        if ($mac === '' || $mac === '000000000000') {
            $mac = self::agentMac((string) $request->userAgent()) ?: $mac;
        }

        $mac = strtolower(str_replace([':', '-', '.'], '', $mac));
        $file = $args['file'] ?? '';
        if (! preg_match('/^[a-f0-9]{12}$/D', $mac) || str_contains($file, '..')
            || preg_match('~[/\\\\:\x00-\x1f]~', $file)) {
            return null;
        }

        return new self($mac, $file);
    }

    /** The filename aliases previously implemented by the nginx site template. */
    private static function arguments(string $path): ?array
    {
        return match (true) {
            $path === '', $path === 'index.php' => [],
            (bool) preg_match('/^algom([a-f0-9]{12})\.conf$/i', $path, $m) => ['mac' => $m[1], 'file' => 'algom{$mac}.conf'],
            (bool) preg_match('/^MN_([a-f0-9]{12})\.cfg$/i', $path, $m) => ['mac' => $m[1], 'file' => 'MN_{$mac}.cfg'],
            $path === 'MN_Generic.cfg' => ['mac' => '08000f000000', 'file' => $path],
            (bool) preg_match('#^(?:pb/)?([a-f0-9]{12})/phonebook\.xml$#i', $path, $m) => ['mac' => $m[1], 'file' => 'phonebook.xml'],
            (bool) preg_match('#^(\d{5})/cfg[a-f0-9]{12}\.xml$#i', $path, $m) => ['ext' => $m[1]],
            (bool) preg_match('/^(?:cfg|VCS754_)?([a-f0-9]{12}|(?:[a-f0-9]{2}[:-]){5}[a-f0-9]{2})(?:\.xml|\.cfg)?$/i', $path, $m) => ['mac' => $m[1]],
            (bool) preg_match('/^y\d{12}(?:\.cfg|\.boot)?$/i', $path),
            in_array($path, ['aastra.cfg', 'features.cfg'], true) => ['file' => $path],
            (bool) preg_match('/^phone([a-f0-9]{12})\.cfg$/i', $path, $m) => ['mac' => $m[1], 'file' => 'phoneMAC.cfg'],
            (bool) preg_match('/^(?:(?:SPIP|VVX|SSIP|Trio|EdgeE)\d{3,4}|SSDuo)-([a-f0-9]{12})\.cfg$/i', $path, $m) => ['mac' => $m[1], 'file' => 'custom.cfg'],
            (bool) preg_match('/^([a-f0-9]{12})-phone\.cfg$/i', $path, $m) => ['mac' => $m[1]],
            // Render the generic Polycom phonebook for current and cached master configs.
            $path === '000000000000-directory.xml', $path === 'directories/000000000000-directory.xml' => ['file' => '{$mac}-directory.xml'],
            (bool) preg_match('/^([a-f0-9]{12})-((?:sip|site|web)\.cfg|directory\.xml)$/i', $path, $m) => ['mac' => $m[1], 'file' => $m[2]],
            (bool) preg_match('/^([a-f0-9]{12})-((?:registration|contacts|smartblf)\.cfg)$/i', $path, $m) => ['mac' => $m[1], 'file' => '{$mac}-'.$m[2]],
            (bool) preg_match('#^file/([^/]+\.(?:xml|cfg))$#i', $path, $m) => ['file' => $m[1]],
            (bool) preg_match('/^(\d{1,11})_(Extern|Phonebook)\.xml$/i', $path, $m) => ['ext' => $m[1], 'file' => '{$mac}_'.strtolower($m[2]).'.xml'],
            (bool) preg_match('#^pb([a-f0-9-]{12,17})/directory\.xml$#i', $path, $m) => ['mac' => $m[1], 'file' => 'directory.xml'],
            default => null,
        };
    }

    private static function agentMac(string $agent): string
    {
        if (preg_match('/Polycom.*SN:([a-f0-9]{12})/i', $agent, $m)
            || preg_match('/^Aastra.*MAC:([a-f0-9-]{17})/i', $agent, $m)
            || preg_match('/^(?:AUDC-IPPhone|Fanvil|Flyingvoice|Grandstream|Htek|Panasonic|Yealink|VP530).*?((?:[a-f0-9]{2}[:-]?){5}[a-f0-9]{2})\)?\s*$/i', $agent, $m)) {
            return $m[1];
        }

        return '';
    }
}
