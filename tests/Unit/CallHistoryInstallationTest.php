<?php

namespace Tests\Unit;

use App\Console\Commands\Updates\Update233;
use App\Services\FreeswitchEslService;
use App\Services\Install\InstallSchema;
use App\Services\SofiaProfileRuntimeService;
use Database\Seeders\SipProfileDefaultsSeeder;
use Database\Seeders\SwitchVariablesSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class CallHistoryInstallationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'installation',
            'database.connections.installation' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);
    }

    public function test_fresh_switch_variables_use_xml_defaults_without_default_settings(): void
    {
        app(InstallSchema::class)->ensureSwitchVariablesSchema();
        $this->seed(SwitchVariablesSeeder::class);

        foreach ([
            'default_country' => 'US',
            'default_countrycode' => '1',
            'default_exitcode' => '011',
            'media_timeout' => '1800000',
            'media_hold_timeout' => '3600000',
        ] as $name => $value) {
            $this->assertDatabaseHas('v_vars', [
                'var_category' => 'Defaults', 'var_name' => $name, 'var_value' => $value, 'var_enabled' => 'true',
            ]);
        }
    }

    public function test_switch_defaults_preserve_custom_values_and_leave_removed_variables_absent_on_retry(): void
    {
        $schema = app(InstallSchema::class);
        $schema->ensureSwitchVariablesSchema();
        $customUuid = (string) Str::uuid();
        DB::table('v_vars')->insert([
            'var_uuid' => $customUuid, 'var_category' => 'Defaults',
            'var_name' => 'default_country', 'var_value' => 'GB', 'var_enabled' => 'false',
        ]);
        $this->seed(SwitchVariablesSeeder::class);
        $this->assertSame(1, DB::table('v_vars')->where('var_name', 'default_country')->count());
        $this->assertSame(1, DB::table('v_vars')->where('var_name', 'default_exitcode')->delete());
        $count = DB::table('v_vars')->count();

        $schema->ensureSwitchVariablesSchema();
        $this->seed(SwitchVariablesSeeder::class);

        $this->assertDatabaseCount('v_vars', $count);
        $this->assertDatabaseHas('v_vars', ['var_uuid' => $customUuid, 'var_value' => 'GB', 'var_enabled' => 'false']);
        $this->assertDatabaseMissing('v_vars', ['var_name' => 'default_exitcode']);
    }

    public function test_update_233_rolls_back_both_defaults_and_continues_if_one_cannot_be_saved(): void
    {
        app(InstallSchema::class)->ensureSwitchVariablesSchema();
        $this->app->usePublicPath(sys_get_temp_dir().'/fspbx-public-'.Str::uuid());
        DB::statement("CREATE TRIGGER fail_hold_insert BEFORE INSERT ON v_vars WHEN NEW.var_name = 'media_hold_timeout'
            BEGIN SELECT RAISE(ABORT, 'simulated write failure'); END");
        $this->mock(FreeswitchEslService::class)->shouldNotReceive('executeCommand');
        $this->expectOutputRegex('/WARNING: FreeSWITCH media timeout setup failed\..*simulated write failure/s');
        $this->assertTrue((new Update233())->apply());
        $this->assertDatabaseCount('v_vars', 0);
    }

    public function test_fresh_sip_profiles_do_not_seed_media_timeouts(): void
    {
        app(InstallSchema::class)->ensureSipProfilesSchema();
        $this->seed(SipProfileDefaultsSeeder::class);

        $this->assertEqualsCanonicalizing(['internal', 'external', 'internal-ipv6', 'external-ipv6'],
            DB::table('v_sip_profiles')->pluck('sip_profile_name')->all());
        $settings = DB::table('v_sip_profile_settings');
        $this->assertGreaterThan(0, $settings->count());
        $this->assertFalse($settings->whereIn('sip_profile_setting_name', [
            'rtp-timeout-sec', 'rtp-hold-timeout-sec', 'media_timeout', 'media_hold_timeout',
        ])->exists());
    }

    public function test_update_233_syncs_media_defaults_and_can_retry_a_failed_reload(): void
    {
        app(InstallSchema::class)->ensureSwitchVariablesSchema();
        app(InstallSchema::class)->ensureSipProfilesSchema();
        $profiles = [(string) Str::uuid(), (string) Str::uuid()];
        foreach ($profiles as $i => $profile) {
            foreach (['rtp-timeout-sec', 'rtp-hold-timeout-sec', 'media_timeout', 'media_hold_timeout', 'session-timeout'] as $name) {
                DB::table('v_sip_profile_settings')->insert([
                    'sip_profile_setting_uuid' => (string) Str::uuid(), 'sip_profile_uuid' => $profile,
                    'sip_profile_setting_name' => $name, 'sip_profile_setting_value' => '600',
                    'sip_profile_setting_enabled' => $i === 0 ? 'true' : 'false',
                ]);
            }
        }
        DB::statement('CREATE TABLE v_default_settings (default_setting_category, default_setting_subcategory, default_setting_name, default_setting_value, default_setting_enabled)');
        $directory = sys_get_temp_dir().'/fspbx-update233-'.Str::uuid();
        $this->app->usePublicPath($directory.'/public');
        DB::table('v_default_settings')->insert([
            'default_setting_category' => 'switch', 'default_setting_subcategory' => 'conf',
            'default_setting_name' => 'dir', 'default_setting_value' => $directory, 'default_setting_enabled' => 'true',
        ]);
        DB::table('v_vars')->insert([
            'var_uuid' => (string) Str::uuid(), 'var_name' => 'media_hold_timeout', 'var_category' => 'Defaults',
            'var_hostname' => 'other-pbx', 'var_value' => '45000', 'var_enabled' => 'true',
        ]);

        $esl = $this->mock(FreeswitchEslService::class);
        $esl->shouldReceive('isConnected')->andReturn(true);
        $esl->shouldReceive('executeCommand')->with('switchname')->andReturn('test-pbx');
        $esl->shouldReceive('executeCommand')->with('reloadxml')->twice()->andReturn('-ERR failed', '+OK');
        $this->mock(SofiaProfileRuntimeService::class)->shouldReceive('synchronize')
            ->withArgs(fn ($transitions, $hosts) => $transitions->isEmpty() && $hosts->isEmpty())
            ->once()->andReturnTrue();
        try {
            $this->expectOutputRegex('/WARNING: FreeSWITCH media timeout setup failed\..*?-ERR failed/');
            $this->assertTrue((new Update233())->apply());
            $xml = File::get($directory.'/vars.xml');
            $this->assertStringContainsString('media_timeout=1800000', $xml);
            $this->assertStringContainsString('media_hold_timeout=3600000', $xml);
            $this->assertStringNotContainsString('45000', $xml);
            $this->assertDatabaseCount('v_sip_profile_settings', 10);

            DB::table('v_vars')->where('var_name', 'media_timeout')->update(['var_value' => '0']);
            $this->assertTrue((new Update233())->apply());
            $this->assertStringContainsString('media_timeout=0', File::get($directory.'/vars.xml'));
            $this->assertDatabaseCount('v_vars', 3);
            $this->assertDatabaseHas('v_vars', ['var_hostname' => 'other-pbx', 'var_value' => '45000']);
            $this->assertDatabaseCount('v_sip_profile_settings', 2);
            foreach ($profiles as $profile) {
                $this->assertDatabaseHas('v_sip_profile_settings', [
                    'sip_profile_uuid' => $profile, 'sip_profile_setting_name' => 'session-timeout',
                    'sip_profile_setting_value' => '600',
                ]);
            }
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_repeated_setup_preserves_call_history_and_recording_metadata(): void
    {
        $schema = app(InstallSchema::class);
        $schema->ensureCallDetailRecordsSchema();
        $cdr = [
            'xml_cdr_uuid' => (string) Str::uuid(), 'domain_uuid' => (string) Str::uuid(),
            'start_epoch' => 1777629600, 'rtp_audio_in_mos' => 4.326, 'billsec' => 7,
            'record_path' => '/example/recordings', 'record_name' => 'test.wav',
            'call_flow' => '[]', 'json' => '{"variables":{}}',
        ];
        DB::table('v_xml_cdr')->insert($cdr);
        $schema->ensureCallDetailRecordsSchema();
        $this->assertDatabaseHas('v_xml_cdr', $cdr);
        $this->assertDatabaseCount('v_xml_cdr', 1);
    }
}
