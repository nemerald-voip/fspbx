<?php

namespace Tests\Feature;

use App\Console\Commands\Updates\Update0942;
use App\Models\DefaultSettings;
use App\Models\Domain;
use App\Models\User;
use App\Models\UserSetting;
use App\Services\DialplanProvisioningService;
use App\Services\DialplanService;
use App\Services\Install\BundledAppCatalog;
use App\Services\Install\InstallSchema;
use App\Services\MenuSelectionService;
use App\Services\Settings\SettingsManagementService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RecommendedSettingsSeeder;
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
        foreach ([
            'v_users', 'v_user_groups', 'v_user_logs', 'v_user_settings',
            'v_groups', 'v_group_permissions', 'v_permissions',
            'v_menus', 'v_menu_items', 'v_menu_item_groups', 'v_menu_languages',
            'v_dialplans', 'v_dialplan_details',
            'v_default_settings', 'v_domain_settings', 'v_languages', 'v_countries',
        ] as $table) {
            $this->assertFalse(Schema::hasTable($table), "$table should be owned by the native installer");
        }
        $schema->ensureSchemas();
        $catalog->seedDefaults($schema);
        $this->assertDatabaseMissing('v_default_settings', [
            'default_setting_category' => 'provision', 'default_setting_subcategory' => 'auto_insert_enabled',
        ]);
        $this->assertDatabaseMissing('v_default_settings', [
            'default_setting_category' => 'provision', 'default_setting_subcategory' => 'http_auth_enabled',
        ]);
        $fanvilSettings = DB::table('v_default_settings')->where('app_uuid', 'c4e85f9c-f7df-47b4-921e-de0ff356eee4');
        $this->assertFalse($fanvilSettings->exists());
        $polycomSettings = DB::table('v_default_settings')->where('app_uuid', 'd4ab90f0-eeeb-454a-af1e-a6e970f31147');
        $this->assertFalse($polycomSettings->exists());
        $grandstreamSettings = DB::table('v_default_settings')->where('app_uuid', '24ab69bf-c78b-4ab3-9911-cf30247e3e46');
        $this->assertFalse($grandstreamSettings->exists());
        $flyingvoiceSettings = DB::table('v_default_settings')->where('app_uuid', 'aca95e7b-c46a-4df6-b4f2-1481e876ea8c');
        $this->assertFalse($flyingvoiceSettings->exists());
        $htekSettings = DB::table('v_default_settings')->where('app_uuid', 'acf0be2e-36b7-489e-b327-761c3071d2df');
        $this->assertFalse($htekSettings->exists());
        $yealinkSettings = DB::table('v_default_settings')->where('app_uuid', '82626eb7-f2dd-4c25-bd0f-06235222ce76');
        $this->assertFalse($yealinkSettings->exists());
        $snomSettings = DB::table('v_default_settings')->where('app_uuid', '91d9c209-1eca-46ca-8441-2a6bba386f53');
        $this->assertFalse($snomSettings->exists());
        $swissvoiceCodecOrder = DB::table('v_default_settings')->where('default_setting_subcategory', 'swissvoice_codec_order');
        $this->assertFalse($swissvoiceCodecOrder->exists());
        $menuSetting = DB::table('v_default_settings')->where([
            'default_setting_category' => 'domain', 'default_setting_subcategory' => 'menu', 'default_setting_name' => 'uuid',
        ]);
        $this->assertFalse($menuSetting->exists());
        $this->seed(RecommendedSettingsSeeder::class);
        $this->assertSame(110, $fanvilSettings->count());
        $this->assertSame('Type 1', (clone $fanvilSettings)->where('default_setting_subcategory', 'fanvil_ringtone_line6')
            ->where('default_setting_enabled', false)->sole()->default_setting_value);
        $this->assertSame(2, (clone $fanvilSettings)->whereIn('default_setting_subcategory', [
            'fanvil_firmware_upgrade_server_1', 'fanvil_firmware_upgrade_server_2',
        ])->where('default_setting_value', '')->where('default_setting_enabled', false)->count());
        $fanvilI30Firmware = (clone $fanvilSettings)->where('default_setting_subcategory', 'fanvil_firmware_i30');
        $this->assertSame('i302.1.1.3664T20180809203614.z', (clone $fanvilI30Firmware)
            ->where('default_setting_enabled', false)->sole()->default_setting_value);
        $this->assertSame('2', (clone $fanvilSettings)->where('default_setting_subcategory', 'fanvil_hotel_lcd')
            ->where('default_setting_enabled', true)->sole()->default_setting_value);
        $this->assertSame('default', (clone $fanvilSettings)->where('default_setting_subcategory', 'fanvil_ringtone_line20')
            ->where('default_setting_enabled', false)->sole()->default_setting_value);
        $this->assertSame('', (clone $fanvilSettings)->where('default_setting_subcategory', 'fanvil_default_ringtone_ext2')
            ->where('default_setting_enabled', false)->sole()->default_setting_value);
        $this->assertDatabaseMissing('v_default_settings', ['default_setting_subcategory' => 'fanvil_firmware_i20s']);
        $fanvilI30Firmware->update(['default_setting_value' => 'custom-i30.z', 'default_setting_enabled' => true]);
        $fanvilGreeting = (clone $fanvilSettings)->where('default_setting_subcategory', 'fanvil_greeting');
        $this->assertSame('FS PBX', (clone $fanvilGreeting)->value('default_setting_value'));
        $fanvilGreeting->update(['default_setting_value' => 'Front desk']);
        $this->assertSame(51, $polycomSettings->count());
        $polycomProvisionUrl = (clone $polycomSettings)->where('default_setting_subcategory', 'polycom_provision_url');
        $this->assertSame('', (clone $polycomProvisionUrl)->where('default_setting_enabled', false)->sole()->default_setting_value);
        $this->assertSame('1', (clone $polycomSettings)->where('default_setting_subcategory', 'polycom_headset_mode')
            ->where('default_setting_enabled', true)->sole()->default_setting_value);
        $this->assertSame('0', (clone $polycomSettings)->where('default_setting_subcategory', 'polycom_provision_cert_validate')
            ->where('default_setting_enabled', false)->sole()->default_setting_value);
        $this->assertDatabaseMissing('v_default_settings', ['default_setting_subcategory' => 'polycom_firmware_url_ip321']);
        $polycomProvisionUrl->update(['default_setting_value' => 'https://pbx.example.test/prov', 'default_setting_enabled' => true]);
        $this->assertSame(87, $grandstreamSettings->count());
        $grandstreamFirmware = (clone $grandstreamSettings)->where('default_setting_subcategory', 'grandstream_firmware_path');
        $this->assertSame('', (clone $grandstreamFirmware)->where('default_setting_enabled', false)->sole()->default_setting_value);
        $this->assertSame('f1=440,f2=480,c=200/400;', (clone $grandstreamSettings)
            ->where('default_setting_subcategory', 'grandstream_system_ring')->sole()->default_setting_value);
        $grandstreamFirmware->update(['default_setting_value' => 'https://firmware.example.test/gs', 'default_setting_enabled' => true]);
        $this->assertDatabaseMissing('v_default_settings', ['default_setting_subcategory' => 'grandstream_call_waiting_ring']);
        $this->assertSame(113, $flyingvoiceSettings->count());
        $this->assertEqualsCanonicalizing(['flyingvoice_firmware_p10', 'flyingvoice_codec_iLBC_enable', 'flyingvoice_codec_iLBC_priority'],
            (clone $flyingvoiceSettings)->whereIn('default_setting_uuid', [
                '0b6da5ab-8b0c-4598-822a-23b0d7906d75', 'fa12f54a-7df4-4d00-9dd2-78ad7d3ae2b5', '8fdabbb2-883b-45b0-94e2-c3f18a1e0d2f',
            ])->pluck('default_setting_subcategory')->all());
        $flyingvoiceFirmwareUrl = (clone $flyingvoiceSettings)->where('default_setting_subcategory', 'flyingvoice_firmware_url');
        $this->assertSame('', (clone $flyingvoiceFirmwareUrl)->where('default_setting_enabled', false)->sole()->default_setting_value);
        $flyingvoiceFirmwareUrl->update(['default_setting_value' => 'https://firmware.example.test', 'default_setting_enabled' => true]);
        $this->assertSame(6, $htekSettings->count());
        $this->assertSame('htek_pcport_mode', (clone $htekSettings)->where('default_setting_enabled', false)->sole()->default_setting_subcategory);
        $this->assertSame(104, $yealinkSettings->count());
        $this->assertSame('PCMU,PCMA,G726-32,G729,G723,iLBC,AMR,G722,AMR-WB',
            (clone $swissvoiceCodecOrder)->where('default_setting_enabled', false)->sole()->default_setting_value);
        $this->assertSame(20, $snomSettings->count());
        $firmwareUrl = (clone $snomSettings)->where('default_setting_subcategory', 'snom_firmware_url');
        $this->assertTrue((clone $firmwareUrl)->where('default_setting_value', '')->where('default_setting_enabled', false)->exists());
        $this->assertSame(1, $firmwareUrl->update(['default_setting_value' => 'https://firmware.example.test/', 'default_setting_enabled' => true]));
        $ringFile = (clone $yealinkSettings)->where('default_setting_subcategory', 'yealink_ring_file_10');
        $this->assertSame('Ring10.wav', (clone $ringFile)->sole()->default_setting_value);
        $this->assertSame(1, $ringFile->update(['default_setting_value' => 'Custom.wav', 'default_setting_enabled' => false]));
        $this->assertDatabaseMissing('v_default_settings', ['default_setting_subcategory' => 'yealink_app_unavailable']);
        $this->assertFalse($menuSetting->exists());
        $schema->ensureMetadata();
        $adminPermissions = ['user_view', 'user_add', 'user_edit', 'user_delete', 'user_group_view', 'user_group_edit', 'user_status'];
        $superadminPermissions = [...$adminPermissions, 'user_all', 'api_key', 'user_log_view'];
        $this->assertEqualsCanonicalizing($superadminPermissions, DB::table('v_permissions')
            ->whereIn('application_name', ['User Manager', 'User Logs'])->pluck('permission_name')->all());
        $grants = DB::table('v_group_permissions')->whereIn('permission_name', $superadminPermissions)
            ->get(['group_name', 'permission_name'])->groupBy('group_name');
        $this->assertEqualsCanonicalizing(['admin', 'superadmin'], $grants->keys()->all());
        $this->assertEqualsCanonicalizing($adminPermissions, $grants['admin']->pluck('permission_name')->all());
        $this->assertEqualsCanonicalizing($superadminPermissions, $grants['superadmin']->pluck('permission_name')->all());

        app(DatabaseSeeder::class)->seedPermissions();
        $dialplanPermissions = ['dialplan_view', 'dialplan_add', 'dialplan_edit', 'dialplan_delete',
            'dialplan_context', 'dialplan_domain', 'dialplan_all'];
        $this->assertEqualsCanonicalizing($dialplanPermissions, DB::table('v_permissions')
            ->where('application_uuid', '742714e5-8cdf-32fd-462c-cbe7e3d655db')->pluck('permission_name')->all());
        $dialplanGrants = DB::table('v_group_permissions')->whereIn('permission_name', $dialplanPermissions)
            ->get()->groupBy('group_name');
        $this->assertEqualsCanonicalizing(['admin', 'superadmin'], $dialplanGrants->keys()->all());
        $this->assertSame(['dialplan_view'], $dialplanGrants['admin']->pluck('permission_name')->all());
        $this->assertEqualsCanonicalizing($dialplanPermissions, $dialplanGrants['superadmin']->pluck('permission_name')->all());
        $provision = DB::table('v_default_settings')->where('default_setting_category', 'provision');
        app(DatabaseSeeder::class)->createDefaultSettings();
        $this->assertFalse((clone $provision)->whereIn('default_setting_subcategory', [
            'http_auth_username', 'http_auth_password', 'admin_password',
        ])->exists(), 'Routine updates must not issue new provisioning credentials.');
        app(DatabaseSeeder::class)->createDefaultSettings(initialInstall: true);
        $values = (clone $provision)->where('default_setting_enabled', true)
            ->pluck('default_setting_value', 'default_setting_subcategory');
        $this->assertSame('true', $values['enabled']);
        $this->assertSame('false', $values['http_domain_filter']);
        $this->assertSame('true', $values['http_auth_enabled']);
        $this->assertSame('digest', $values['http_auth_type']);
        $this->assertMatchesRegularExpression('/^[a-zA-Z0-9]{20}$/', $values['http_auth_username']);
        $this->assertMatchesRegularExpression('/^[a-zA-Z0-9]{30}$/', $values['http_auth_password']);
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/', $values['admin_password']);
        $this->assertSame('5060', $values['line_sip_port']);
        $this->assertSame('tcp', $values['line_sip_transport']);
        $this->assertSame('120', $values['line_register_expires']);
        $this->assertSame('*97', $values['voicemail_number']);
        $this->assertFalse((clone $provision)->where('default_setting_subcategory', 'auto_insert_enabled')->exists());
        $passwords = (clone $provision)->where('default_setting_subcategory', 'http_auth_password');
        $this->assertSame('array', (clone $passwords)->sole()->default_setting_name);
        (clone $provision)->where('default_setting_subcategory', 'http_auth_enabled')
            ->update(['default_setting_enabled' => false]);
        $this->assertDatabaseMissing('v_default_settings', [
            'default_setting_category' => 'cdr', 'default_setting_subcategory' => 'format',
        ]);
        $this->artisan('menu:create-fspbx')->assertSuccessful();
        $this->assertDatabaseCount('v_menus', 1);
        $menuUuid = DB::table('v_menus')->where('menu_name', 'fspbx')->sole()->menu_uuid;
        $this->assertSame($menuUuid, (clone $menuSetting)->value('default_setting_value'));
        $this->assertDatabaseHas('v_menu_items', ['menu_uuid' => $menuUuid, 'menu_item_link' => '/menus']);
        $menuPermissions = [
            'menu_view', 'menu_add', 'menu_edit', 'menu_delete', 'menu_item_add', 'menu_item_edit', 'menu_item_delete',
            'menu_item_group_add', 'menu_item_group_delete',
        ];
        $this->assertEqualsCanonicalizing($menuPermissions, DB::table('v_permissions')
            ->where('application_name', 'Menu Manager')->pluck('permission_name')->all());
        $menuGrants = DB::table('v_group_permissions')->whereIn('permission_name', $menuPermissions)->get();
        $this->assertSame(['superadmin'], $menuGrants->pluck('group_name')->unique()->values()->all());
        $this->assertEqualsCanonicalizing($menuPermissions, $menuGrants->pluck('permission_name')->all());

        $this->assertFalse(Schema::hasTable('v_software'));
        $this->assertFalse(Schema::hasTable('v_notifications'));
        $this->assertFalse(Schema::hasTable('v_databases'));
        $this->assertDatabaseCount('v_groups', 6);
        $groupReadPermissions = ['group_view', 'group_member_view'];
        $groupPermissions = [
            ...$groupReadPermissions, 'group_add', 'group_edit', 'group_delete', 'group_member_add', 'group_member_delete',
            'group_permission_view', 'group_permission_add', 'group_permission_edit', 'group_permission_delete',
        ];
        $this->assertEqualsCanonicalizing($groupPermissions, DB::table('v_permissions')
            ->where('application_uuid', '2caf27b0-540a-43d5-bb9b-c9871a1e4f84')->pluck('permission_name')->all());
        $groupGrants = DB::table('v_group_permissions')->whereIn('permission_name', $groupPermissions)
            ->get(['group_name', 'permission_name'])->groupBy('group_name');
        $this->assertEqualsCanonicalizing(['admin', 'superadmin'], $groupGrants->keys()->all());
        $this->assertEqualsCanonicalizing($groupReadPermissions, $groupGrants['admin']->pluck('permission_name')->all());
        $this->assertEqualsCanonicalizing($groupPermissions, $groupGrants['superadmin']->pluck('permission_name')->all());
        $this->assertGreaterThan(150, DB::table('v_languages')->count());
        $this->assertGreaterThan(240, DB::table('v_countries')->count());
        $this->assertDatabaseMissing('v_default_settings', ['default_setting_category' => 'theme']);
        $this->assertDatabaseHas('v_default_settings', [
            'default_setting_category' => 'domain', 'default_setting_subcategory' => 'time_format',
            'default_setting_value' => '12h', 'default_setting_enabled' => true,
        ]);
        $this->assertDatabaseMissing('v_default_settings', ['default_setting_subcategory' => 'setting_value_input_type']);
        $this->assertDatabaseMissing('v_default_settings', ['default_setting_subcategory' => 'password_reset_key']);
        $this->assertFalse(DB::table('v_default_settings')->where('default_setting_category', 'authentication')
            ->whereIn('default_setting_subcategory', ['methods', 'email_send_mode'])->exists());
        $this->assertDatabaseHas('v_default_settings', [
            'default_setting_category' => 'authentication', 'default_setting_subcategory' => 'email_challenge',
            'default_setting_name' => 'boolean', 'default_setting_enabled' => true,
        ]);
        $this->assertDatabaseHas('v_default_settings', [
            'default_setting_category' => 'login', 'default_setting_subcategory' => 'destination',
            'default_setting_value' => '/dashboard', 'default_setting_enabled' => false,
        ]);
        $admin = DB::table('v_groups')->where('group_name', 'superadmin')->sole();
        $grant = ['group_uuid' => $admin->group_uuid, 'permission_name' => 'default_setting_edit'];
        $this->assertDatabaseHas('v_group_permissions', $grant);
        foreach (['v_permissions', 'v_group_permissions'] as $table) {
            $this->assertDatabaseMissing($table, ['permission_name' => 'domain_setting_category_edit']);
            $this->assertFalse(DB::table($table)->whereIn('permission_name', [
                'group_domain', 'group_all', 'group_global', 'group_permissions', 'view_groups',
                'permission_view', 'permission_add', 'permission_edit', 'permission_delete', 'permission_all',
                'database_view', 'database_add', 'database_edit', 'database_delete',
            ])->exists());
            $this->assertFalse(DB::table($table)->whereIn('permission_name', [
                'user_setting_view', 'user_setting_add', 'user_setting_edit', 'user_setting_delete', 'user_setting_category_edit',
            ])->exists());
        }
        $settingsPermissions = [
            'default_setting_view', 'default_setting_add', 'default_setting_edit', 'default_setting_delete',
            'domain_setting_view', 'domain_setting_add', 'domain_setting_edit', 'domain_setting_delete',
        ];
        $this->assertEqualsCanonicalizing($settingsPermissions, DB::table('v_permissions')
            ->whereIn('application_name', ['Default Settings', 'Domain Settings'])->pluck('permission_name')->all());
        $settingsGrants = DB::table('v_group_permissions')->whereIn('permission_name', $settingsPermissions)->get();
        $this->assertSame(['superadmin'], $settingsGrants->pluck('group_name')->unique()->values()->all());
        $this->assertEqualsCanonicalizing($settingsPermissions, $settingsGrants->pluck('permission_name')->all());
        $setting = DB::table('v_default_settings')->where('default_setting_uuid', 'ed380d7d-b3b8-40b4-8528-f10d521ddef0');
        $this->assertSame(30, strlen((clone $setting)->value('default_setting_value')));
        $setting->update(['default_setting_value' => 'custom']);
        DB::table('v_group_permissions')->where($grant)->delete();
        $removedGrant = ['group_name' => 'admin', 'permission_name' => 'user_delete'];
        $this->assertSame(1, DB::table('v_group_permissions')->where($removedGrant)->delete());
        $removedGroupGrant = ['group_name' => 'admin', 'permission_name' => 'group_member_view'];
        $this->assertSame(1, DB::table('v_group_permissions')->where($removedGroupGrant)->delete());
        $removedDialplanGrant = ['group_name' => 'admin', 'permission_name' => 'dialplan_view'];
        $this->assertSame(1, DB::table('v_group_permissions')->where($removedDialplanGrant)->delete());
        $removedMenuGrant = ['group_name' => 'superadmin', 'permission_name' => 'menu_item_delete'];
        $this->assertSame(1, DB::table('v_group_permissions')->where($removedMenuGrant)->delete());
        $settingsCount = DB::table('v_default_settings')->count();

        $domainId = (string) Str::uuid();
        DB::table('v_domains')->insert(['domain_uuid' => $domainId, 'domain_name' => 'install.invalid']);
        $userId = (string) Str::uuid();
        DB::table('v_users')->insert(['user_uuid' => $userId, 'domain_uuid' => $domainId, 'username' => 'admin']);
        $language = UserSetting::create([
            'user_uuid' => $userId,
            'domain_uuid' => $domainId,
            'user_setting_category' => 'domain',
            'user_setting_subcategory' => 'language',
            'user_setting_name' => 'code',
            'user_setting_value' => 'es-mx',
            'user_setting_enabled' => true,
        ]);
        DB::table('v_user_groups')->insert(['user_group_uuid' => (string) Str::uuid(), 'domain_uuid' => $domainId,
            'group_uuid' => $admin->group_uuid, 'group_name' => 'superadmin', 'user_uuid' => $userId]);
        $this->assertDatabaseHas('view_users', ['user_uuid' => $userId, 'group_names' => 'superadmin']);
        $this->assertDatabaseHas('view_groups', ['group_uuid' => $admin->group_uuid, 'group_members' => 1]);

        $this->actingAs((new User)->forceFill(['user_uuid' => $userId, 'domain_uuid' => $domainId]));
        $this->withSession(['domain_uuid' => $domainId, 'permissions' => $groupGrants['superadmin']]);
        $customGroup = $this->postJson(route('groups.store'), [
            'domain_uuid' => $domainId, 'group_name' => 'Support', 'group_level' => 30,
        ])->assertOk()->json('group_uuid');
        $this->postJson(route('groups.permissions.toggle', $customGroup), [
            'items' => ['group_view'], 'assigned' => true,
        ])->assertOk();
        $groupCount = DB::table('v_group_permissions')->count();

        $domain = Domain::findOrFail($domainId);
        $settings = app(SettingsManagementService::class);
        $paging = DefaultSettings::where('default_setting_category', 'domain')
            ->where('default_setting_subcategory', 'paging')->sole();
        $paging->update(['default_setting_subcategory' => 'custom_paging']);
        $systemLanguage = DefaultSettings::where('default_setting_category', 'domain')
            ->where('default_setting_subcategory', 'language')->sole();
        $this->assertSame('en-us', $systemLanguage->default_setting_value);
        $settings->saveDefault([
            'default_setting_category' => 'domain', 'default_setting_subcategory' => 'language',
            'default_setting_name' => 'code', 'default_setting_value' => 'de-de', 'default_setting_enabled' => true,
        ], $systemLanguage);
        $domainLanguage = $settings->saveDomainOverride($domain, [
            'domain_setting_category' => 'domain', 'domain_setting_subcategory' => 'language',
            'domain_setting_name' => 'code', 'domain_setting_value' => 'fr-fr', 'domain_setting_enabled' => true,
        ]);
        $this->app->useStoragePath($lab.'/storage');
        $this->app->usePublicPath($lab.'/public');
        (require database_path('migrations/2026_12_08_000001_create_dialplan_templates.php'))->up();
        (require database_path('migrations/2026_12_10_000001_add_enabled_to_dialplan_templates.php'))->up();
        $dialplans = app(DialplanProvisioningService::class);
        $this->partialMock(DialplanService::class)->shouldReceive('clearDialplanCache')->andReturnNull();
        $dialplans->installShared($domain);
        $dialplans->bootstrapForDomain($domain);
        $this->partialMock(DialplanService::class)->shouldReceive('clearDialplanCache')->once()->with($domain->domain_name);
        $customRoute = app(DialplanService::class)->save([
            'domain_uuid' => $domainId, 'dialplan_context' => $domain->domain_name,
            'dialplan_name' => 'custom-route', 'dialplan_continue' => 'false',
            'dialplan_order' => 500, 'dialplan_enabled' => 'true',
            'dialplan_details' => [
                ['dialplan_detail_tag' => 'condition', 'dialplan_detail_type' => 'destination_number', 'dialplan_detail_data' => '^123$'],
                ['dialplan_detail_tag' => 'action', 'dialplan_detail_type' => 'answer', 'dialplan_detail_order' => 10],
            ],
        ]);
        $routes = DB::table('v_dialplans')->count();
        $this->assertGreaterThan(2, $routes);

        $customMenu = (string) Str::uuid();
        DB::table('v_menus')->insert(['menu_uuid' => $customMenu, 'menu_name' => 'default']);
        $menuSetting->update(['default_setting_value' => $customMenu]);
        DB::table('v_domain_settings')->insert([
            'domain_setting_uuid' => (string) Str::uuid(), 'domain_uuid' => $domainId, 'domain_setting_category' => 'domain',
            'domain_setting_subcategory' => 'menu', 'domain_setting_name' => 'uuid', 'domain_setting_value' => $menuUuid,
            'domain_setting_enabled' => true,
        ]);
        $itemCount = DB::table('v_menu_items')->count();

        $catalog = new BundledAppCatalog();
        $catalog->createTables();
        $schema->ensureSchemas();
        $catalog->seedDefaults($schema);
        $this->seed(RecommendedSettingsSeeder::class);
        app(DatabaseSeeder::class)->seedPermissions();
        app(DatabaseSeeder::class)->createDefaultSettings(initialInstall: true);
        $this->assertSame('custom', (clone $passwords)->sole()->default_setting_value);
        $this->assertSame($values['http_auth_username'], (clone $provision)
            ->where('default_setting_subcategory', 'http_auth_username')->sole()->default_setting_value);
        $this->assertSame($values['admin_password'], (clone $provision)
            ->where('default_setting_subcategory', 'admin_password')->sole()->default_setting_value);
        $this->assertFalse((clone $provision)->where('default_setting_subcategory', 'http_auth_enabled')
            ->sole()->default_setting_enabled);
        $this->artisan('menu:create-fspbx')->assertSuccessful();
        $this->artisan('menu:create-fspbx', ['--update' => true])->assertSuccessful();
        $this->assertDatabaseCount('v_menus', 2);
        $this->assertDatabaseCount('v_menu_items', $itemCount);
        $menus = app(MenuSelectionService::class);
        $this->assertSame($customMenu, $menus->systemDefault()->menu_uuid);
        $this->assertSame($menuUuid, $menus->forAccount($domainId)->menu_uuid);
        $menuSetting->update(['default_setting_value' => (string) Str::uuid()]);
        $this->artisan('menu:create-fspbx')->assertSuccessful();
        $this->assertSame($menuUuid, (clone $menuSetting)->value('default_setting_value'));
        $this->assertDatabaseMissing('v_group_permissions', $removedMenuGrant);
        $dialplans->bootstrapForDomain($domain);
        $this->assertSame('de-de', $systemLanguage->refresh()->default_setting_value);
        $this->assertSame('fr-fr', $domainLanguage->refresh()->domain_setting_value);
        $this->assertSame('custom_paging', $paging->refresh()->default_setting_subcategory);
        $this->assertDatabaseMissing('v_default_settings', [
            'default_setting_category' => 'domain', 'default_setting_subcategory' => 'paging',
        ]);
        $this->assertSame('custom', $setting->value('default_setting_value'));
        $this->assertSame(110, $fanvilSettings->count());
        $this->assertSame('custom-i30.z', $fanvilI30Firmware->where('default_setting_enabled', true)->sole()->default_setting_value);
        $this->assertSame('Front desk', $fanvilGreeting->sole()->default_setting_value);
        $this->assertSame(51, $polycomSettings->count());
        $this->assertSame('https://pbx.example.test/prov',
            $polycomProvisionUrl->where('default_setting_enabled', true)->sole()->default_setting_value);
        $this->assertSame(87, $grandstreamSettings->count());
        $this->assertSame('https://firmware.example.test/gs',
            $grandstreamFirmware->where('default_setting_enabled', true)->sole()->default_setting_value);
        $this->assertSame(113, $flyingvoiceSettings->count());
        $this->assertSame('https://firmware.example.test', $flyingvoiceFirmwareUrl->where('default_setting_enabled', true)->sole()->default_setting_value);
        $this->assertTrue($ringFile->where('default_setting_value', 'Custom.wav')->where('default_setting_enabled', false)->exists());
        $this->assertSame(20, $snomSettings->count());
        $this->assertTrue($firmwareUrl->where('default_setting_value', 'https://firmware.example.test/')->where('default_setting_enabled', true)->exists());
        $this->assertSame('es-mx', $language->refresh()->user_setting_value);
        $this->assertDatabaseMissing('v_group_permissions', $grant);
        $this->assertDatabaseMissing('v_group_permissions', $removedGrant);
        $this->assertDatabaseMissing('v_group_permissions', $removedGroupGrant);
        $this->assertDatabaseMissing('v_group_permissions', $removedDialplanGrant);
        $this->assertDatabaseHas('view_groups', [
            'group_uuid' => $customGroup, 'domain_uuid' => $domainId, 'group_name' => 'Support', 'group_permissions' => 1,
        ]);
        $this->assertDatabaseHas('v_group_permissions', ['group_uuid' => $customGroup, 'permission_name' => 'group_view']);
        $this->assertDatabaseCount('v_group_permissions', $groupCount);
        $this->assertDatabaseCount('v_default_settings', $settingsCount);
        $this->assertDatabaseCount('v_dialplans', $routes);
        $this->assertStringContainsString('application="answer"', $customRoute->refresh()->dialplan_xml);
        $this->assertSame(2, $customRoute->dialplan_details()->count());

        // Exercise the historical FS PBX wake-up update with local template copies.
        DB::table('v_default_settings')->where('default_setting_category', 'cache')
            ->where('default_setting_subcategory', 'location')->update(['default_setting_value' => $lab]);
        DB::table('v_default_settings')->where('default_setting_category', 'cache')
            ->where('default_setting_subcategory', 'method')->update(['default_setting_value' => 'file']);
        $update = new Update0942();
        Http::preventStrayRequests();
        $this->assertTrue($update->apply());
        $this->assertDatabaseCount('v_dialplans', $routes);
        foreach (['*925', '*926'] as $number) {
            $route = DB::table('v_dialplans')->where('domain_uuid', $domainId)->where('dialplan_number', $number)->sole();
            $this->assertDatabaseHas('v_dialplan_details', ['dialplan_uuid' => $route->dialplan_uuid, 'dialplan_detail_type' => 'lua']);
        }
    }
}
