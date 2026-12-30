<?php

namespace App\Console\Commands\Updates;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

class Update241
{
    public function apply(): bool
    {
        // Load the fixed SIP listener after Composer and the cache rebuild.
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
