<?php

namespace Tests\Unit;

use App\Console\Commands\UpdateApp;
use App\Console\Commands\Updates\Update236;
use App\Console\Commands\Updates\Update238;
use App\Console\Commands\Updates\Update239;
use App\Services\GitHubApiService;
use App\Services\ProFeaturesService;
use Illuminate\Config\Repository;
use Illuminate\Console\OutputStyle;
use Illuminate\Container\Container;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

class UpdateAppSupervisorRestartTest extends TestCase
{
    private string $directory;
    private Application $app;
    private BufferedOutput $output;
    private $previousContainer;
    private $previousFacadeApplication;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousContainer = Container::getInstance();
        $this->previousFacadeApplication = Facade::getFacadeApplication();
        $this->directory = sys_get_temp_dir().'/fspbx-supervisor-update-'.bin2hex(random_bytes(8));
        mkdir($this->directory.'/config', 0777, true);
        // Skip version-specific deployment steps in this isolated fixture.
        file_put_contents($this->directory.'/config/version.php', '<?php return ["release" => "99.0.0"];');
        $this->app = new Application($this->directory);
        $this->app->instance('config', new Repository(['app' => ['version' => '99.0.0']]));
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($this->app);
        Process::fake();
        Process::preventStrayProcesses();
        $this->output = new BufferedOutput();
    }

    protected function tearDown(): void
    {
        (new Filesystem())->deleteDirectory($this->directory);
        Container::setInstance($this->previousContainer);
        Facade::setFacadeApplication($this->previousFacadeApplication);
        Facade::clearResolvedInstances();
        parent::tearDown();
    }

    private function command(): UpdateApp
    {
        $command = new class($this->createMock(GitHubApiService::class)) extends UpdateApp {
            public bool $interruptAtComposer = false;

            public function restartForTest(array $programs): void
            {
                $this->restartSupervisorPrograms($programs);
            }

            // Isolate the full handle() test from deployments, DB writes, and
            // live host commands. Supervisor uses the separately faked facade.
            protected function executeCommand($command, $timeout = 60, $failOnError = true)
            {
                if ($command === 'php artisan route:cache') {
                    $this->laravel['config']->set('fixture.routes_cached', true);
                }
                if ($this->interruptAtComposer && str_starts_with($command, 'composer install')) {
                    throw new RuntimeException('Interrupted at Composer');
                }
                if (str_starts_with($command, 'supervisorctl')) {
                    throw new RuntimeException('Supervisor must not use the fatal command runner.');
                }
            }

            protected function runArtisanCommand($command, array $options = []) {}

            public function call($command, array $arguments = [])
            {
                if ($command === 'version:set') {
                    $this->laravel['config']->set('app.version', $arguments['version']);
                }
                return 0;
            }
        };
        $command->setLaravel($this->app);
        $command->setOutput(new OutputStyle(new ArrayInput([]), $this->output));

        return $command;
    }

    public function test_missing_and_stopped_programs_are_skipped_while_running_programs_restart(): void
    {
        $commands = [];
        Process::fake(function ($process) use (&$commands) {
            $commands[] = $process->command;
            if ($process->command === ['supervisorctl', 'status']) {
                return Process::result(output: "fs-cdr-service RUNNING pid 123, uptime 1:00:00\nreverb STOPPED Not started\nunrelated RUNNING pid 456, uptime 1:00:00\n", exitCode: 3);
            }
            return Process::result();
        });

        $this->command()->restartForTest(['fs-cdr-service', 'fs-esl-listener-emergency', 'reverb', 'fs-cdr-service', '']);

        $this->assertSame([
            ['supervisorctl', 'status'],
            ['supervisorctl', 'restart', 'fs-cdr-service'],
        ], $commands);
        $output = $this->output->fetch();
        $this->assertStringContainsString('fs-esl-listener-emergency: not configured', $output);
        $this->assertStringContainsString('reverb: STOPPED', $output);
    }

    public function test_only_running_group_members_restart_and_are_deduplicated(): void
    {
        $commands = [];
        Process::fake(function ($process) use (&$commands) {
            $commands[] = $process->command;
            return $process->command === ['supervisorctl', 'status']
                ? Process::result(output: "workers:worker_00 RUNNING pid 123\nworkers:worker_01 STOPPED Not started\nworkers-other:worker_00 RUNNING pid 456\n", exitCode: 3)
                : Process::result();
        });

        $this->command()->restartForTest(['workers', 'workers:*', 'workers:worker_00']);

        $this->assertSame([
            ['supervisorctl', 'status'],
            ['supervisorctl', 'restart', 'workers:worker_00'],
        ], $commands);
    }

    public function test_restart_failures_and_timeouts_do_not_prevent_later_restarts(): void
    {
        $commands = [];
        Process::fake(function ($process) use (&$commands) {
            $commands[] = $process->command;
            if ($process->command === ['supervisorctl', 'status']) {
                return Process::result(output: "fs-cdr-service RUNNING pid 123\nreverb RUNNING pid 456\nfspbx-contact-center-events RUNNING pid 789\n");
            }
            if ($process->command[2] === 'fs-cdr-service') {
                return Process::result(exitCode: 7, output: 'ERROR (spawn error)');
            }
            if ($process->command[2] === 'reverb') {
                throw new RuntimeException('Restart timed out');
            }
            return Process::result();
        });

        $this->command()->restartForTest(['fs-cdr-service', 'reverb', 'fspbx-contact-center-events']);

        $this->assertCount(4, $commands);
        $this->assertSame(['supervisorctl', 'restart', 'fspbx-contact-center-events'], $commands[3]);
        $output = $this->output->fetch();
        $this->assertStringContainsString('fs-cdr-service; continuing the update', $output);
        $this->assertStringContainsString('reverb; continuing the update: Restart timed out', $output);
    }

    public function test_unavailable_supervisor_is_nonblocking(): void
    {
        Process::fake(fn () => Process::result(exitCode: 1, errorOutput: 'unix:///var/run/supervisor.sock no such file'));
        $this->command()->restartForTest(['fs-cdr-service']);
        Process::assertRanTimes(fn ($process) => $process->command === ['supervisorctl', 'status'], 1);
        Process::assertNotRan(fn ($process) => ($process->command[1] ?? '') === 'restart');
        $this->assertStringContainsString('Could not read Supervisor status; continuing the update', $this->output->fetch());
    }

    public function test_status_process_exceptions_are_nonblocking(): void
    {
        Process::fake(function () {
            throw new RuntimeException('Status timed out');
        });
        $this->command()->restartForTest(['fs-cdr-service']);
        $this->assertStringContainsString('continuing the update: Status timed out', $this->output->fetch());
    }

    public function test_empty_restart_list_does_not_call_supervisor(): void
    {
        $this->command()->restartForTest(['']);
        Process::assertNothingRan();
    }

    public function test_reverb_restarts_once_when_installing_2_3_2(): void
    {
        $this->app['config']->set('app.version', '2.3.1');
        $modules = $this->createMock(ProFeaturesService::class);
        $modules->method('getSupervisorProgramsToRestart')->willReturn([]);
        $this->app->instance(ProFeaturesService::class, $modules);
        Process::fake(fn ($process) => $process->command === ['supervisorctl', 'status']
            ? Process::result(output: "reverb RUNNING pid 123\n")
            : Process::result());
        $restart = fn ($process) => $process->command === ['supervisorctl', 'restart', 'reverb'];

        file_put_contents($this->directory.'/config/version.php', '<?php return ["release" => "2.3.2"];');
        $this->command()->handle();
        $this->assertSame('2.3.2', config('app.version'));
        Process::assertRanTimes($restart, 1);

        $this->command()->handle();
        Process::assertRanTimes($restart, 1);
    }

    public function test_cdr_worker_restarts_once_when_crossing_2_3_6(): void
    {
        $this->app->instance('files', $this->createStub(Filesystem::class));
        $this->app['config']->set('app.version', '2.3.5');
        $modules = $this->createStub(ProFeaturesService::class);
        $modules->method('getSupervisorProgramsToRestart')->willReturn([]);
        $this->app->instance(ProFeaturesService::class, $modules);
        Process::fake(fn ($process) => $process->command === ['supervisorctl', 'status']
            ? Process::result(output: "fs-cdr-service RUNNING pid 123\n")
            : Process::result());
        $restart = fn ($process) => $process->command === ['supervisorctl', 'restart', 'fs-cdr-service'];

        foreach (['2.3.6', '2.3.6', '2.3.7'] as $release) {
            file_put_contents($this->directory.'/config/version.php', "<?php return ['release' => '$release'];");
            $this->command()->handle();
            $this->assertSame($release, config('app.version'));
            Process::assertRanTimes($restart, 1);
        }
    }

    public function test_upgrade_restarts_an_installed_sip_firewall_once_after_refreshing_configuration(): void
    {
        mkdir($this->directory.'/storage/framework', 0777, true);
        $files = $this->createStub(Filesystem::class);
        $files->method('exists')->willReturnCallback(fn ($path) => $path === '/etc/systemd/system/fspbx-sip-firewall.service');
        $this->app->instance('files', $files);
        $this->app['config']->set('app.version', '2.3.9');
        $modules = $this->createStub(ProFeaturesService::class);
        $modules->method('getSupervisorProgramsToRestart')->willReturn([]);
        $this->app->instance(ProFeaturesService::class, $modules);
        $restart = fn ($process) => $process->command === ['systemctl', 'try-restart', 'fspbx-sip-firewall.service'];
        Process::fake(function ($process) use ($restart) {
            if ($restart($process)) {
                $this->assertTrue(config('fixture.routes_cached'));
            }
            return Process::result();
        });

        file_put_contents($this->directory.'/config/version.php', '<?php return ["release" => "2.4.0"];');
        $this->command()->handle();
        $this->assertSame('2.4.0', config('app.version'));
        $this->command()->handle();
        Process::assertRanTimes($restart, 1);
    }

    private function prepareCdrUpgrade(array $modulePrograms = [], array $nginxResults = [true]): void
    {
        mkdir($this->directory.'/storage/framework', 0777, true);
        $this->app['config']->set('app.version', '2.3.5');
        // Keep 2.3.6's restart request and 2.3.9's installation request.
        foreach ([Update236::class, Update238::class, Update239::class] as $class) {
            $step = $this->createPartialMock($class, $class === Update239::class ? ['apply', 'afterRouteCache'] : ['apply']);
            $step->expects($this->once())->method('apply')->willReturn(true);
            if ($class === Update239::class) {
                $step->expects($this->exactly(count($nginxResults)))->method('afterRouteCache')
                    ->willReturnCallback(function () use (&$nginxResults) {
                        $this->assertTrue(config('fixture.routes_cached'));
                        $result = array_shift($nginxResults);
                        if ($result instanceof \Throwable) {
                            throw $result;
                        }

                        return $result;
                    });
            }
            $this->app->instance($class, $step);
        }
        $modules = $this->createStub(ProFeaturesService::class);
        $modules->method('getSupervisorProgramsToRestart')->willReturn($modulePrograms);
        $this->app->instance(ProFeaturesService::class, $modules);
        file_put_contents($this->directory.'/config/version.php', '<?php return ["release" => "2.3.9"];');
    }

    public function test_nginx_failures_allow_update_to_finish_and_retry_only_pending_work(): void
    {
        $this->prepareCdrUpgrade(nginxResults: [false, new RuntimeException('Nginx unavailable'), true]);
        Process::fake(fn ($process) => $process->command === ['supervisorctl', 'status', 'fs-cdr-service']
            ? Process::result(output: "fs-cdr-service RUNNING pid 789\n")
            : Process::result());
        $pending = $this->directory.'/storage/framework/update-2.3.9-routes.pending';

        foreach ([1, 2] as $attempt) {
            $this->command()->handle();
            $output = $this->output->fetch();
            $this->assertStringContainsString('Nginx provisioning update incomplete', $output);
            $this->assertStringContainsString('rerun php artisan app:update to retry', $output);
            $this->assertStringContainsString('Update completed successfully!', $output);
            $this->assertStringContainsString($attempt === 1 ? 'fs-cdr-service is running' : 'Nginx unavailable', $output);
            $this->assertFileExists($pending);
            $this->assertSame('2.3.9', config('app.version'));
        }

        $this->command()->handle();
        $this->assertFileDoesNotExist($pending);
        $this->command()->handle();
        Process::assertRanTimes(fn ($process) => $process->command === ['supervisorctl', 'update', 'fs-cdr-service'], 1);
    }

    public static function cdrDefinitions(): array
    {
        return [
            'legacy command' => ["fs-cdr-service: stopped\nfs-cdr-service: updated process group\n", false],
            'missing program' => ["fs-cdr-service: added process group\n", false],
            'already using Artisan' => ['', true],
        ];
    }

    #[DataProvider('cdrDefinitions')]
    public function test_cdr_definition_is_installed_and_restarted_once_when_crossing_239(string $updateOutput, bool $restart): void
    {
        $this->prepareCdrUpgrade();
        $commands = [];
        Process::fake(function ($process) use (&$commands, $updateOutput) {
            if (is_array($process->command)) {
                $commands[] = $process->command;
            }
            return match ($process->command) {
                ['supervisorctl', 'update', 'fs-cdr-service'] => Process::result(output: $updateOutput),
                ['supervisorctl', 'status', 'fs-cdr-service'] => Process::result(output: "fs-cdr-service RUNNING pid 123\n"),
                default => Process::result(),
            };
        });

        $this->command()->handle();
        $this->assertSame('2.3.9', config('app.version'));
        $this->assertStringContainsString('fs-cdr-service is running', $this->output->fetch());
        $this->command()->handle();
        $expected = [
            ['install', '-C', '-m', '0644', '-o', 'root', '-g', 'root', $this->directory.'/install/fs-cdr-service.conf', '/etc/supervisor/conf.d/fs-cdr-service.conf'],
            ['supervisorctl', 'update', 'fs-cdr-service'],
        ];
        if ($restart) {
            $expected[] = ['supervisorctl', 'restart', 'fs-cdr-service'];
        }
        $expected[] = ['supervisorctl', 'status', 'fs-cdr-service'];
        $this->assertSame($expected, $commands);
        $config = file_get_contents(dirname(__DIR__, 2).'/install/fs-cdr-service.conf');
        $this->assertStringContainsString("command=/usr/bin/php artisan cdr:import\n", $config);
        $this->assertStringContainsString("autostart=true\n", $config);
    }

    public static function cdrFailures(): array
    {
        return [['install'], ['update'], ['status']];
    }

    public function test_missing_retry_directory_does_not_prevent_cdr_installation(): void
    {
        $this->prepareCdrUpgrade();
        rmdir($this->directory.'/storage/framework');
        Process::fake(fn ($process) => $process->command === ['supervisorctl', 'status', 'fs-cdr-service']
            ? Process::result(output: "fs-cdr-service RUNNING pid 789\n")
            : Process::result());

        $this->command()->handle();
        $output = $this->output->fetch();
        $this->assertStringContainsString('Could not save the retry flag', $output);
        $this->assertStringContainsString('fs-cdr-service is running', $output);
    }

    public function test_interrupted_upgrade_finishes_cdr_installation_even_when_version_was_saved(): void
    {
        $this->prepareCdrUpgrade();
        Process::fake(fn ($process) => $process->command === ['supervisorctl', 'status', 'fs-cdr-service']
            ? Process::result(output: "fs-cdr-service RUNNING pid 789\n")
            : Process::result());
        $command = $this->command();
        $command->interruptAtComposer = true;
        try {
            $command->handle();
            $this->fail('Expected an interruption after recording 2.3.9.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Interrupted at Composer', $exception->getMessage());
        }
        $this->assertSame('2.3.9', config('app.version'));
        Process::assertNotRan(fn ($process) => ($process->command[0] ?? '') === 'install');

        $this->assertFileExists($this->directory.'/storage/framework/update-2.3.9-routes.pending');
        $this->command()->handle();
        $this->assertFileDoesNotExist($this->directory.'/storage/framework/update-2.3.9-routes.pending');
        $this->command()->handle();
        Process::assertRanTimes(fn ($process) => $process->command === ['supervisorctl', 'update', 'fs-cdr-service'], 1);
        $this->assertStringContainsString('fs-cdr-service is running', $this->output->fetch());
    }

    #[DataProvider('cdrFailures')]
    public function test_failed_cdr_install_warns_without_restarting_a_stale_definition_or_blocking_other_workers(string $failure): void
    {
        $this->prepareCdrUpgrade(['reverb']);
        Process::fake(fn ($process) => match ($process->command) {
            ['supervisorctl', 'status'] => Process::result(output: "fs-cdr-service RUNNING pid 123\nreverb RUNNING pid 456\n"),
            ['supervisorctl', 'update', 'fs-cdr-service'] => $failure === 'update'
                ? Process::result(exitCode: 1, errorOutput: 'Supervisor unavailable')
                : Process::result(output: "fs-cdr-service: updated process group\n"),
            ['supervisorctl', 'status', 'fs-cdr-service'] => Process::result(exitCode: 3, output: "fs-cdr-service FATAL spawn error\n"),
            default => $failure === 'install' && $process->command[0] === 'install'
                ? Process::result(exitCode: 1, errorOutput: 'Permission denied')
                : Process::result(),
        });

        $this->command()->handle();
        Process::assertNotRan(fn ($process) => $process->command === ['supervisorctl', 'restart', 'fs-cdr-service']);
        Process::assertRanTimes(fn ($process) => $process->command === ['supervisorctl', 'update', 'fs-cdr-service'], $failure === 'install' ? 0 : 1);
        Process::assertRanTimes(fn ($process) => $process->command === ['supervisorctl', 'restart', 'reverb'], 1);
        $output = $this->output->fetch();
        $this->assertStringContainsString('Could not activate Supervisor program fs-cdr-service', $output);
        $this->assertStringContainsString('rerun php artisan app:update', $output);
        $this->assertStringNotContainsString('fs-cdr-service is running', $output);
        $this->assertSame('2.3.9', config('app.version'));

        // An interrupted update already recorded 2.3.9. Retry just the pending
        // installation without reapplying that release's database changes.
        Process::fake(fn ($process) => match ($process->command) {
            ['supervisorctl', 'update', 'fs-cdr-service'] => Process::result(output: "fs-cdr-service: updated process group\n"),
            ['supervisorctl', 'status', 'fs-cdr-service'] => Process::result(output: "fs-cdr-service RUNNING pid 789\n"),
            default => Process::result(),
        });
        $this->command()->handle();
        $this->assertStringContainsString('fs-cdr-service is running', $this->output->fetch());
        $this->command()->handle();
        $this->assertStringNotContainsString('Installing Supervisor program', $this->output->fetch());
    }

    public function test_php_patch_restarts_only_running_call_webhook_listeners(): void
    {
        $this->app->instance('files', $this->createStub(Filesystem::class));
        $this->app['config']->set('app.version', '2.3.7');
        file_put_contents($this->directory.'/config/version.php', '<?php return ["release" => "2.3.8"];');
        $modules = $this->createStub(ProFeaturesService::class);
        $modules->method('getSupervisorProgramsToRestart')->willReturn([]);
        $this->app->instance(ProFeaturesService::class, $modules);

        $listener = 'fs-esl-listener-call-webhooks';
        $status = "{$listener}:worker_00 RUNNING pid 123\n{$listener}:worker_01 STOPPED Not started\nsyncthing RUNNING pid 456\n";
        Process::fake(fn ($process) => match ($process->command) {
            ['bash', $this->directory.'/install/install_php.sh', '--check-version'] => Process::result(exitCode: 1),
            ['supervisorctl', 'status'] => Process::result(output: $status, exitCode: 3),
            default => Process::result(),
        });

        $this->command()->handle();
        $this->assertSame('2.3.8', config('app.version'));
        Process::assertRanTimes(fn ($process) => $process->command === ['supervisorctl', 'restart', $listener.':worker_00'], 1);
        Process::assertRanTimes(fn ($process) => is_array($process->command) && array_slice($process->command, 0, 2) === ['supervisorctl', 'restart'], 1);
    }

    public function test_enabled_module_restart_failure_does_not_abort_handle(): void
    {
        $modules = $this->createMock(ProFeaturesService::class);
        $modules->method('getSupervisorProgramsToRestart')->willReturn(['fspbx-contact-center-events']);
        $this->app->instance(ProFeaturesService::class, $modules);
        Process::fake(fn ($process) => match ($process->command) {
            'composer check-platform-reqs --lock --no-interaction --format=json' => Process::result(),
            ['supervisorctl', 'status'] => Process::result(output: "reverb RUNNING pid 122\nfspbx-contact-center-events RUNNING pid 123\n"),
            default => Process::result(exitCode: 7, output: 'ERROR (spawn error)'),
        });

        $this->command()->handle();

        $output = $this->output->fetch();
        $this->assertStringContainsString('fspbx-contact-center-events; continuing the update', $output);
        $this->assertStringContainsString('Update completed successfully!', $output);
        Process::assertNotRan(fn ($process) => $process->command === ['supervisorctl', 'restart', 'reverb']);
        Process::assertRan(fn ($process) => $process->command === ['supervisorctl', 'restart', 'fspbx-contact-center-events']);
    }
}
