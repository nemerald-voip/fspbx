<?php

namespace App\Console\Commands\Updates;

use App\Console\Commands\Updates\Concerns\UpgradesPhpPackages;

class Update210
{
    use UpgradesPhpPackages;

    public function apply(): bool
    {
        $this->upgradePhpPackages();

        return true;
    }
}
