<?php

namespace App\Console\Commands\Updates;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

class Update235
{
    public function apply(): bool
    {
        if (!File::exists('/etc/systemd/system/event_guard.service')) {
            return true;
        }

        return Process::timeout(180)->run(
            ['bash', base_path('install/upgrade-sip-firewall.sh')],
            function (string $type, string $output) {
                echo $output;
            }
        )->successful();
    }
}
