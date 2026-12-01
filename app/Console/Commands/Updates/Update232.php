<?php

namespace App\Console\Commands\Updates;

class Update232
{
    public function apply(): bool
    {
        // The updater rebuilds the configuration cache before restarting Supervisor programs.
        return true;
    }

    public function getSupervisorProgramsToRestart(): array
    {
        return ['reverb'];
    }
}
