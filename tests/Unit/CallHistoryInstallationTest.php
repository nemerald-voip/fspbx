<?php

namespace Tests\Unit;

use App\Services\Install\InstallSchema;
use Database\Seeders\SwitchVariablesSeeder;
use Illuminate\Support\Facades\DB;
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

    public function test_switch_defaults_preserve_existing_values_and_country_fallbacks(): void
    {
        $schema = app(InstallSchema::class);
        $schema->ensureSwitchVariablesSchema();
        DB::statement('CREATE TABLE v_default_settings (default_setting_category, default_setting_subcategory, default_setting_name, default_setting_value, default_setting_enabled)');
        DB::table('v_default_settings')->insert([
            'default_setting_category' => 'domain', 'default_setting_subcategory' => 'country',
            'default_setting_name' => 'iso_code', 'default_setting_value' => 'GB', 'default_setting_enabled' => 'true',
        ]);
        $customUuid = (string) Str::uuid();
        DB::table('v_vars')->insert([
            'var_uuid' => $customUuid, 'var_category' => 'Defaults',
            'var_name' => 'default_country', 'var_value' => 'GB', 'var_enabled' => 'false',
        ]);
        $seed = new SwitchVariablesSeeder();
        $seed->run();
        $count = DB::table('v_vars')->count();
        $this->assertGreaterThan(3, $count);
        DB::table('v_vars')->where('var_name', 'default_exitcode')->delete();
        $schema->ensureSwitchVariablesSchema();
        $seed->run();
        $this->assertSame($count, DB::table('v_vars')->count());
        $this->assertDatabaseHas('v_vars', ['var_uuid' => $customUuid, 'var_value' => 'GB', 'var_enabled' => 'false']);
        $this->assertDatabaseHas('v_vars', ['var_name' => 'default_exitcode', 'var_value' => '00']);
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
