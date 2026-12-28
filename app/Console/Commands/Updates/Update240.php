<?php

namespace App\Console\Commands\Updates;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

class Update240
{
    public function apply(): bool
    {
        // Wait for Composer and the refreshed configuration before restarting the listener.
        return true;
    }

    public function afterRouteCache(): bool
    {
        if (!File::exists('/etc/systemd/system/fspbx-sip-firewall.service')) {
            return true;
        }

        return Process::timeout(120)->run(
            ['systemctl', 'try-restart', 'fspbx-sip-firewall.service'],
            static function (string $type, string $output) {
                echo $output;
            }
        )->successful();
    }
}
