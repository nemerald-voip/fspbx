<?php

namespace App\Console\Commands;

use App\Console\Commands\Updates\Update101;
use App\Console\Commands\Updates\Update102;
use App\Console\Commands\Updates\Update110;
use App\Console\Commands\Updates\Update111;
use App\Console\Commands\Updates\Update112;
use App\Console\Commands\Updates\Update113;
use App\Console\Commands\Updates\Update114;
use App\Console\Commands\Updates\Update120;
use App\Console\Commands\Updates\Update121;
use App\Console\Commands\Updates\Update131;
use App\Console\Commands\Updates\Update145;
use App\Console\Commands\Updates\Update150;
use App\Console\Commands\Updates\Update160;
use App\Console\Commands\Updates\Update161;
use App\Console\Commands\Updates\Update162;
use App\Console\Commands\Updates\Update163;
use App\Console\Commands\Updates\Update164;
use App\Console\Commands\Updates\Update165;
use App\Console\Commands\Updates\Update166;
use App\Console\Commands\Updates\Update167;
use App\Console\Commands\Updates\Update168;
use App\Console\Commands\Updates\Update169;
use App\Console\Commands\Updates\Update170;
use App\Console\Commands\Updates\Update171;
use App\Console\Commands\Updates\Update172;
use App\Console\Commands\Updates\Update174;
use App\Console\Commands\Updates\Update175;
use App\Console\Commands\Updates\Update176;
use App\Console\Commands\Updates\Update177;
use App\Console\Commands\Updates\Update178;
use App\Console\Commands\Updates\Update179;
use App\Console\Commands\Updates\Update180;
use App\Console\Commands\Updates\Update181;
use App\Console\Commands\Updates\Update183;
use App\Console\Commands\Updates\Update184;
use App\Console\Commands\Updates\Update185;
use App\Console\Commands\Updates\Update187;
use App\Console\Commands\Updates\Update188;
use App\Console\Commands\Updates\Update189;
use App\Console\Commands\Updates\Update190;
use App\Console\Commands\Updates\Update191;
use App\Console\Commands\Updates\Update192;
use App\Console\Commands\Updates\Update193;
use App\Console\Commands\Updates\Update194;
use App\Console\Commands\Updates\Update195;
use App\Console\Commands\Updates\Update196;
use App\Console\Commands\Updates\Update197;
use App\Console\Commands\Updates\Update198;
use App\Console\Commands\Updates\Update199;
use App\Console\Commands\Updates\Update200;
use App\Console\Commands\Updates\Update203;
use App\Console\Commands\Updates\Update204;
use App\Console\Commands\Updates\Update205;
use App\Console\Commands\Updates\Update206;
use App\Console\Commands\Updates\Update207;
use App\Console\Commands\Updates\Update210;
use App\Console\Commands\Updates\Update211;
use App\Console\Commands\Updates\Update212;
use App\Console\Commands\Updates\Update213;
use App\Console\Commands\Updates\Update220;
use App\Console\Commands\Updates\Update222;
use App\Console\Commands\Updates\Update225;
use App\Console\Commands\Updates\Update232;
use App\Console\Commands\Updates\Update233;
use App\Console\Commands\Updates\Update234;
use App\Console\Commands\Updates\Update235;
use App\Console\Commands\Updates\Update236;
use App\Console\Commands\Updates\Update238;
use App\Console\Commands\Updates\Update239;
use App\Console\Commands\Updates\Update240;
use App\Console\Commands\Updates\Update241;
use App\Console\Commands\Updates\Update0917;
use App\Console\Commands\Updates\Update0918;
use App\Console\Commands\Updates\Update0925;
use App\Console\Commands\Updates\Update0940;
use App\Console\Commands\Updates\Update0941;
use App\Console\Commands\Updates\Update0942;
use App\Console\Commands\Updates\Update0951;
use App\Console\Commands\Updates\Update0955;
use App\Console\Commands\Updates\Update0961;
use App\Console\Commands\Updates\Update0965;
use App\Console\Commands\Updates\Update0966;
use App\Console\Commands\Updates\Update0967;
use App\Console\Commands\Updates\Update0969;
use App\Console\Commands\Updates\Update0970;
use App\Services\GitHubApiService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process as LaravelProcess;
use Symfony\Component\Process\Process;

class UpdateApp extends Command
{
    // Horizon has its own termination signal. Optional modules declare their workers separately.
    public const PHP_SUPERVISOR_PROGRAMS = [
        'reverb', 'fs-cdr-service', 'fs-esl-listener-emergency', 'fs-esl-listener-call-webhooks',
    ];

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:update';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Apply recent updates';

    protected $githubApiService;


    public function __construct(GitHubApiService $githubApiService)
    {
        parent::__construct();
        $this->githubApiService = $githubApiService;
    }

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Starting update...');

        // Check the incoming lock before applying hooks or recording a new version.
        if (! $this->platformRequirementsMet()) {
            return self::FAILURE;
        }

        $currentVersion = config('app.version');

        // Always get latest version directly from the file (not the config cache)
        $versionConfigFile = base_path('config/version.php');
        $downloadedVersionArray = include($versionConfigFile);
        $downloadedVersion = $downloadedVersionArray['release'] ?? null;

        // Verify the release before update hooks, seeders, or service changes.
        // Never turn a missing artifact into an automatic production build.
        $this->executeCommand('php artisan frontend:install --prepare', 240);

        // Never run update hooks against a mixture of Laravel 10 classes in
        // memory and Laravel 11 classes on disk after Composer replaces vendor.
        if (version_compare($this->laravel->version(), '11.0.0', '<')) {
            $this->info('Installing Laravel 11 and restarting the updater...');
            $this->executeCommand('composer install --no-interaction', 300);
            $this->executeCommand('FSPBX_LARAVEL_11_UPGRADE=1 php artisan app:update', null);

            return self::SUCCESS;
        }

        // Define version-specific steps using an array
        $updateSteps = [
            '0.9.17' => Update0917::class,
            '0.9.18' => Update0918::class,
            '0.9.25' => Update0925::class,
            '0.9.40' => Update0940::class,
            '0.9.41' => Update0941::class,
            '0.9.42' => Update0942::class,
            '0.9.51' => Update0951::class,
            '0.9.55' => Update0955::class,
            '0.9.61' => Update0961::class,
            '0.9.65' => Update0965::class,
            '0.9.66' => Update0966::class,
            '0.9.67' => Update0967::class,
            '0.9.69' => Update0969::class,
            '0.9.70' => Update0970::class,
            '1.0.1' => Update101::class,
            '1.0.2' => Update102::class,
            '1.1.0' => Update110::class,
            '1.1.1' => Update111::class,
            '1.1.2' => Update112::class,
            '1.1.3' => Update113::class,
            '1.1.4' => Update114::class,
            '1.2.0' => Update120::class,
            '1.2.1' => Update121::class,
            '1.3.1' => Update131::class,
            '1.4.5' => Update145::class,
            '1.5.0' => Update150::class,
            '1.6.0' => Update160::class,
            '1.6.1' => Update161::class,
            '1.6.2' => Update162::class,
            '1.6.3' => Update163::class,
            '1.6.4' => Update164::class,
            '1.6.5' => Update165::class,
            '1.6.6' => Update166::class,
            '1.6.7' => Update167::class,
            '1.6.8' => Update168::class,
            '1.6.9' => Update169::class,
            '1.7.0' => Update170::class,
            '1.7.1' => Update171::class,
            '1.7.2' => Update172::class,
            '1.7.4' => Update174::class,
            '1.7.5' => Update175::class,
            '1.7.6' => Update176::class,
            '1.7.7' => Update177::class,
            '1.7.8' => Update178::class,
            '1.7.9' => Update179::class,
            '1.8.0' => Update180::class,
            '1.8.1' => Update181::class,
            '1.8.3' => Update183::class,
            '1.8.4' => Update184::class,
            '1.8.5' => Update185::class,
            '1.8.7' => Update187::class,
            '1.8.8' => Update188::class,
            '1.8.9' => Update189::class,
            '1.9.0' => Update190::class,
            '1.9.1' => Update191::class,
            '1.9.2' => Update192::class,
            '1.9.3' => Update193::class,
            '1.9.4' => Update194::class,
            '1.9.5' => Update195::class,
            '1.9.6' => Update196::class,
            '1.9.7' => Update197::class,
            '1.9.8' => Update198::class,
            '1.9.9' => Update199::class,
            '2.0.0' => Update200::class,
            '2.0.3' => Update203::class,
            '2.0.4' => Update204::class,
            '2.0.5' => Update205::class,
            '2.0.6' => Update206::class,
            '2.0.7' => Update207::class,
            '2.1.0' => Update210::class,
            '2.1.1' => Update211::class,
            '2.1.2' => Update212::class,
            '2.1.3' => Update213::class,
            '2.2.0' => Update220::class,
            '2.2.2' => Update222::class,
            '2.2.5' => Update225::class,
            '2.3.2' => Update232::class,
            '2.3.3' => Update233::class,
            '2.3.4' => Update234::class,
            '2.3.5' => Update235::class,
            '2.3.6' => Update236::class,
            '2.3.8' => Update238::class,
            '2.3.9' => Update239::class,
            '2.4.0' => Update240::class,
            '2.4.1' => Update241::class,
            // Add more versions as needed
        ];

        $frameworkUpgraded = getenv('FSPBX_LARAVEL_11_UPGRADE') === '1';
        $afterRouteCache = [];
        $supervisorProgramsToInstall = [];
        $supervisorProgramsToRestart = $frameworkUpgraded
            ? self::PHP_SUPERVISOR_PROGRAMS
            : [];

        foreach ($updateSteps as $version => $updateClass) {
            if (version_compare($version, $downloadedVersion, '>')) {
                continue;
            }

            $upgrading = version_compare($currentVersion, $version, '<');
            if (method_exists($updateClass, 'afterRouteCache')) {
                $pending = storage_path("framework/update-{$version}-routes.pending");
                if ($upgrading && ! @touch($pending)) {
                    $this->warn("Could not save the route update retry flag at {$pending}.");
                }
                if ($upgrading || is_file($pending)) {
                    $afterRouteCache[$updateClass] = $pending;
                }
            }
            // The version is saved before Composer and the cache rebuild.
            // Keep a local retry flag until Supervisor confirms the new worker.
            if (method_exists($updateClass, 'getSupervisorProgramsToInstall')) {
                foreach (app($updateClass)->getSupervisorProgramsToInstall() as $program) {
                    $pending = storage_path("framework/{$program}.pending");
                    if ($upgrading && ! @touch($pending)) {
                        $this->warn("Could not save the retry flag at {$pending}. Continuing with the Supervisor installation.");
                    }
                    if ($upgrading || is_file($pending)) {
                        $supervisorProgramsToInstall[$program] = $pending;
                    }
                }
            }

            if ($upgrading) {
                $this->info("Applying update steps for version $version...");
                // Create instance of the class and call the apply() method
                $updateInstance = app($updateClass);
                if (!$updateInstance->apply()) {
                    // If the update fails, stop further updates and exit with failure
                    $this->error("Update to version $version failed. Stopping further updates.");
                    exit(1);
                }

                if (method_exists($updateInstance, 'getSupervisorProgramsToRestart')) {
                    $supervisorProgramsToRestart = array_unique(array_merge(
                        $supervisorProgramsToRestart,
                        $updateInstance->getSupervisorProgramsToRestart()
                    ));
                }

                // If the update is successful, call the version:set command
                $this->call('version:set', ['version' => $version, '--force' => true]);
                $currentVersion = $version;
                $this->info("Version successfully updated to $version.");
            }
        }

        if (version_compare($currentVersion, $downloadedVersion, '<')) {
            // Call version:set to update the version to the latest one, even if no steps were needed
            $this->call('version:set', ['version' => $downloadedVersion, '--force' => true]);
            $this->info("Version successfully updated to $downloadedVersion.");
        }

        // Composer install
        if (! $frameworkUpgraded) {
            $this->executeCommand('composer install --no-interaction', 300);
        }

        // Let config:cache read the installed VERSION written to .env by version:set.
        // The updater may have inherited the previous version during the Laravel upgrade.
        $this->executeCommand('env -u VERSION php artisan config:cache');

        // Optional module updates must never block the application update.
        try {
            $moduleRefreshExitCode = $this->call('modules:refresh');
        } catch (\Throwable $exception) {
            $moduleRefreshExitCode = 1;
            $this->warn('Module refresh failed: '.$exception->getMessage());
        }

        if ($moduleRefreshExitCode !== 0) {
            $this->warn('Module updates were skipped or incomplete. Continuing the application update. Retry with php artisan modules:refresh after resolving the warning.');
        }

        $this->executeCommand('php artisan route:cache');
        foreach ($afterRouteCache as $updateClass => $pending) {
            $component = $updateClass === Update239::class ? 'Nginx provisioning' : 'SIP Firewall';
            // A host configuration failure must not stop the remaining update steps.
            try {
                $activated = app($updateClass)->afterRouteCache();
            } catch (\Throwable $error) {
                $activated = false;
                $this->warn("Could not activate $component. ".$error->getMessage());
            }
            if (! $activated) {
                $this->warn("$component update incomplete. Continuing the application update.");
                if (is_file($pending)) {
                    $this->warn("Resolve the $component warning and rerun php artisan app:update to retry.");
                }
                continue;
            }
            if (is_file($pending) && ! @unlink($pending)) {
                $this->warn("Could not remove the completed route update flag at {$pending}.");
            }
        }
        $this->executeCommand('php artisan queue:restart');
        $this->runArtisanCommand('horizon:terminate');

        //Seed the db
        $this->executeCommand('php artisan db:seed --force');

        $this->info("Seeding Templates...");
        // Run prov:templates:seed in a subprocess too
        $this->executeCommand('php artisan prov:templates:seed --no-interaction', 300);
        $this->executeCommand('php artisan dialplan:templates:seed --no-interaction', 300);
        $this->executeCommand('php artisan email:templates:seed --no-interaction', 300);

        // Create storage link
        $this->runArtisanCommand('storage:link', ['--force' => true]);

        // Module refresh installs its own licensed, prebuilt assets.
        $this->executeCommand('php artisan frontend:install --activate', 60);

        // Output the current working directory
        $currentDirectory = $this->getCurrentDirectory();
        $this->info('Current working directory: ' . $currentDirectory);

        // Change ownership of the current directory
        $this->changeDirectoryOwnership($currentDirectory);

        $modulePrograms = app(\App\Services\ProFeaturesService::class)->getSupervisorProgramsToRestart();
        // Installation handles the restart, including requests from earlier
        // releases. Never fall back to restarting a stale definition on failure.
        foreach ($supervisorProgramsToInstall as $program => $pending) {
            $this->installSupervisorProgram($program, $pending);
        }
        $supervisorProgramsToRestart = array_diff(
            array_merge($supervisorProgramsToRestart, $modulePrograms),
            array_keys($supervisorProgramsToInstall)
        );
        if (!empty($supervisorProgramsToRestart)) {
            $this->restartSupervisorPrograms($supervisorProgramsToRestart);
        }

        try {
            $toolSyncExitCode = $this->call('ai-agents:sync-provider-tools', [
                '--delay' => 300,
                '--reason' => 'app-update',
            ]);
        } catch (\Throwable $exception) {
            $toolSyncExitCode = 1;
            report($exception);
        }

        if ($toolSyncExitCode !== 0) {
            $this->warn('AI provider tool synchronization could not be queued. Use the Sync Tools action on the AI Agents page after the update.');
        }

        $this->call('business-hours:check-calendars');
        $this->info('Update completed successfully!');
    }

    private function platformRequirementsMet(): bool
    {
        $result = LaravelProcess::path(base_path())->run('composer check-platform-reqs --lock --no-interaction --format=json');
        if ($result->successful()) {
            return true;
        }

        $checks = json_decode($result->output(), true);
        $failures = collect($checks)->whereIn('status', ['failed', 'missing']);
        if ($failures->isEmpty()) {
            $this->error(trim($result->errorOutput()) ?: 'Composer could not check the platform requirements.');
        }

        foreach ($failures as $check) {
            $required = $check['failed_requirement'];
            $installed = $check['status'] === 'missing' ? 'missing' : "installed {$check['version']}";
            $this->error("{$required['source']} requires {$check['name']} {$required['constraint']} ({$installed}).");
        }

        return false;
    }

    protected function executeCommand($command, $timeout = 60, $failOnError = true)
    {
        $process = Process::fromShellCommandline($command);
        $process->setTimeout($timeout);

        if (Process::isTtySupported()) {
            $process->setTty(true);
        }

        $process->run(function ($type, $buffer) {
            if (Process::ERR === $type) {
                $this->error($buffer);
            } else {
                $this->output->write($buffer);
            }
        });

        if (!$process->isSuccessful()) {
            $this->error("Command '$command' failed.");

            if ($failOnError) {
                exit(1);
            }
        }
    }

    /**
     * Run artisan command with optional array of options.
     */
    protected function runArtisanCommand($command, array $options = [])
    {
        $exitCode = $this->call($command, $options);
        if ($exitCode !== 0) {
            $this->error("Artisan command '$command' failed.");
            exit(1);
        }
    }

    /**
     * Retrieve the current working directory
     */
    protected function getCurrentDirectory()
    {
        return getcwd();
    }

    /**
     * Change ownership of the specified directory to www-data:www-data.
     */
    protected function changeDirectoryOwnership($directory)
    {
        $this->info("Changing ownership of directory: $directory");

        // Execute the chown command
        $this->executeCommand("chown -R www-data:www-data $directory");
    }

    private function installSupervisorProgram(string $program, string $pending): void
    {
        $source = base_path("install/{$program}.conf");
        $target = "/etc/supervisor/conf.d/{$program}.conf";
        $this->info("Installing Supervisor program: {$program}");

        try {
            LaravelProcess::timeout(15)->run(['install', '-C', '-m', '0644', '-o', 'root', '-g', 'root', $source, $target])->throw();

            // A targeted update rereads the files and automatically starts a
            // new or changed autostart group. An unchanged group needs a restart.
            $update = LaravelProcess::timeout(150)->run(['supervisorctl', 'update', $program])->throw();
            if (! preg_match('/^'.preg_quote($program, '/').': (added|updated) process group$/m', $update->output())) {
                LaravelProcess::timeout(150)->run(['supervisorctl', 'restart', $program])->throw();
            }

            // Supervisor can return from update before startsecs has elapsed.
            $deadline = time() + 15;
            do {
                $status = LaravelProcess::timeout(15)->run(['supervisorctl', 'status', $program]);
                [$name, $state] = array_pad(preg_split('/\s+/', trim($status->output()), 3), 2, '');
                if ($name === $program && $state === 'RUNNING' && $status->successful()) {
                    if (is_file($pending) && ! @unlink($pending)) {
                        $this->warn("Remove {$pending} to prevent another restart on the next update.");
                    }
                    $this->info("Supervisor program {$program} is running.");
                    return;
                }
                if ($state !== 'STARTING' || time() >= $deadline) {
                    throw new \RuntimeException(trim($status->output().' '.$status->errorOutput()));
                }
                sleep(1);
            } while (true);
        } catch (\Throwable $exception) {
            $this->warn("Could not activate Supervisor program {$program}; continuing the update. ".$exception->getMessage());
            if (is_file($pending)) {
                $this->warn('Fix the problem and rerun php artisan app:update as root to retry the Supervisor installation.');
            } else {
                $this->warn("Retry as root: install -m 0644 {$source} {$target} && supervisorctl update {$program} && supervisorctl restart {$program}");
            }
        }
    }

    protected function restartSupervisorPrograms(array $programs): void
    {
        $programs = array_values(array_filter(array_unique($programs)));

        if (empty($programs)) {
            return;
        }

        try {
            $result = LaravelProcess::timeout(15)->run(['supervisorctl', 'status']);
        } catch (\Throwable $exception) {
            $this->warn('Could not read Supervisor status; continuing the update: '.$exception->getMessage());
            return;
        }

        // Status exits nonzero when any program is stopped. Use the individual
        // states so an intentionally disabled service does not affect others.
        preg_match_all(
            '/^(\S+)\s+(STOPPED|STARTING|RUNNING|BACKOFF|STOPPING|EXITED|FATAL|UNKNOWN)\b/m',
            $result->output(),
            $matches,
            PREG_SET_ORDER
        );
        $states = array_column($matches, 2, 1);

        if (empty($states) && $result->failed()) {
            $this->warn('Could not read Supervisor status; continuing the update: '.trim($result->errorOutput().' '.$result->output()));
            return;
        }

        $restartTargets = [];
        foreach ($programs as $program) {
            $group = str_ends_with($program, ':*') ? substr($program, 0, -2) : $program;
            $programStates = array_filter($states, fn ($name) => $name === $program || str_starts_with($name, $group.':'), ARRAY_FILTER_USE_KEY);

            if (empty($programStates)) {
                $this->info("Skipping Supervisor program {$program}: not configured.");
                continue;
            }

            foreach ($programStates as $name => $state) {
                if ($state === 'RUNNING') {
                    $restartTargets[$name] = true;
                } else {
                    $this->info("Skipping Supervisor program {$name}: {$state}.");
                }
            }
        }

        // Restart each running process separately, including group members, so
        // stopped siblings stay stopped and a failure cannot block the update.
        foreach (array_keys($restartTargets) as $program) {
            $this->info("Restarting Supervisor program: {$program}");

            try {
                $result = LaravelProcess::timeout(150)->run(['supervisorctl', 'restart', $program], function (string $type, string $output) {
                    $this->output->write($output);
                });

                if ($result->failed()) {
                    $this->warn("Could not restart Supervisor program {$program}; continuing the update. Retry: supervisorctl restart {$program}");
                }
            } catch (\Throwable $exception) {
                $this->warn("Could not restart Supervisor program {$program}; continuing the update: ".$exception->getMessage().". Retry: supervisorctl restart {$program}");
            }
        }
    }
}
