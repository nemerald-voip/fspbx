<?php

namespace Tests\Feature\Api\V1;

use App\Http\Controllers\VirtualReceptionistController;
use App\Models\FusionCache;
use App\Models\IvrMenus;
use App\Models\User;
use Illuminate\Cache\RateLimiter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VirtualReceptionistCrudTest extends TestCase
{
    private const DOMAIN = '11111111-1111-4111-8111-111111111111';
    private const FOREIGN = '22222222-2222-4222-8222-222222222222';
    private const ACTOR = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
    private const ROLE = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
    private const FOREIGN_IVR = '10000000-0000-4000-8000-000000000009';
    private const FOREIGN_KEY = '10000000-0000-4000-8000-000000000008';
    private const BRIDGE = '20000000-0000-4000-8000-000000000006';

    private string $cacheDirectory;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('database.connections.ivr_test', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        config()->set('database.default', 'ivr_test');
        config()->set('cache.default', 'array');
        DB::purge('ivr_test');
        Log::spy()->shouldReceive('channel')->andReturnSelf();
        $limiter = new RateLimiter(Cache::store('array'));
        $limiter->for('api', app(RateLimiter::class)->limiter('api'));
        $this->app->instance(RateLimiter::class, $limiter);
        Storage::fake('sounds')->put('en/us/callie/ivr/8000/ivr-that_was_an_invalid_entry.wav', 'x');

        $this->cacheDirectory = sys_get_temp_dir().'/fspbx-ivr-api-'.bin2hex(random_bytes(6));
        File::makeDirectory($this->cacheDirectory);
        $this->setCache('file', $this->cacheDirectory);

        $extension = ['uuid', 'domain_uuid', 'extension'];
        foreach ([
            'v_domains' => ['domain_uuid', 'domain_name'],
            'v_user_groups' => ['user_group_uuid', 'user_uuid', 'domain_uuid', 'group_uuid', 'group_name'],
            'v_groups' => ['group_uuid', 'domain_uuid', 'group_name', 'group_level'],
            'v_group_permissions' => ['group_uuid', 'permission_name', 'permission_assigned'],
            'user_domain_permission' => ['id', 'user_uuid', 'domain_uuid'],
            'user_domain_group_permissions' => ['id', 'user_uuid', 'domain_group_uuid'],
            'domain_group_relations' => ['domain_group_uuid', 'domain_uuid'],
            'v_domain_settings' => ['domain_uuid', 'domain_setting_category', 'domain_setting_subcategory', 'domain_setting_enabled', 'domain_setting_value'],
            'v_default_settings' => ['default_setting_category', 'default_setting_subcategory', 'default_setting_enabled', 'default_setting_value'],
            'v_vars' => ['var_name', 'var_value', 'var_category', 'var_enabled'],
            'v_music_on_hold' => ['music_on_hold_uuid', 'domain_uuid', 'music_on_hold_name'],
            (new \App\Models\MusicStreams())->getTable() => ['music_stream_uuid', 'domain_uuid', 'stream_name', 'stream_location', 'stream_enabled'],
            'v_ivr_menus' => ['ivr_menu_uuid', 'domain_uuid', 'dialplan_uuid', 'ivr_menu_name', 'ivr_menu_extension', 'ivr_menu_greet_long', 'ivr_menu_invalid_sound', 'ivr_menu_exit_sound', 'ivr_menu_pin_number', 'ivr_menu_timeout', 'ivr_menu_exit_app', 'ivr_menu_exit_data', 'ivr_menu_max_failures', 'ivr_menu_max_timeouts', 'ivr_menu_digit_len', 'ivr_menu_direct_dial', 'ivr_menu_ringback', 'ivr_menu_cid_prefix', 'ivr_menu_context', 'ivr_menu_enabled', 'ivr_menu_description'],
            'v_ivr_menu_options' => ['ivr_menu_option_uuid', 'ivr_menu_uuid', 'domain_uuid', 'ivr_menu_option_digits', 'ivr_menu_option_action', 'ivr_menu_option_param', 'ivr_menu_option_order', 'ivr_menu_option_description', 'ivr_menu_option_enabled'],
            'v_dialplans' => ['dialplan_uuid', 'domain_uuid', 'app_uuid', 'dialplan_context', 'dialplan_name', 'dialplan_number', 'dialplan_destination', 'dialplan_continue', 'dialplan_enabled', 'dialplan_order', 'dialplan_xml', 'dialplan_description', 'insert_date', 'insert_user', 'update_date', 'update_user'],
            'v_extensions' => ['extension_uuid', 'domain_uuid', 'extension', 'effective_caller_id_name', 'directory_first_name', 'directory_last_name'],
            'extension_advanced_settings' => ['uuid', 'extension_uuid', 'suspended'],
            'v_voicemails' => ['voicemail_uuid', 'domain_uuid', 'voicemail_id', 'voicemail_description'],
            'v_recordings' => ['recording_uuid', 'domain_uuid', 'recording_name', 'recording_filename'],
            'v_bridges' => ['bridge_uuid', 'domain_uuid', 'bridge_name', 'bridge_enabled', 'bridge_destination'],
            'v_ring_groups' => ['ring_group_uuid', 'domain_uuid', 'ring_group_extension'],
            'v_call_center_queues' => ['call_center_queue_uuid', 'domain_uuid', 'queue_extension'],
            'v_fax' => ['fax_uuid', 'domain_uuid', 'fax_extension'],
            'v_call_flows' => ['call_flow_uuid', 'domain_uuid', 'call_flow_extension'],
            'v_conference_centers' => ['conference_center_uuid', 'domain_uuid', 'conference_center_extension'],
            'v_conferences' => ['conference_uuid', 'domain_uuid', 'conference_extension'],
            'flag_overrides' => ['uuid', 'domain_uuid', 'owner_type', 'owner_uuid', 'sort_order'],
            (new \App\Models\BusinessHour())->getTable() => $extension,
            (new \App\Models\AiAgent())->getTable() => ['ai_agent_uuid', 'domain_uuid', 'extension'],
            (new \App\Models\DynamicRoute())->getTable() => ['dynamic_route_uuid', 'domain_uuid', 'extension'],
            (new \App\Models\PagingGroup())->getTable() => $extension,
        ] as $name => $columns) {
            Schema::create($name, function (Blueprint $table) use ($columns) {
                foreach ($columns as $column) {
                    $table->string($column)->nullable();
                }
            });
        }

        DB::table('v_domains')->insert([
            ['domain_uuid' => self::DOMAIN, 'domain_name' => 'local.example.com'],
            ['domain_uuid' => self::FOREIGN, 'domain_name' => 'foreign.example.com'],
        ]);
        DB::table('v_vars')->insert(['var_name' => 'us-ring', 'var_value' => '%(2000, 4000, 440, 480)', 'var_category' => 'Ringtones', 'var_enabled' => 'true']);
        DB::table('v_groups')->insert(['group_uuid' => self::ROLE, 'group_name' => 'admin', 'group_level' => 50]);
        DB::table('v_user_groups')->insert(['user_uuid' => self::ACTOR, 'domain_uuid' => self::DOMAIN, 'group_uuid' => self::ROLE]);
        DB::table('v_extensions')->insert([
            ['extension_uuid' => '20000000-0000-4000-8000-000000000001', 'domain_uuid' => self::DOMAIN, 'extension' => '1001'],
            ['extension_uuid' => '20000000-0000-4000-8000-000000000002', 'domain_uuid' => self::FOREIGN, 'extension' => '7777'],
        ]);
        DB::table('v_voicemails')->insert(['voicemail_uuid' => '20000000-0000-4000-8000-000000000003', 'domain_uuid' => self::DOMAIN, 'voicemail_id' => '1001']);
        DB::table('v_bridges')->insert(['bridge_uuid' => self::BRIDGE, 'domain_uuid' => self::DOMAIN, 'bridge_name' => 'Trunk', 'bridge_enabled' => 'true']);
        DB::table('v_recordings')->insert([
            ['recording_uuid' => '20000000-0000-4000-8000-000000000004', 'domain_uuid' => self::DOMAIN, 'recording_name' => 'Ours', 'recording_filename' => 'ours.wav'],
            ['recording_uuid' => '20000000-0000-4000-8000-000000000005', 'domain_uuid' => self::FOREIGN, 'recording_name' => 'Theirs', 'recording_filename' => 'theirs.wav'],
        ]);
        DB::table('v_ivr_menus')->insert(['ivr_menu_uuid' => self::FOREIGN_IVR, 'domain_uuid' => self::FOREIGN, 'dialplan_uuid' => '30000000-0000-4000-8000-000000000009', 'ivr_menu_name' => 'Foreign', 'ivr_menu_extension' => '9150', 'ivr_menu_enabled' => 'true']);
        DB::table('v_ivr_menu_options')->insert(['ivr_menu_option_uuid' => self::FOREIGN_KEY, 'ivr_menu_uuid' => self::FOREIGN_IVR, 'domain_uuid' => self::FOREIGN, 'ivr_menu_option_digits' => '1', 'ivr_menu_option_action' => 'menu-exec-app', 'ivr_menu_option_param' => 'transfer 7777 XML foreign.example.com', 'ivr_menu_option_enabled' => '1']);

        foreach (['ivr_menu_view', 'ivr_menu_add', 'ivr_menu_edit', 'ivr_menu_delete'] as $permission) {
            DB::table('v_group_permissions')->insert(['group_uuid' => self::ROLE, 'permission_name' => $permission, 'permission_assigned' => 'true']);
        }
        Sanctum::actingAs((new User())->forceFill(['user_uuid' => self::ACTOR, 'domain_uuid' => self::DOMAIN]));
        $this->withToken('test-token');
        // A different domain in the web session must never affect an API request.
        session(['domain_uuid' => self::FOREIGN, 'domain_name' => 'foreign.example.com']);

        $router = app('router');
        $router->setRoutes(new RouteCollection());
        $router->prefix('api/v1')->middleware('api')->group(base_path('routes/api_v1.php'));
    }

    protected function tearDown(): void
    {
        $this->setCache(null, null);
        File::deleteDirectory($this->cacheDirectory);
        DB::disconnect('ivr_test');
        parent::tearDown();
    }

    public static function routes(): array
    {
        $ivr = self::FOREIGN_IVR;
        $key = $ivr.'/keys/'.self::FOREIGN_KEY;

        return [['GET', '', 'ivr_menu_view'], ['POST', '', 'ivr_menu_add'], ['GET', $ivr, 'ivr_menu_view'],
            ['PATCH', $ivr, 'ivr_menu_edit'], ['DELETE', $ivr, 'ivr_menu_delete'],
            ['GET', $ivr.'/keys', 'ivr_menu_view'], ['POST', $ivr.'/keys', 'ivr_menu_edit'],
            ['GET', $key, 'ivr_menu_view'], ['PATCH', $key, 'ivr_menu_edit'], ['DELETE', $key, 'ivr_menu_edit']];
    }

    /** @dataProvider routes */
    public function test_routes_need_domain_access_and_their_permission(string $method, string $path, string $permission): void
    {
        $body = $method === 'POST' ? ($path === '' ? $this->body() : $this->key()) : [];
        $this->json($method, str_replace(self::DOMAIN, self::FOREIGN, $this->url($path)), $body)->assertForbidden();
        if ($path !== '') {
            $this->json($method, $this->url($path), $body)->assertNotFound()->assertJsonPath('error.param', 'ivr_menu_uuid');
            $this->json($method, $this->url(str_replace(self::FOREIGN_IVR, 'nope', $path)), $body + ['ivr_menu_extension' => '9199'])
                ->assertStatus(400)->assertJsonPath('error.param', 'ivr_menu_uuid');
        }
        DB::table('v_group_permissions')->where('permission_name', $permission)->delete();
        Cache::flush(); // permissions are cached between requests
        $this->json($method, $this->url($path), $body)->assertForbidden()->assertJsonPath('error.permission', $permission);
        $this->assertSame([1, 1], [DB::table('v_ivr_menus')->count(), DB::table('v_ivr_menu_options')->count()]);
    }

    public function test_a_key_is_only_reachable_through_its_own_receptionist(): void
    {
        [$first, $second] = [$this->create(), $this->create(['ivr_menu_extension' => '9151'])];
        $key = $this->postJson($this->url("$first/keys"), $this->key())->assertCreated()->json('ivr_menu_option_uuid');
        foreach (['GET', 'PATCH', 'DELETE'] as $method) {
            foreach ([$key, self::FOREIGN_KEY] as $uuid) {
                $this->json($method, $this->url("$second/keys/$uuid"))->assertNotFound()->assertJsonPath('error.param', 'ivr_menu_option_uuid');
            }
            $this->json($method, $this->url("$second/keys/nope"), ['ivr_menu_option_digits' => '9'])->assertStatus(400)->assertJsonPath('error.param', 'ivr_menu_option_uuid');
        }
        $this->assertDatabaseHas('v_ivr_menu_options', ['ivr_menu_option_uuid' => $key]);
    }

    public function test_create_uses_the_route_domain_defaults_and_writes_the_dialplan(): void
    {
        $response = $this->postJson($this->url(), $this->body() + [
            'domain_uuid' => self::FOREIGN, 'ivr_menu_context' => 'foreign.example.com', 'ivr_menu_exit_app' => 'system', 'ivr_menu_exit_data' => 'id',
            'flag_overrides' => [['flag_uuid' => 'x']], 'ivr_menu_pin_number' => '4821',
        ])->assertCreated()->assertJsonPath('domain_uuid', self::DOMAIN)->assertJsonPath('ivr_menu_timeout', 3)->assertJsonPath('repeat_prompt', 3)
            ->assertJsonPath('ivr_menu_ringback', '${us-ring}')->assertJsonPath('ivr_menu_direct_dial', false)->assertJsonPath('ivr_menu_enabled', true)
            ->assertJsonPath('ivr_menu_exit_action', 'voicemails')->assertJsonPath('ivr_menu_exit_target', '1001')
            ->assertJsonPath('keys', [])->assertJsonPath('ivr_menu_pin_set', true)->assertJsonMissingPath('ivr_menu_pin_number');
        $this->assertStringNotContainsString('4821', $response->getContent());
        $uuid = $response->json('ivr_menu_uuid');
        $response->assertHeader('Location', $this->url($uuid));
        $this->assertDatabaseHas('v_ivr_menus', ['ivr_menu_uuid' => $uuid, 'domain_uuid' => self::DOMAIN, 'ivr_menu_context' => 'local.example.com', 'ivr_menu_timeout' => '3000', 'ivr_menu_exit_app' => 'transfer', 'ivr_menu_exit_data' => '*991001 XML local.example.com']);
        $this->assertSame(0, DB::table('flag_overrides')->count());

        $dialplan = DB::table('v_dialplans')->first();
        $this->assertSame([self::DOMAIN, 'local.example.com', '9150', self::ACTOR], [$dialplan->domain_uuid, $dialplan->dialplan_context, $dialplan->dialplan_number, $dialplan->insert_user]);
        $this->assertDatabaseHas('v_ivr_menus', ['ivr_menu_uuid' => $uuid, 'dialplan_uuid' => $dialplan->dialplan_uuid]);
        $this->assertStringContainsString('<action application="ivr" data="'.$uuid.'"/>', $dialplan->dialplan_xml);
    }

    public function test_update_keeps_what_is_omitted_and_refreshes_the_dialplan_and_cache(): void
    {
        $uuid = $this->create(['ivr_menu_greet_long' => 'ours.wav', 'ivr_menu_pin_number' => '4821']);
        $files = array_map(fn ($name) => $this->cacheDirectory.'/'.$name, ['dialplan.local.example.com', 'configuration.ivr.conf.'.$uuid, 'dialplan.foreign.example.com']);
        array_map(fn ($file) => file_put_contents($file, 'cached'), $files);

        $this->patchJson($this->url($uuid), ['ivr_menu_name' => 'Renamed & Co', 'ivr_menu_timeout' => 2.5, 'repeat_prompt' => 2])->assertOk()
            ->assertJsonPath('ivr_menu_timeout', 2.5)->assertJsonPath('repeat_prompt', 2)->assertJsonPath('ivr_menu_greet_long', 'ours.wav')
            ->assertJsonPath('ivr_menu_extension', '9150')->assertJsonPath('ivr_menu_pin_set', true)->assertJsonPath('ivr_menu_exit_target', '1001');
        $this->assertDatabaseHas('v_ivr_menus', ['ivr_menu_uuid' => $uuid, 'ivr_menu_timeout' => '2500', 'ivr_menu_max_failures' => '2', 'ivr_menu_max_timeouts' => '2']);
        $this->assertSame(1, DB::table('v_dialplans')->count());
        $this->assertStringContainsString('name="Renamed &amp; Co"', DB::table('v_dialplans')->value('dialplan_xml'));
        $this->assertSame([false, false, true], array_map('file_exists', $files));

        $this->patchJson($this->url($uuid), ['ivr_menu_exit_action' => 'bridges', 'ivr_menu_exit_target' => self::BRIDGE])->assertOk()
            ->assertJsonPath('ivr_menu_exit_action', 'bridges')->assertJsonPath('ivr_menu_exit_target', self::BRIDGE);
        $this->patchJson($this->url($uuid), ['ivr_menu_exit_action' => 'hangup', 'ivr_menu_pin_number' => null])->assertOk()
            ->assertJsonPath('ivr_menu_exit_action', 'hangup')->assertJsonPath('ivr_menu_exit_target', null)->assertJsonPath('ivr_menu_pin_set', false);
        $this->patchJson($this->url($uuid), ['ivr_menu_exit_action' => null])->assertOk()->assertJsonPath('ivr_menu_exit_action', null);
    }

    public static function badInput(): array
    {
        return [
            'extension pattern' => ['ivr_menu_extension', '.*'],
            'extension with line break' => ['ivr_menu_extension', "91\n53"],
            'number of an extension' => ['ivr_menu_extension', '1001'],
            'emergency number' => ['ivr_menu_extension', '911'],
            'empty name' => ['ivr_menu_name', ''],
            'variable in name' => ['ivr_menu_name', '${system(id)}'],
            'variable in prefix' => ['ivr_menu_cid_prefix', '${system(id)}'],
            'global variable in prefix' => ['ivr_menu_cid_prefix', '$${password}'],
            'line break in prefix' => ['ivr_menu_cid_prefix', "a\nb"],
            'greeting path' => ['ivr_menu_greet_long', '../../foreign.example.com/theirs.wav'],
            'greeting of another domain' => ['ivr_menu_greet_long', 'theirs.wav'],
            'greeting text to speech' => ['ivr_menu_greet_long', 'say:hello'],
            'sound of another domain' => ['ivr_menu_invalid_sound', 'theirs.wav'],
            'sound shell stream' => ['ivr_menu_exit_sound', 'shell_stream://id'],
            'ringback shell stream' => ['ivr_menu_ringback', 'shell_stream://id'],
            'ringback function' => ['ivr_menu_ringback', '${system(id)}'],
            'pin' => ['ivr_menu_pin_number', '12a4'],
            'timeout' => ['ivr_menu_timeout', 0],
            'repeat' => ['repeat_prompt', 99],
            'digit length' => ['ivr_menu_digit_len', 0],
            'direct dial' => ['ivr_menu_direct_dial', 'maybe'],
            'extension of another domain' => ['ivr_menu_exit_target', '7777'],
            'missing target' => ['ivr_menu_exit_target', null],
            'nested target' => ['ivr_menu_exit_target', ['1001']],
            'unknown action' => ['ivr_menu_exit_action', 'system'],
        ];
    }

    /** @dataProvider badInput */
    public function test_unsafe_input_is_rejected_on_create_and_update(string $field, mixed $value): void
    {
        $this->postJson($this->url(), [$field => $value] + $this->body())
            ->assertStatus(400)->assertJsonPath('error.code', 'invalid_parameter')->assertJsonPath('error.param', $field);
        $this->assertSame([1, 0], [DB::table('v_ivr_menus')->count(), DB::table('v_dialplans')->count()]);

        $uuid = $this->create();
        $before = DB::table('v_ivr_menus')->where('ivr_menu_uuid', $uuid)->first();
        $this->patchJson($this->url($uuid), [$field => $value] + ($field === 'ivr_menu_exit_target' ? ['ivr_menu_exit_action' => 'extensions'] : []))
            ->assertStatus(400)->assertJsonPath('error.param', $field);
        $this->assertEquals($before, DB::table('v_ivr_menus')->where('ivr_menu_uuid', $uuid)->first());
    }

    public static function badKeys(): array
    {
        return [
            'xml in digits' => ['ivr_menu_option_digits', '1"/><x a="'],
            'pattern in digits' => ['ivr_menu_option_digits', '/^.*$/'],
            'long digits' => ['ivr_menu_option_digits', '123456789012'],
            'empty digits' => ['ivr_menu_option_digits', ''],
            'extension of another domain' => ['ivr_menu_option_target', '7777'],
            'missing target' => ['ivr_menu_option_target', null],
            'raw application' => ['ivr_menu_option_action', 'menu-exec-app'],
            'empty action' => ['ivr_menu_option_action', null],
            'variable in description' => ['ivr_menu_option_description', '${system(id)}'],
            'enabled' => ['ivr_menu_option_enabled', 'maybe'],
        ];
    }

    /** @dataProvider badKeys */
    public function test_unsafe_keys_are_rejected_on_create_and_update(string $field, mixed $value): void
    {
        $url = $this->url($this->create().'/keys');
        $this->postJson($url, [$field => $value] + $this->key())->assertStatus(400)->assertJsonPath('error.param', $field);
        $this->assertSame(1, DB::table('v_ivr_menu_options')->count());

        $uuid = $this->postJson($url, $this->key())->assertCreated()->json('ivr_menu_option_uuid');
        $before = DB::table('v_ivr_menu_options')->where('ivr_menu_option_uuid', $uuid)->first();
        $this->patchJson("$url/$uuid", [$field => $value] + ($field === 'ivr_menu_option_target' ? ['ivr_menu_option_action' => 'extensions'] : []))
            ->assertStatus(400)->assertJsonPath('error.param', $field);
        $this->assertEquals($before, DB::table('v_ivr_menu_options')->where('ivr_menu_option_uuid', $uuid)->first());
    }

    public function test_keys_can_be_managed_and_ignore_raw_actions(): void
    {
        $ivr = $this->create();
        $url = $this->url("$ivr/keys");
        $cache = $this->cacheDirectory.'/configuration.ivr.conf.'.$ivr;
        file_put_contents($cache, 'cached');
        $response = $this->postJson($url, $this->key() + ['ivr_menu_option_param' => 'system id', 'domain_uuid' => self::FOREIGN, 'ivr_menu_uuid' => self::FOREIGN_IVR])
            ->assertCreated()->assertJsonPath('ivr_menu_uuid', $ivr)->assertJsonPath('ivr_menu_option_action', 'extensions')
            ->assertJsonPath('ivr_menu_option_target', '1001')->assertJsonPath('ivr_menu_option_enabled', true);
        $uuid = $response->json('ivr_menu_option_uuid');
        $response->assertHeader('Location', "$url/$uuid");
        $this->assertDatabaseHas('v_ivr_menu_options', ['ivr_menu_option_uuid' => $uuid, 'domain_uuid' => self::DOMAIN, 'ivr_menu_option_action' => 'menu-exec-app', 'ivr_menu_option_param' => 'transfer 1001 XML local.example.com']);
        $this->assertFileDoesNotExist($cache);

        $this->postJson($url, $this->key())->assertStatus(400)->assertJsonPath('error.param', 'ivr_menu_option_digits');
        $this->postJson($url, ['ivr_menu_option_digits' => '10'] + $this->key())->assertCreated();
        $this->postJson($url, ['ivr_menu_option_digits' => '2', 'ivr_menu_option_action' => 'hangup'])->assertCreated()->assertJsonPath('ivr_menu_option_action', 'hangup')->assertJsonPath('ivr_menu_option_target', null);
        $this->patchJson("$url/$uuid", ['ivr_menu_option_digits' => '1', 'ivr_menu_option_enabled' => false])->assertOk()
            ->assertJsonPath('ivr_menu_option_enabled', false)->assertJsonPath('ivr_menu_option_target', '1001');
        $this->patchJson("$url/$uuid", ['ivr_menu_option_action' => 'recordings', 'ivr_menu_option_target' => 'ours.wav'])->assertOk()->assertJsonPath('ivr_menu_option_target', 'ours.wav');
        $this->getJson("$url/$uuid")->assertOk()->assertJsonPath('ivr_menu_option_action', 'recordings');

        $keys = $this->getJson($this->url($ivr))->assertOk()->json('keys');
        $this->assertSame(['1', '2', '10'], array_column($keys, 'ivr_menu_option_digits'));
        $page = $this->getJson("$url?limit=2")->assertOk()->assertJsonPath('has_more', true)->assertJsonCount(2, 'data');
        $this->getJson("$url?limit=2&starting_after=".$page->json('data.1.ivr_menu_option_uuid'))->assertOk()->assertJsonPath('has_more', false)->assertJsonCount(1, 'data');

        $this->deleteJson("$url/$uuid")->assertOk()->assertExactJson(['uuid' => $uuid, 'object' => 'virtual_receptionist_key', 'deleted' => true]);
        $this->assertDatabaseMissing('v_ivr_menu_options', ['ivr_menu_option_uuid' => $uuid]);
    }

    public function test_the_domain_limit_applies(): void
    {
        DB::table('v_domain_settings')->insert(['domain_uuid' => self::DOMAIN, 'domain_setting_category' => 'limit', 'domain_setting_subcategory' => 'ivr_menus', 'domain_setting_enabled' => 'true', 'domain_setting_value' => '1']);
        $this->create();
        $this->postJson($this->url(), ['ivr_menu_extension' => '9151'] + $this->body())->assertStatus(400)->assertJsonPath('error.param', 'ivr_menus');
        $this->assertSame(1, DB::table('v_ivr_menus')->where('domain_uuid', self::DOMAIN)->count());
    }

    public function test_list_is_scoped_and_uses_the_cursor(): void
    {
        $this->create();
        $this->create(['ivr_menu_extension' => '9151']);
        $page = $this->getJson($this->url().'?limit=1')->assertOk()->assertJsonPath('has_more', true)->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.keys');
        $next = $this->getJson($this->url().'?limit=1&starting_after='.$page->json('data.0.ivr_menu_uuid'))->assertOk()->assertJsonPath('has_more', false)->assertJsonCount(1, 'data');
        $this->assertNotContains(self::FOREIGN_IVR, [$page->json('data.0.ivr_menu_uuid'), $next->json('data.0.ivr_menu_uuid')]);
        $this->getJson($this->url().'?starting_after=nope')->assertStatus(400)->assertJsonPath('error.param', 'starting_after');
    }

    public function test_delete_removes_keys_dialplan_and_flag_overrides(): void
    {
        $uuid = $this->create();
        $this->postJson($this->url("$uuid/keys"), $this->key())->assertCreated();
        foreach ([[self::DOMAIN, $uuid], [self::FOREIGN, self::FOREIGN_IVR]] as [$domain, $owner]) {
            DB::table('flag_overrides')->insert(['domain_uuid' => $domain, 'owner_type' => \App\Models\FlagOverride::OWNER_IVR_MENU, 'owner_uuid' => $owner]);
        }
        $this->deleteJson($this->url($uuid))->assertOk()->assertExactJson(['uuid' => $uuid, 'object' => 'virtual_receptionist', 'deleted' => true]);
        $this->assertSame([1, 1, 0, 1], array_map(fn ($table) => DB::table($table)->count(), ['v_ivr_menus', 'v_ivr_menu_options', 'v_dialplans', 'flag_overrides']));
    }

    public function test_api_and_web_write_the_same_dialplan(): void
    {
        $uuid = $this->create(['ivr_menu_cid_prefix' => 'Main']);
        $api = DB::table('v_dialplans')->value('dialplan_xml');
        session(['domain_uuid' => self::DOMAIN, 'domain_name' => 'local.example.com', 'user_uuid' => self::ACTOR]);
        $controller = app(VirtualReceptionistController::class);
        (new \ReflectionMethod($controller, 'generateDialPlanXML'))->invoke($controller, IvrMenus::findOrFail($uuid));
        $this->assertSame($api, DB::table('v_dialplans')->value('dialplan_xml'));
        $this->assertSame(1, DB::table('v_dialplans')->count());
    }

    private function body(): array
    {
        return ['ivr_menu_name' => 'Main Menu', 'ivr_menu_extension' => '9150', 'ivr_menu_exit_action' => 'voicemails', 'ivr_menu_exit_target' => '1001'];
    }

    private function key(): array
    {
        return ['ivr_menu_option_digits' => '1', 'ivr_menu_option_action' => 'extensions', 'ivr_menu_option_target' => '1001', 'ivr_menu_option_description' => 'Sales'];
    }

    private function create(array $fields = []): string
    {
        return $this->postJson($this->url(), $fields + $this->body())->assertCreated()->json('ivr_menu_uuid');
    }

    private function setCache(?string $type, ?string $location): void
    {
        foreach (['cacheType' => $type, 'cacheLocation' => $location] as $property => $value) {
            (new \ReflectionProperty(FusionCache::class, $property))->setValue(null, $value);
        }
    }

    private function url(string $path = ''): string
    {
        return rtrim('/api/v1/domains/'.self::DOMAIN.'/virtual-receptionists/'.$path, '/');
    }
}
