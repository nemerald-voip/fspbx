<?php

namespace Tests\Unit;

use App\Models\AccessControl;
use App\Services\ConferenceCenterService;
use App\Services\ConferenceRoomService;
use App\Services\ConferenceService;
use App\Services\DialplanService;
use App\Services\Install\InstallSchema;
use Database\Seeders\AccessControlSeeder;
use Database\Seeders\ConferenceDefaultsSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class AccessControlAndConferenceInstallationTest extends TestCase
{
    private string $confDir;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'installation_test',
            'database.connections.installation_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'cache.default' => 'array',
            'session.driver' => 'array',
        ]);
        app(InstallSchema::class)->ensureAccessControlsSchema();
        app(InstallSchema::class)->ensureConferenceCentersSchema();
        app(InstallSchema::class)->ensureConferencesSchema();
        DB::statement('CREATE TABLE v_default_settings (default_setting_uuid TEXT PRIMARY KEY, default_setting_category, default_setting_subcategory, default_setting_name, default_setting_value, default_setting_enabled, default_setting_description)');
        $this->confDir = sys_get_temp_dir().'/fspbx-install-acl-'.Str::uuid();
        File::makeDirectory($this->confDir.'/autoload_configs', 0700, true);
        DB::table('v_default_settings')->insert([
            'default_setting_uuid' => (string) Str::uuid(),
            'default_setting_category' => 'switch',
            'default_setting_subcategory' => 'conf',
            'default_setting_name' => 'dir',
            'default_setting_value' => $this->confDir,
            'default_setting_enabled' => 'true',
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->confDir);
        DB::purge('installation_test');
        parent::tearDown();
    }

    public function test_empty_install_gets_the_network_lists_and_repeat_setup_keeps_admin_edits(): void
    {
        $this->seed(AccessControlSeeder::class);
        $providers = AccessControl::where('access_control_name', 'providers')->sole();
        $this->assertSame('deny', $providers->access_control_default);
        $this->assertCount(0, $providers->nodes);
        $private = AccessControl::where('access_control_name', 'rfc1918')->sole();
        $this->assertSame('deny', $private->access_control_default);
        $this->assertEqualsCanonicalizing(['10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16'], $private->nodes()->where('node_type', 'allow')->pluck('node_cidr')->all());
        $private->nodes()->where('node_cidr', '10.0.0.0/8')->delete();
        app(InstallSchema::class)->ensureAccessControlsSchema();
        $this->seed(AccessControlSeeder::class);
        $this->assertDatabaseCount('v_access_controls', 2);
        $this->assertCount(2, $private->nodes()->get());
    }

    public function test_custom_acl_import_is_atomic_and_keeps_the_static_source(): void
    {
        $path = $this->confDir.'/autoload_configs/acl.conf.xml';
        $xml = '<configuration><network-lists><list name="domains" default="deny"><node type="allow" cidr="192.0.2.10/32" description="Carrier"/></list><list name="office" default="allow"><node type="deny" cidr="198.51.100.3/32"/></list></network-lists></configuration>';
        File::put($path, str_replace('type="deny"', 'type="typo"', $xml));
        try {
            app(AccessControlSeeder::class)->run();
            $this->fail('An invalid ACL node should stop the import.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('office', $exception->getMessage());
        }
        $this->assertDatabaseEmpty('v_access_controls');
        $this->assertDatabaseEmpty('v_access_control_nodes');

        File::put($path, $xml);
        $this->seed(AccessControlSeeder::class);
        $this->assertSame($xml, File::get($path));
        $this->assertSame('Carrier', AccessControl::where('access_control_name', 'providers')->sole()->nodes()->sole()->node_description);
        $this->assertSame('deny', AccessControl::where('access_control_name', 'office')->sole()->nodes()->sole()->node_type);
    }

    public function test_bundled_conference_profiles_and_controls_are_imported_on_a_fresh_install(): void
    {
        $this->seed(ConferenceDefaultsSeeder::class);
        $xml = simplexml_load_file(resource_path('autoload_configs/conference.conf'));
        foreach ($xml->xpath('caller-controls/group') as $group) {
            $control = DB::table('v_conference_controls')->where('control_name', (string) $group['name'])->sole();
            $details = DB::table('v_conference_control_details')->where('conference_control_uuid', $control->conference_control_uuid);
            $this->assertSame('true', $control->control_enabled);
            $this->assertSame(count($group->control), $details->where('control_enabled', 'true')->count());
        }
        foreach ($xml->xpath('profiles/profile') as $profile) {
            $row = DB::table('v_conference_profiles')->where('profile_name', (string) $profile['name'])->sole();
            $params = DB::table('v_conference_profile_params')->where('conference_profile_uuid', $row->conference_profile_uuid);
            $this->assertSame('true', $row->profile_enabled);
            $this->assertSame(count($profile->param), $params->where('profile_param_enabled', 'true')->count());
        }
        $this->assertDatabaseHas('v_conference_profile_params', ['profile_param_name' => 'moderator-controls', 'profile_param_value' => 'moderator']);
    }

    public function test_custom_conference_xml_is_preferred_and_retries_only_seed_empty_tables(): void
    {
        $path = $this->confDir.'/autoload_configs/conference.conf';
        File::put($path, '<configuration><profiles><profile name="local"/></profiles></configuration>');
        File::put($path.'.xml.noload', '<configuration><caller-controls><group name="custom"><control digits="0" action="event" data="0"/></group></caller-controls><profiles><profile name="custom"><param name="flag" value="one"/><param name="flag" value="two"/></profile></profiles></configuration>');
        $this->seed(ConferenceDefaultsSeeder::class);
        $uuid = DB::table('v_conference_controls')->sole()->conference_control_uuid;
        $this->assertDatabaseHas('v_conference_control_details', ['conference_control_uuid' => $uuid, 'control_digits' => '0', 'control_data' => '0']);
        $this->assertSame('custom', DB::table('v_conference_profiles')->sole()->profile_name);
        $this->assertEqualsCanonicalizing(['one', 'two'], DB::table('v_conference_profile_params')->where('profile_param_name', 'flag')->pluck('profile_param_value')->all());

        File::delete($path.'.xml.noload');
        DB::table('v_conference_control_details')->delete();
        DB::table('v_conference_profile_params')->delete();
        DB::table('v_conference_profiles')->delete();
        app(InstallSchema::class)->ensureConferencesSchema();
        $this->seed(ConferenceDefaultsSeeder::class);
        $this->seed(ConferenceDefaultsSeeder::class);
        $this->assertSame($uuid, DB::table('v_conference_controls')->sole()->conference_control_uuid);
        $this->assertDatabaseEmpty('v_conference_control_details');
        $this->assertSame('local', DB::table('v_conference_profiles')->sole()->profile_name);
        $this->assertDatabaseEmpty('v_conference_profile_params');
    }

    public function test_native_conference_saves_and_room_assignments_survive_repeated_setup(): void
    {
        DB::statement('CREATE TABLE v_dialplans (dialplan_uuid TEXT PRIMARY KEY, domain_uuid, app_uuid, dialplan_name, dialplan_number, dialplan_context, dialplan_continue, dialplan_xml, dialplan_order, dialplan_enabled, dialplan_description, insert_date, insert_user, update_date, update_user)');
        $domain = (string) Str::uuid();
        $user = (string) Str::uuid();
        session(['domain_uuid' => $domain, 'domain_name' => 'conference.invalid', 'user_uuid' => $user]);
        $this->mock(DialplanService::class)->shouldReceive('clearDialplanCache')->twice()->with('conference.invalid');
        $center = app(ConferenceCenterService::class)->save([
            'conference_center_name' => 'Meetings', 'conference_center_extension' => '9310',
            'conference_center_pin_length' => 4, 'conference_center_enabled' => 'true',
        ]);
        $room = app(ConferenceRoomService::class)->save([
            'conference_center_uuid' => $center->getKey(), 'conference_room_name' => 'Operations',
            'moderator_pin' => '0011', 'participant_pin' => '0099', 'enabled' => 'true',
            'record' => 'false', 'wait_mod' => 'true', 'moderator_endconf' => 'false',
            'announce_name' => 'false', 'announce_recording' => 'false', 'announce_count' => 'false',
            'sounds' => 'true', 'mute' => 'false',
        ]);
        $assignment = ['conference_room_user_uuid' => (string) Str::uuid(), 'domain_uuid' => $domain, 'conference_room_uuid' => $room->getKey(), 'user_uuid' => $user];
        DB::table('v_conference_room_users')->insert($assignment);
        app(InstallSchema::class)->ensureConferenceCentersSchema();
        $this->assertDatabaseHas('v_conference_room_users', $assignment);
        $this->assertSame($center->getKey(), $room->refresh()->conferenceCenter->getKey());
        $this->assertSame('0011', $room->moderator_pin);
        $this->assertStringContainsString('conference_center', $center->dialplan->dialplan_xml);

        $conference = app(ConferenceService::class)->save([
            'conference_name' => 'Team', 'conference_extension' => '9351', 'conference_profile' => 'wideband',
            'conference_pin_number' => '0042', 'conference_enabled' => 'true',
        ]);
        $assignment = ['conference_user_uuid' => (string) Str::uuid(), 'conference_uuid' => $conference->getKey(), 'domain_uuid' => $domain, 'user_uuid' => $user];
        DB::table('v_conference_users')->insert($assignment);
        app(InstallSchema::class)->ensureConferencesSchema();
        $this->assertDatabaseHas('v_conference_users', $assignment);
        $this->assertStringContainsString('9351@conference.invalid@wideband+0042', $conference->refresh()->dialplan->dialplan_xml);
    }

    public function test_seeding_preserves_role_boundaries_denials_and_conference_settings(): void
    {
        DB::statement('CREATE TABLE v_permissions (permission_uuid TEXT PRIMARY KEY, application_name, permission_name UNIQUE, insert_date)');
        DB::statement('CREATE TABLE v_groups (group_uuid TEXT PRIMARY KEY, group_name)');
        DB::statement('CREATE TABLE v_group_permissions (group_permission_uuid TEXT PRIMARY KEY, group_uuid, group_name, permission_name, permission_protected, permission_assigned, insert_date, UNIQUE(group_uuid, permission_name))');
        foreach (['superadmin', 'admin', 'user'] as $group) {
            DB::table('v_groups')->insert(['group_name' => $group, 'group_uuid' => (string) Str::uuid()]);
        }
        $seed = function () {
            $seeder = new DatabaseSeeder();
            foreach (['createPermissions', 'createGroupPermissions', 'createDefaultSettings'] as $method) {
                (new \ReflectionMethod($seeder, $method))->invoke($seeder);
            }
        };
        $seed();
        $this->assertDatabaseHas('v_group_permissions', ['group_name' => 'superadmin', 'permission_name' => 'access_control_edit']);
        $this->assertDatabaseMissing('v_group_permissions', ['group_name' => 'admin', 'permission_name' => 'access_control_edit']);
        $this->assertDatabaseHas('v_group_permissions', ['group_name' => 'user', 'permission_name' => 'conference_room_view']);
        $this->assertDatabaseMissing('v_group_permissions', ['group_name' => 'user', 'permission_name' => 'conference_center_all']);
        $this->assertDatabaseHas('v_permissions', ['permission_name' => 'conference_session_view']);
        $this->assertDatabaseMissing('v_group_permissions', ['permission_name' => 'conference_session_view']);
        $this->assertDatabaseMissing('v_permissions', ['permission_name' => 'access_control_node_delete']);
        $this->assertDatabaseHas('v_group_permissions', ['group_name' => 'superadmin', 'permission_name' => 'conference_control_detail_edit']);
        $this->assertDatabaseMissing('v_group_permissions', ['group_name' => 'admin', 'permission_name' => 'conference_profile_edit']);
        $this->assertDatabaseHas('v_group_permissions', ['group_name' => 'admin', 'permission_name' => 'conference_destinations']);
        $this->assertDatabaseHas('v_group_permissions', ['group_name' => 'user', 'permission_name' => 'conference_interactive_mute']);
        $this->assertDatabaseMissing('v_group_permissions', ['group_name' => 'user', 'permission_name' => 'conference_active_view']);
        $this->assertDatabaseHas('v_permissions', ['permission_name' => 'conference_interactive_gain']);
        $this->assertDatabaseMissing('v_group_permissions', ['permission_name' => 'conference_interactive_gain']);
        $settings = DB::table('v_default_settings')->where('default_setting_category', 'conference_center');
        $this->assertEqualsCanonicalizing(['session_enabled', 'account_code_enabled'], (clone $settings)->where('default_setting_value', 'false')->pluck('default_setting_subcategory')->all());
        $grant = DB::table('v_group_permissions')->where('group_name', 'admin')->where('permission_name', 'conference_center_edit');
        $grant->update(['permission_assigned' => 'false']);
        $settings->where('default_setting_subcategory', 'session_enabled')->update(['default_setting_value' => 'true']);
        $seed();
        $this->assertSame('false', $grant->value('permission_assigned'));
        $this->assertSame('true', $settings->value('default_setting_value'));
    }
}
