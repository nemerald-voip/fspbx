<?php

namespace App\Console\Commands\Updates;

use App\Services\FreeswitchEslService;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use Throwable;

class Update240
{
    private const OLD_SESSION_RATE = 30;
    private const SESSION_RATE = 40;

    public function apply(): bool
    {
        // Only the old default is raised; any other value was chosen by an administrator or a newer install.
        try {
            $this->raiseConfiguredSessionRate();
        } catch (Throwable $exception) {
            echo 'WARNING: Check sessions-per-second in FreeSWITCH switch.conf.xml. Continuing the update. '.$exception->getMessage()."\n";
        }

        try {
            $this->raiseRunningSessionRate();
        } catch (Throwable $exception) {
            echo 'WARNING: Could not check the running FreeSWITCH session rate. Continuing the update. '.$exception->getMessage()."\n";
        }

        return true;
    }

    private function raiseConfiguredSessionRate(): void
    {
        $directory = DB::table('v_default_settings')->where([
            'default_setting_category' => 'switch',
            'default_setting_subcategory' => 'conf',
            'default_setting_name' => 'dir',
            'default_setting_enabled' => 'true',
        ])->value('default_setting_value');
        $path = rtrim($directory ?: '/etc/freeswitch', '/').'/autoload_configs/switch.conf.xml';
        if (! is_file($path)) {
            return;
        }

        $document = Update212::xml(Update212::read($path));
        $changed = false;
        foreach ((new DOMXPath($document))->query('/configuration/settings/param[@name="sessions-per-second"]') as $param) {
            if (trim($param->getAttribute('value')) === (string) self::OLD_SESSION_RATE) {
                $param->setAttribute('value', (string) self::SESSION_RATE);
                $changed = true;
            }
        }
        if ($changed) {
            $file = stat($path);
            Update212::atomicWrite(realpath($path), $document->saveXML(), $file['mode'] & 07777, [$file['uid'], $file['gid']]);
            echo 'Raised sessions-per-second to '.self::SESSION_RATE." in switch.conf.xml.\n";
        }
    }

    /** FreeSWITCH reads switch.conf.xml only at startup, so change the running limit too. */
    private function raiseRunningSessionRate(): void
    {
        $freeswitch = app(FreeswitchEslService::class);
        $current = $freeswitch->executeCommand('fsctl sps', false);
        if (! is_string($current) || ! preg_match('/(\d+)\s*$/', $current, $match)
            || (int) $match[1] !== self::OLD_SESSION_RATE) {
            $freeswitch->disconnect();

            return;
        }

        $result = $freeswitch->executeCommand('fsctl sps '.self::SESSION_RATE);
        if (is_string($result) && str_starts_with($result, '+OK')) {
            echo 'Raised the running FreeSWITCH session rate to '.self::SESSION_RATE." per second.\n";
        }
    }
}
