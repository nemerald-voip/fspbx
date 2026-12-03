<?php

namespace Tests\Feature;

use App\Console\Commands\Updates\Update233;
use App\Services\DialplanService;
use App\Services\SofiaProfileRuntimeService;
use App\Services\SwitchVariableService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class InboundFaxCleanupUpdateTest extends TestCase
{
    public function test_upgrade_preserves_custom_actions_and_only_patches_fax_owned_receive_branches(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        $directory = sys_get_temp_dir().'/fax-update-'.Str::uuid();
        $this->app->usePublicPath($directory);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($directory));
        File::ensureDirectoryExists(public_path('autoload_configs'));
        $switchConfig = public_path('autoload_configs/switch.conf.xml');
        File::put($switchConfig, <<<'XML'
        <configuration><settings>
            <param name="mailer-app" value="/usr/bin/php /var/www/fusionpbx/secure/v_mailto.php"/>
            <param name="mailer-app-args" value="-t"/>
            <param name="other" value="keep"/>
        </settings></configuration>
        XML);
        DB::statement('CREATE TABLE v_default_settings (default_setting_category, default_setting_subcategory, default_setting_name, default_setting_enabled, default_setting_value)');
        DB::table('v_default_settings')->insert([
            'default_setting_category' => 'switch', 'default_setting_subcategory' => 'conf',
            'default_setting_name' => 'dir', 'default_setting_enabled' => 'true', 'default_setting_value' => public_path(),
        ]);
        DB::statement('CREATE TABLE v_vars (var_uuid TEXT PRIMARY KEY, var_name TEXT, var_hostname TEXT, var_category TEXT, var_value TEXT, var_enabled TEXT, var_command TEXT)');
        DB::statement('CREATE TABLE v_sip_profile_settings (sip_profile_setting_name TEXT)');
        $this->mock(SwitchVariableService::class)->expects('syncAndReloadXml')->twice();
        $this->mock(SofiaProfileRuntimeService::class)->expects('synchronize')->twice()->andReturn(true);
        DB::statement('CREATE TABLE v_dialplans (dialplan_uuid TEXT PRIMARY KEY, domain_uuid TEXT, dialplan_context TEXT, dialplan_xml TEXT, update_date TEXT)');
        DB::statement('CREATE TABLE v_fax (dialplan_uuid TEXT, domain_uuid TEXT)');
        $before = <<<'XML'
        <!-- custom routing -->
        <extension name="desk">
          <condition field="destination_number" expression="^3001$">
            <action application="set" data="api_on_fax_failure_custom=log WARNING fax"/>
            <action application="rxfax" data="/custom/inbox.tif"/>
            <action application="hangup" data=""/>
            <anti-action application="rxfax" data="/custom/alternate.tif"/>
          </condition>
        </extension>
        XML;
        foreach (['fax', 'another-account', 'unassigned', 'send'] as $id) {
            DB::table('v_dialplans')->insert([
                'dialplan_uuid' => $id, 'domain_uuid' => 'owner', 'dialplan_context' => $id.'.test',
                'dialplan_xml' => $id === 'send' ? str_replace('rxfax', 'txfax', $before) : $before,
            ]);
        }
        DB::table('v_fax')->insert([
            ['dialplan_uuid' => 'fax', 'domain_uuid' => 'owner'],
            ['dialplan_uuid' => 'another-account', 'domain_uuid' => 'other'],
            ['dialplan_uuid' => 'send', 'domain_uuid' => 'owner'],
        ]);
        $cache = $this->mock(DialplanService::class);
        $cache->expects('clearDialplanCache')->with('fax.test')->twice();
        $upgrade = new Update233();
        $this->assertTrue($upgrade->apply());
        $this->assertStringNotContainsString('mailer-app', File::get($switchConfig));
        $this->assertStringContainsString('<param name="other" value="keep"/>', File::get($switchConfig));
        $rows = DB::table('v_dialplans')->pluck('dialplan_xml', 'dialplan_uuid');
        foreach (['another-account', 'unassigned'] as $id) {
            $this->assertSame($before, $rows[$id]);
        }
        $this->assertSame(str_replace('rxfax', 'txfax', $before), $rows['send']);
        $hook = 'application="set" data="api_on_fax_failure_fspbx=lua fax_failure.lua ${uuid}"';
        $this->assertSame(str_replace(
            ['<action application="rxfax"', '<anti-action application="rxfax"'],
            ["<action $hook/>\n    <action application=\"rxfax\"", "<anti-action $hook/>\n    <anti-action application=\"rxfax\""],
            $before
        ), rtrim($rows['fax']));
        $fax = DB::table('v_dialplans')->where('dialplan_uuid', 'fax');
        $fax->update(['update_date' => 'original timestamp']);
        $customMailer = '<configuration><settings><param name="mailer-app" value="/usr/local/bin/custom-mailer"/><param name="mailer-app-args" value="-t"/></settings></configuration>';
        File::put($switchConfig, $customMailer);
        $this->assertTrue($upgrade->apply());
        $this->assertSame($customMailer, File::get($switchConfig));
        $this->assertSame($rows['fax'], $fax->value('dialplan_xml'));
        $this->assertSame('original timestamp', $fax->value('update_date'));
    }
}
