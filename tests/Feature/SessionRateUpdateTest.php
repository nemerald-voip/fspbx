<?php

namespace Tests\Feature;

use App\Console\Commands\Updates\Update240;
use App\Services\FreeswitchEslService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class SessionRateUpdateTest extends TestCase
{
    public function test_old_default_is_raised_on_disk_and_in_the_running_switch(): void
    {
        $path = $this->switchConfig(30);
        $freeswitch = $this->mock(FreeswitchEslService::class);
        $freeswitch->expects('executeCommand')->with('fsctl sps', false)->andReturn('+OK sessions per second: 30');
        $freeswitch->expects('executeCommand')->with('fsctl sps 40')->andReturn('+OK sessions per second: 40');

        $this->assertTrue((new Update240())->apply());
        $this->assertStringContainsString('<param name="sessions-per-second" value="40"/>', File::get($path));
        $this->assertStringContainsString('<param name="max-sessions" value="30"/>', File::get($path));
    }

    public function test_other_values_are_left_alone(): void
    {
        $path = $this->switchConfig(500);
        $before = File::get($path);
        $freeswitch = $this->mock(FreeswitchEslService::class);
        $freeswitch->expects('executeCommand')->once()->with('fsctl sps', false)->andReturn('+OK sessions per second: 500');
        $freeswitch->expects('disconnect');

        $this->assertTrue((new Update240())->apply());
        $this->assertSame($before, File::get($path));
    }

    private function switchConfig(int $rate): string
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        $directory = sys_get_temp_dir().'/session-rate-'.Str::uuid();
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($directory));
        File::ensureDirectoryExists($directory.'/autoload_configs');
        $path = $directory.'/autoload_configs/switch.conf.xml';
        File::put($path, '<configuration name="switch.conf"><settings><param name="max-sessions" value="30"/>'
            .'<param name="sessions-per-second" value="'.$rate.'"/></settings></configuration>');
        DB::statement('CREATE TABLE v_default_settings (default_setting_category, default_setting_subcategory, default_setting_name, default_setting_enabled, default_setting_value)');
        DB::table('v_default_settings')->insert([
            'default_setting_category' => 'switch', 'default_setting_subcategory' => 'conf',
            'default_setting_name' => 'dir', 'default_setting_enabled' => 'true', 'default_setting_value' => $directory,
        ]);

        return $path;
    }
}
