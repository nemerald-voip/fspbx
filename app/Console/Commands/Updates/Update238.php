<?php

namespace App\Console\Commands\Updates;

use App\Console\Commands\Updates\Concerns\UpgradesPhpPackages;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

class Update238
{
    use UpgradesPhpPackages;

    public function apply(): bool
    {
        if (File::isDirectory('/etc/fail2ban')) {
            $migration = Process::timeout(120)->run(
                ['python3', base_path('install/fail2ban/configure.py'), '--upgrade'],
                static function (string $type, string $output) {
                    echo $output;
                }
            );
            if ($migration->failed()) {
                return false;
            }
        }

        $this->upgradePhpPackages(onlyIfNeeded: true);

        return true;
    }
}
