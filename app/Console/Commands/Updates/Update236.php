<?php

namespace App\Console\Commands\Updates;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

class Update236
{
    public function apply(): bool
    {
        if (!File::exists('/etc/systemd/system/fspbx-sip-firewall.service')) {
            return true;
        }

        // The listener must resubscribe to receive rejected call authentication events.
        return Process::timeout(120)->run(
            ['systemctl', 'try-restart', 'fspbx-sip-firewall.service'],
            static function (string $type, string $output) {
                echo $output;
            }
        )->successful();
    }

    public function getSupervisorProgramsToRestart(): array
    {
        return ['fs-cdr-service'];
    }
}
