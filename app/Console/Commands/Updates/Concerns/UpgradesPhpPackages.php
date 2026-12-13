<?php

namespace App\Console\Commands\Updates\Concerns;

use App\Console\Commands\UpdateApp;
use Illuminate\Support\Facades\Process;
use Throwable;

trait UpgradesPhpPackages
{
    private bool $phpUpdated = false;

    private function upgradePhpPackages(bool $onlyIfNeeded = false): void
    {
        $this->phpUpdated = false;
        $script = base_path('install/install_php.sh');

        try {
            if ($onlyIfNeeded) {
                $check = Process::run(['bash', $script, '--check-version']);
                if ($check->successful()) {
                    echo $check->output();

                    return;
                }
            }

            Process::timeout(1800)->run([
                'bash', $script, '--upgrade-only',
            ], function (string $type, string $output) {
                echo $output;
            })->throw();

            $this->phpUpdated = true;
        } catch (Throwable $exception) {
            echo 'WARNING: PHP security update was not verified: '.$exception->getMessage()."\n";
            echo "Continuing the application update. PHP may still be vulnerable.\n";
            echo "Resolve the error above, then retry: sudo bash {$script} --upgrade-only\n";
        }
    }

    public function getSupervisorProgramsToRestart(): array
    {
        return $this->phpUpdated ? UpdateApp::PHP_SUPERVISOR_PROGRAMS : [];
    }
}
