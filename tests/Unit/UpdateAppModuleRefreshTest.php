<?php

namespace Tests\Unit;

use App\Console\Commands\RefreshModules;
use App\Console\Commands\UpdateApp;
use App\Console\Commands\Updates\Update233;
use App\Console\Commands\Updates\Update234;
use App\Console\Commands\Updates\Update235;
use App\Console\Commands\Updates\Update236;
use App\Console\Commands\Updates\Update238;
use App\Console\Commands\Updates\Update239;
use App\Models\ProFeatures;
use App\Services\GitHubApiService;
use App\Services\Install\InstallSchema;
use App\Services\KeygenAPIService;
use App\Services\ProFeaturesService;
use Illuminate\Config\Repository;
use Illuminate\Console\OutputStyle;
use Illuminate\Container\Container;
use Illuminate\Database\DatabaseServiceProvider;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Nwidart\Modules\Facades\Module;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

class UpdateAppModuleRefreshTest extends TestCase
{
    private const PLATFORM_CHECK = 'composer check-platform-reqs --lock --no-interaction --format=json';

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
        $this->directory = sys_get_temp_dir().'/fspbx-module-update-'.bin2hex(random_bytes(8));
        mkdir($this->directory.'/config', 0777, true);
        file_put_contents($this->directory.'/config/version.php', '<?php return ["release" => "99.0.0"];');
        $this->app = new Application($this->directory);
        $this->app->instance('files', new Filesystem());
        $this->app->instance('config', new Repository(['app' => ['version' => '99.0.0']]));
        $this->app->instance('translator', new Translator(new ArrayLoader(), 'en-us'));
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($this->app);
        Module::swap(\Mockery::mock());
        Process::fake([self::PLATFORM_CHECK => Process::result()]);
        Process::preventStrayProcesses();
        $this->output = new BufferedOutput();
    }

    protected function tearDown(): void
    {
        (new Filesystem())->deleteDirectory($this->directory);
        \Mockery::close();
        Container::setInstance($this->previousContainer);
        Facade::setFacadeApplication($this->previousFacadeApplication);
        Facade::clearResolvedInstances();
        parent::tearDown();
    }

    private function command(): UpdateApp
    {
        $command = new class($this->createMock(GitHubApiService::class)) extends UpdateApp {
            public array $shellCommands = [];
            public array $artisanCommands = [];
            public ?\Throwable $refreshException = null;

            protected function executeCommand($command, $timeout = 60, $failOnError = true)
            {
                // Record deployment work without running it on the host.
                $this->shellCommands[] = $command;
            }

            public function call($command, array $arguments = [])
            {
                $this->artisanCommands[] = $command;
                if ($command === 'modules:refresh') {
                    if ($this->refreshException) {
                        throw $this->refreshException;
                    }
                    $refresh = new RefreshModules();
                    $refresh->setLaravel($this->laravel);

                    return $refresh->run(new ArrayInput($arguments), $this->output);
                }

                return 0;
            }
        };
        $command->setLaravel($this->app);
        $command->setOutput(new OutputStyle(new ArrayInput([]), $this->output));

        return $command;
    }

    public function test_timeout_setup_failure_allows_version_and_remaining_update_steps_to_finish(): void
    {
        config(['app.version' => '2.3.2']);
        file_put_contents($this->directory.'/config/version.php', "<?php return ['release' => '2.3.3'];");
        $this->app->bind(\App\Services\SwitchVariableService::class, function () {
            throw new \RuntimeException('simulated timeout setup failure');
        });
        $service = $this->createMock(ProFeaturesService::class);
        $service->method('refreshModules')->willReturn(['updated' => [], 'skipped' => [], 'errors' => []]);
        $this->app->instance(ProFeaturesService::class, $service);

        $this->expectOutputRegex('/FreeSWITCH media timeout setup failed.*simulated timeout setup failure/');
        $command = $this->command();
        $command->handle();
        $this->assertContains('version:set', $command->artisanCommands);
        $this->assertContains('php artisan frontend:install --activate', $command->shellCommands);
        $this->assertStringContainsString('Update completed successfully!', $this->output->fetch());
    }

    public function test_update_233_runs_only_when_crossing_the_release(): void
    {
        $step = $this->createMock(Update233::class);
        $step->expects($this->once())->method('apply')->willReturn(true);
        $this->app->instance(Update233::class, $step);
        $nextStep = $this->createStub(Update234::class);
        $nextStep->method('apply')->willReturn(true);
        $this->app->instance(Update234::class, $nextStep);
        $service = $this->createMock(ProFeaturesService::class);
        $service->method('refreshModules')->willReturn(['updated' => [], 'skipped' => [], 'errors' => []]);
        $this->app->instance(ProFeaturesService::class, $service);

        foreach ([['2.3.2', '2.3.2'], ['2.3.2', '2.3.3'], ['2.3.3', '2.3.3'], ['2.3.3', '2.3.4']] as [$installed, $release]) {
            config(['app.version' => $installed]);
            file_put_contents($this->directory.'/config/version.php', "<?php return ['release' => '$release'];");
            $this->command()->handle();
            $this->assertSame($installed === '2.3.2' && $release === '2.3.3',
                str_contains($this->output->fetch(), 'Applying update steps for version 2.3.3'));
        }
    }

    public function test_ringotel_setting_rename_runs_only_when_crossing_239(): void
    {
        $step = $this->createMock(Update239::class);
        $step->expects($this->once())->method('apply')->willReturn(true);
        $this->app->instance(Update239::class, $step);
        $service = $this->createStub(ProFeaturesService::class);
        $service->method('refreshModules')->willReturn(['updated' => [], 'skipped' => [], 'errors' => []]);
        $this->app->instance(ProFeaturesService::class, $service);

        foreach ([['2.3.8', '2.3.8'], ['2.3.8', '2.3.9'], ['2.3.9', '2.3.9']] as [$installed, $release]) {
            config(['app.version' => $installed]);
            file_put_contents($this->directory.'/config/version.php', "<?php return ['release' => '$release'];");
            $this->command()->handle();
            $this->assertSame($installed !== $release,
                str_contains($this->output->fetch(), 'Applying update steps for version 2.3.9'));
        }
    }

    public function test_http_jail_migration_runs_once_when_crossing_238_on_a_fail2ban_host(): void
    {
        File::shouldReceive('isDirectory')->twice()->with('/etc/fail2ban')->andReturn(false, true);
        Process::fake();
        $service = $this->createStub(ProFeaturesService::class);
        $service->method('refreshModules')->willReturn(['updated' => [], 'skipped' => [], 'errors' => []]);
        $this->app->instance(ProFeaturesService::class, $service);
        $migration = ['python3', $this->directory.'/install/fail2ban/configure.py', '--upgrade'];

        $upgrades = [
            ['2.3.7', '2.3.7', 0, 0],
            ['2.3.7', '2.3.8', 0, 1], // First host has no Fail2Ban configuration.
            ['2.3.7', '2.3.8', 1, 2],
            ['2.3.8', '2.3.8', 1, 2],
        ];
        $probe = ['bash', $this->directory.'/install/install_php.sh', '--check-version'];
        foreach ($upgrades as [$installed, $release, $runs, $phpChecks]) {
            config(['app.version' => $installed]);
            file_put_contents($this->directory.'/config/version.php', "<?php return ['release' => '$release'];");
            $this->command()->handle();
            Process::assertRanTimes(fn ($process) => $process->command === $migration, $runs);
            Process::assertRanTimes(fn ($process) => $process->command === $probe, $phpChecks);
        }
    }

    public static function phpPatchResults(): array
    {
        return [
            'already patched' => [0, 0, 0, []],
            'upgraded' => [1, 0, 1, ['reverb', 'fs-cdr-service', 'fs-esl-listener-emergency', 'fs-esl-listener-call-webhooks']],
            'packages unavailable' => [1, 100, 1, []],
        ];
    }

    #[DataProvider('phpPatchResults')]
    public function test_238_php_patch_is_conditional_and_best_effort(int $probeStatus, int $aptStatus, int $patches, array $workers): void
    {
        File::shouldReceive('isDirectory')->once()->with('/etc/fail2ban')->andReturn(false);
        $this->assertPhpPatch(new Update238(), $probeStatus, $aptStatus, $patches, $workers);
    }

    #[DataProvider('phpPatchResults')]
    public function test_239_php_patch_is_conditional_and_preserves_cdr_installation(int $probeStatus, int $aptStatus, int $patches, array $workers): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);
        $this->app->register(DatabaseServiceProvider::class);
        app(InstallSchema::class)->ensureSettingsSchema();

        $update = new Update239();
        $this->assertPhpPatch($update, $probeStatus, $aptStatus, $patches, $workers);
        $this->assertSame(['fs-cdr-service'], $update->getSupervisorProgramsToInstall());
    }

    private function assertPhpPatch(Update238|Update239 $update, int $probeStatus, int $aptStatus, int $patches, array $workers): void
    {
        $script = $this->directory.'/install/install_php.sh';
        $probe = ['bash', $script, '--check-version'];
        $patch = ['bash', $script, '--upgrade-only'];
        Process::fake(fn ($process) => match ($process->command) {
            $probe => Process::result(exitCode: $probeStatus),
            $patch => Process::result(exitCode: $aptStatus),
        });

        $this->assertTrue($update->apply());
        $output = $this->getActualOutputForAssertion();
        if ($aptStatus !== 0) {
            $this->assertStringContainsString("retry: sudo bash {$script} --upgrade-only", $output);
        } else {
            $this->assertStringNotContainsString('PHP may still be vulnerable', $output);
        }
        Process::assertRanTimes(fn ($process) => $process->command === $probe, 1);
        Process::assertRanTimes(fn ($process) => $process->command === $patch, $patches);
        $this->assertSame($workers, $update->getSupervisorProgramsToRestart());
    }

    public function test_only_crossing_235_checks_the_legacy_unit_and_runs_the_handoff(): void
    {
        File::shouldReceive('exists')->once()->with('/etc/systemd/system/event_guard.service')->andReturn(true);
        File::shouldReceive('exists')->once()->with('/etc/systemd/system/fspbx-sip-firewall.service')->andReturn(true);
        Process::fake();
        $service = $this->createMock(ProFeaturesService::class);
        $service->method('refreshModules')->willReturn(['updated' => [], 'skipped' => [], 'errors' => []]);
        $this->app->instance(ProFeaturesService::class, $service);
        $handoff = ['bash', base_path('install/upgrade-sip-firewall.sh')];

        foreach ([['2.3.4', '2.3.4', 0], ['2.3.4', '2.3.5', 1], ['2.3.5', '2.3.5', 1], ['2.3.5', '2.3.6', 1]] as [$installed, $release, $runs]) {
            config(['app.version' => $installed]);
            file_put_contents($this->directory.'/config/version.php', "<?php return ['release' => '$release'];");
            $this->command()->handle();
            Process::assertRanTimes(fn ($process) => $process->command === $handoff, $runs);
            Process::assertRanTimes(fn ($process) => $process->command === ['systemctl', 'try-restart', 'fspbx-sip-firewall.service'],
                $release === '2.3.6' ? 1 : 0);
        }
    }

    public function test_235_skips_a_server_without_the_legacy_unit(): void
    {
        File::shouldReceive('exists')->once()->with('/etc/systemd/system/event_guard.service')->andReturn(false);
        $this->assertTrue((new Update235())->apply());
        Process::assertNothingRan();
    }

    public function test_236_skips_a_server_without_the_native_firewall(): void
    {
        File::shouldReceive('exists')->once()->with('/etc/systemd/system/fspbx-sip-firewall.service')->andReturn(false);
        $this->assertTrue((new Update236())->apply());
        Process::assertNothingRan();
    }

    public function test_laravel_10_hands_the_update_to_a_fresh_process_before_running_hooks(): void
    {
        Process::fake([self::PLATFORM_CHECK => Process::result(
            output: '[{"name":"ext-curl","status":"success"}]',
            errorOutput: 'Checking platform requirements using the lock file',
        )]);
        $framework = $this->createMock(Application::class);
        $framework->method('version')->willReturn('10.50.0');
        $command = $this->command();
        $command->setLaravel($framework);

        $this->assertSame(0, $command->handle());
        $this->assertSame([
            'php artisan frontend:install --prepare',
            'composer install --no-interaction',
            'FSPBX_LARAVEL_11_UPGRADE=1 php artisan app:update',
        ], $command->shellCommands);
        $this->assertSame([], $command->artisanCommands);
        Process::assertRan(self::PLATFORM_CHECK);
        $output = $this->output->fetch();
        $this->assertStringNotContainsString('ext-curl', $output);
        $this->assertStringNotContainsString('Checking platform requirements', $output);
    }

    public function test_only_failed_and_missing_platform_requirements_are_reported_before_the_update(): void
    {
        $checks = [
            ['name' => 'ext-curl', 'version' => '8.4.26', 'status' => 'success', 'failed_requirement' => null],
            ['name' => 'php', 'version' => '8.4.26', 'status' => 'failed', 'failed_requirement' => ['source' => 'laravel/laravel', 'constraint' => '^8.4.27']],
            ['name' => 'ext-ldap', 'version' => 'n/a', 'status' => 'missing', 'failed_requirement' => ['source' => 'laravel/laravel', 'constraint' => '*']],
        ];
        Process::fake([self::PLATFORM_CHECK => Process::result(output: json_encode($checks), exitCode: 2)]);
        $command = $this->command();

        $this->assertSame(1, $command->handle());
        $output = $this->output->fetch();
        $this->assertStringContainsString('laravel/laravel requires php ^8.4.27 (installed 8.4.26)', $output);
        $this->assertStringContainsString('laravel/laravel requires ext-ldap * (missing)', $output);
        $this->assertStringNotContainsString('ext-curl', $output);
        $this->assertSame([], $command->shellCommands);
        $this->assertSame([], $command->artisanCommands);
    }

    public function test_composer_errors_are_reported_when_the_platform_check_cannot_run(): void
    {
        Process::fake([self::PLATFORM_CHECK => Process::result(errorOutput: 'Invalid lock file', exitCode: 1)]);
        $command = $this->command();

        $this->assertSame(1, $command->handle());
        $this->assertStringContainsString('Invalid lock file', $this->output->fetch());
        $this->assertSame([], $command->shellCommands);
    }

    /**
     * @dataProvider unusableLicenses
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_unusable_license_skips_module_work_and_allows_update_to_finish(?string $license, $response, string $expectedWarning): void
    {
        mkdir($this->directory.'/Modules/ContactCenter', 0777, true);
        file_put_contents($this->directory.'/Modules/ContactCenter/module.json', '{"name":"ContactCenter","version":"1.0.0"}');
        $keygen = $this->createMock(KeygenAPIService::class);
        if ($license) {
            $validation = $keygen->expects($this->once())->method('validateLicenseKey')->with($license);
            if ($response instanceof \Throwable) {
                $validation->willThrowException($response);
            } else {
                $validation->willReturn($response);
            }
        } else {
            $keygen->expects($this->never())->method('validateLicenseKey');
        }
        $keygen->expects($this->never())->method('getEntitlementsByLicense');
        $keygen->expects($this->never())->method('getReleases');
        $keygen->expects($this->never())->method('downloadArtifact');

        $service = new class($keygen) extends ProFeaturesService {
            public ?ProFeatures $pro = null;
            protected function getProRow(): ?ProFeatures { return $this->pro; }
        };
        $service->pro = $license === null ? null : new ProFeatures(['license' => $license]);
        $this->app->instance(ProFeaturesService::class, $service);
        $module = \Mockery::mock();
        $module->shouldReceive('getName')->andReturn('ContactCenter');
        $module->shouldReceive('getPath')->andReturn($this->directory.'/Modules/ContactCenter');
        Module::shouldReceive('allEnabled')->andReturn([$module]);

        $command = $this->command();
        $command->handle();

        $output = $this->output->fetch();
        $this->assertStringContainsString($expectedWarning, $output);
        $this->assertStringContainsString('Continuing the application update', $output);
        $this->assertStringContainsString('Update completed successfully!', $output);
        $this->assertContains('php artisan route:cache', $command->shellCommands);
        $this->assertContains('php artisan db:seed --force', $command->shellCommands);
        $this->assertSame('php artisan frontend:install --prepare', $command->shellCommands[0]);
        $this->assertContains('composer install --no-interaction', $command->shellCommands);
        $this->assertContains('env -u VERSION php artisan config:cache', $command->shellCommands);
        $this->assertContains('php artisan frontend:install --activate', $command->shellCommands);
        $this->assertNotContains('npm run build', $command->shellCommands);
        $this->assertNotContains('npm install', $command->shellCommands);
        $this->assertContains('horizon:terminate', $command->artisanCommands);
        Process::assertRan(self::PLATFORM_CHECK);
    }

    public static function unusableLicenses(): array
    {
        return [
            'no Pro Features row' => [null, null, 'ProFeatures row not found'],
            'missing key' => ['', null, 'No Pro Features license key found'],
            'invalid' => ['test-license', false, 'Pro Features License invalid or expired'],
            'expired' => ['test-license', ['meta' => ['valid' => false, 'code' => 'EXPIRED']], 'Pro Features License invalid or expired'],
            'revoked' => ['test-license', ['meta' => ['valid' => false, 'code' => 'REVOKED']], 'Pro Features License invalid or expired'],
            'malformed response' => ['test-license', ['meta' => []], 'Pro Features License invalid or expired'],
            'validation unavailable' => ['test-license', new \RuntimeException('License API unavailable'), 'License API unavailable'],
        ];
    }

    /**
     * @dataProvider refreshOutcomes
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_module_command_outcome_does_not_abort_application_update(array $errors, ?\Throwable $exception): void
    {
        $service = $this->createMock(ProFeaturesService::class);
        $service->method('refreshModules')->willReturn(['updated' => [], 'skipped' => [], 'errors' => $errors]);
        $service->method('getSupervisorProgramsToRestart')->willReturn([]);
        $this->app->instance(ProFeaturesService::class, $service);
        $command = $this->command();
        $command->refreshException = $exception;

        $command->handle();

        $output = $this->output->fetch();
        $this->assertStringContainsString('Update completed successfully!', $output);
        $this->assertContains('php artisan frontend:install --activate', $command->shellCommands);
        $this->assertNotContains('npm run build', $command->shellCommands);
        if ($errors || $exception) {
            $this->assertStringContainsString('Continuing the application update', $output);
            $this->assertStringContainsString($exception ? $exception->getMessage() : $errors[0], $output);
        } else {
            $this->assertStringNotContainsString('Continuing the application update', $output);
        }
        Process::assertRan(self::PLATFORM_CHECK);
    }

    public static function refreshOutcomes(): array
    {
        return [
            'success' => [[], null],
            'deployment failure' => [['Module deployment failed'], null],
            'command exception' => [[], new \RuntimeException('Module command unavailable')],
            'command error' => [[], new \Error('Module command could not boot')],
        ];
    }
}
