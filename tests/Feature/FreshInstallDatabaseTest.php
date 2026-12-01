<?php

namespace Tests\Feature;

use App\Console\Commands\Updates\Update0942;
use App\Models\Domain;
use App\Services\DialplanProvisioningService;
use App\Services\Install\BundledAppCatalog;
use App\Services\Install\InstallSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class FreshInstallDatabaseTest extends TestCase
{
    public function test_fresh_install_and_retry_preserve_accounts_settings_and_dialplans(): void
    {
        $lab = getenv('FSPBX_INSTALL_LAB');
        if (!$lab) {
            $this->markTestSkipped('Run bash tests/Feature/run-fresh-install-lab.sh.');
        }
        $this->assertSame($lab.'/data', DB::selectOne("select current_setting('data_directory') as path")->path);
        DB::statement('CREATE EXTENSION "uuid-ossp"');

        $schema = app(InstallSchema::class);
        $catalog = new BundledAppCatalog();
        $catalog->createTables();
        $schema->ensureSchemas();
        $catalog->seedDefaults($schema);
        $schema->ensureMetadata();

        $this->assertFalse(Schema::hasTable('v_software'));
        $this->assertFalse(Schema::hasTable('v_notifications'));
        $this->assertDatabaseCount('v_groups', 6);
        $this->assertGreaterThan(150, DB::table('v_languages')->count());
        $this->assertGreaterThan(240, DB::table('v_countries')->count());
        $this->assertDatabaseHas('v_default_settings', ['default_setting_category' => 'theme']);
        $admin = DB::table('v_groups')->where('group_name', 'superadmin')->sole();
        $grant = ['group_uuid' => $admin->group_uuid, 'permission_name' => 'default_setting_edit'];
        $this->assertDatabaseHas('v_group_permissions', $grant);

        $setting = DB::table('v_default_settings')->where('default_setting_uuid', 'ed380d7d-b3b8-40b4-8528-f10d521ddef0');
        $this->assertSame(30, strlen((clone $setting)->value('default_setting_value')));
        $setting->update(['default_setting_value' => 'custom']);
        DB::table('v_group_permissions')->where($grant)->delete();
        $groupCount = DB::table('v_group_permissions')->count();
        $settingsCount = DB::table('v_default_settings')->count();

        $domainId = (string) Str::uuid();
        DB::table('v_domains')->insert(['domain_uuid' => $domainId, 'domain_name' => 'install.invalid']);
        $userId = (string) Str::uuid();
        DB::table('v_users')->insert(['user_uuid' => $userId, 'domain_uuid' => $domainId, 'username' => 'admin']);
        DB::table('v_user_groups')->insert(['user_group_uuid' => (string) Str::uuid(), 'domain_uuid' => $domainId,
            'group_uuid' => $admin->group_uuid, 'group_name' => 'superadmin', 'user_uuid' => $userId]);
        $this->assertDatabaseHas('view_users', ['user_uuid' => $userId, 'group_names' => 'superadmin']);
        $this->assertDatabaseHas('view_groups', ['group_uuid' => $admin->group_uuid, 'group_members' => 1]);

        $domain = Domain::findOrFail($domainId);
        $dialplans = app(DialplanProvisioningService::class);
        $dialplans->bootstrapForDomain($domain);
        $routes = DB::table('v_dialplans')->count();
        $this->assertGreaterThan(2, $routes);

        $catalog = new BundledAppCatalog();
        $catalog->createTables();
        $schema->ensureSchemas();
        $catalog->seedDefaults($schema);
        $dialplans->bootstrapForDomain($domain);
        $this->assertSame('custom', $setting->value('default_setting_value'));
        $this->assertDatabaseMissing('v_group_permissions', $grant);
        $this->assertDatabaseCount('v_group_permissions', $groupCount);
        $this->assertDatabaseCount('v_default_settings', $settingsCount);
        $this->assertDatabaseCount('v_dialplans', $routes);

        // Exercise the historical FS PBX wake-up update with local template copies.
        DB::table('v_default_settings')->where('default_setting_category', 'cache')
            ->where('default_setting_subcategory', 'location')->update(['default_setting_value' => $lab]);
        DB::table('v_default_settings')->where('default_setting_category', 'cache')
            ->where('default_setting_subcategory', 'method')->update(['default_setting_value' => 'file']);
        $update = new class($lab) extends Update0942 {
            public function __construct(string $lab)
            {
                parent::__construct();
                $this->filePath = $lab.'/440_wake-up.xml';
                $this->filePath2 = $lab.'/441_remote-wake-up.xml';
            }
        };
        $dir = public_path('app/dialplans/resources/switch/conf/dialplan/');
        Http::preventStrayRequests();
        Http::fake([
            '*/440_wake-up.xml' => Http::response(file_get_contents($dir.'440_wake-up.xml')),
            '*/441_remote-wake-up.xml' => Http::response(file_get_contents($dir.'441_remote-wake-up.xml')),
        ]);
        $this->assertTrue($update->apply());
        $this->assertDatabaseCount('v_dialplans', $routes);
        foreach (['*925', '*926'] as $number) {
            $route = DB::table('v_dialplans')->where('domain_uuid', $domainId)->where('dialplan_number', $number)->sole();
            $this->assertDatabaseHas('v_dialplan_details', ['dialplan_uuid' => $route->dialplan_uuid, 'dialplan_detail_type' => 'lua']);
        }
    }
}
