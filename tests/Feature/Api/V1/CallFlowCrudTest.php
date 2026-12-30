<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use App\Services\CallFlowService;
use App\Services\FreeswitchEslService;
use Illuminate\Cache\RateLimiter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CallFlowCrudTest extends TestCase
{
    private const DOMAIN = '11111111-1111-4111-8111-111111111111';
    private const FOREIGN = '22222222-2222-4222-8222-222222222222';
    private const ACTOR = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
    private const ROLE = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
    private const FOREIGN_FLOW = '10000000-0000-4000-8000-000000000009';

    private array $commands = [];

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('database.connections.call_flow_test', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        config()->set('database.default', 'call_flow_test');
        config()->set('cache.default', 'array');
        DB::purge('call_flow_test');
        Log::spy()->shouldReceive('channel')->andReturnSelf();
        $limiter = new RateLimiter(Cache::store('array'));
        $limiter->for('api', app(RateLimiter::class)->limiter('api'));
        $this->app->instance(RateLimiter::class, $limiter);
        Storage::fake('sounds')->put('en/us/callie/ivr/8000/ivr-night_mode.wav', 'x');

        $freeSwitch = \Mockery::mock(FreeswitchEslService::class);
        $freeSwitch->shouldReceive('executeCommand')->andReturnUsing(function (string $command) {
            $this->commands[] = $command;
        });
        $this->app->instance(FreeswitchEslService::class, $freeSwitch);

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
            'v_vars' => ['var_name', 'var_value'],
            'v_call_flows' => ['call_flow_uuid', 'domain_uuid', 'dialplan_uuid', 'call_flow_name', 'call_flow_extension', 'call_flow_feature_code', 'call_flow_context', 'call_flow_status', 'call_flow_pin_number', 'call_flow_label', 'call_flow_sound', 'call_flow_app', 'call_flow_data', 'call_flow_alternate_label', 'call_flow_alternate_sound', 'call_flow_alternate_app', 'call_flow_alternate_data', 'call_flow_enabled', 'call_flow_group', 'call_flow_description'],
            'v_dialplans' => ['dialplan_uuid', 'domain_uuid', 'app_uuid', 'dialplan_context', 'dialplan_name', 'dialplan_number', 'dialplan_destination', 'dialplan_continue', 'dialplan_enabled', 'dialplan_order', 'dialplan_xml', 'dialplan_description', 'insert_date', 'insert_user', 'update_date', 'update_user'],
            'v_dialplan_details' => ['dialplan_detail_uuid', 'dialplan_uuid', 'domain_uuid'],
            'v_extensions' => ['extension_uuid', 'domain_uuid', 'extension', 'effective_caller_id_name', 'directory_first_name', 'directory_last_name'],
            'extension_advanced_settings' => ['uuid', 'extension_uuid', 'suspended'],
            'v_voicemails' => ['voicemail_uuid', 'domain_uuid', 'voicemail_id', 'voicemail_description'],
            'v_recordings' => ['recording_uuid', 'domain_uuid', 'recording_name', 'recording_filename'],
            'v_ring_groups' => ['ring_group_uuid', 'domain_uuid', 'ring_group_extension'],
            'v_call_center_queues' => ['call_center_queue_uuid', 'domain_uuid', 'queue_extension'],
            'v_fax' => ['fax_uuid', 'domain_uuid', 'fax_extension'],
            'v_ivr_menus' => ['ivr_menu_uuid', 'domain_uuid', 'ivr_menu_extension'],
            'v_conference_centers' => ['conference_center_uuid', 'domain_uuid', 'conference_center_extension'],
            'v_conferences' => ['conference_uuid', 'domain_uuid', 'conference_extension'],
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
        DB::table('v_groups')->insert(['group_uuid' => self::ROLE, 'group_name' => 'admin', 'group_level' => 50]);
        DB::table('v_user_groups')->insert(['user_uuid' => self::ACTOR, 'domain_uuid' => self::DOMAIN, 'group_uuid' => self::ROLE]);
        DB::table('v_extensions')->insert([
            ['extension_uuid' => '20000000-0000-4000-8000-000000000001', 'domain_uuid' => self::DOMAIN, 'extension' => '1001'],
            ['extension_uuid' => '20000000-0000-4000-8000-000000000002', 'domain_uuid' => self::FOREIGN, 'extension' => '7777'],
        ]);
        DB::table('v_voicemails')->insert(['voicemail_uuid' => '20000000-0000-4000-8000-000000000003', 'domain_uuid' => self::DOMAIN, 'voicemail_id' => '1001']);
        DB::table('v_recordings')->insert([
            ['recording_uuid' => '20000000-0000-4000-8000-000000000004', 'domain_uuid' => self::DOMAIN, 'recording_name' => 'Ours', 'recording_filename' => 'ours.wav'],
            ['recording_uuid' => '20000000-0000-4000-8000-000000000005', 'domain_uuid' => self::FOREIGN, 'recording_name' => 'Theirs', 'recording_filename' => 'theirs.wav'],
        ]);
        DB::table('v_call_flows')->insert(['call_flow_uuid' => self::FOREIGN_FLOW, 'domain_uuid' => self::FOREIGN, 'dialplan_uuid' => '30000000-0000-4000-8000-000000000009', 'call_flow_name' => 'Foreign', 'call_flow_extension' => '9250', 'call_flow_context' => 'foreign.example.com', 'call_flow_status' => 'false', 'call_flow_group' => 'Reception', 'call_flow_enabled' => 'true']);

        foreach (['call_flow_view', 'call_flow_add', 'call_flow_edit', 'call_flow_delete'] as $permission) {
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
        DB::disconnect('call_flow_test');
        parent::tearDown();
    }

    public static function routes(): array
    {
        return [['GET', '', 'call_flow_view'], ['POST', '', 'call_flow_add'], ['GET', self::FOREIGN_FLOW, 'call_flow_view'],
            ['PATCH', self::FOREIGN_FLOW, 'call_flow_edit'], ['DELETE', self::FOREIGN_FLOW, 'call_flow_delete']];
    }

    /** @dataProvider routes */
    public function test_routes_need_domain_access_and_their_permission(string $method, string $uuid, string $permission): void
    {
        $this->json($method, str_replace(self::DOMAIN, self::FOREIGN, $this->url($uuid)), $this->body())->assertForbidden();
        if ($uuid !== '') {
            $this->json($method, $this->url($uuid), $method === 'PATCH' ? ['call_flow_status' => true] : [])
                ->assertNotFound()->assertJsonPath('error.param', 'call_flow_uuid');
            $this->json($method, $this->url('nope'))->assertStatus(400)->assertJsonPath('error.param', 'call_flow_uuid');
        }
        DB::table('v_group_permissions')->where('permission_name', $permission)->delete();
        Cache::flush(); // permissions are cached between requests
        $this->json($method, $this->url($uuid))->assertForbidden()->assertJsonPath('error.permission', $permission);
        $this->assertDatabaseHas('v_call_flows', ['call_flow_uuid' => self::FOREIGN_FLOW, 'call_flow_status' => 'false']);
    }

    public function test_create_uses_the_route_domain_and_writes_the_dialplan(): void
    {
        $response = $this->postJson($this->url(), $this->body() + [
            'domain_uuid' => self::FOREIGN, 'call_flow_context' => 'foreign.example.com', 'call_flow_app' => 'system', 'call_flow_data' => 'id',
            'call_flow_destination' => 'system:id', 'call_flow_pin_number' => '4821', 'call_flow_sound' => 'ours.wav',
        ])->assertCreated()->assertJsonPath('domain_uuid', self::DOMAIN)->assertJsonPath('call_flow_status', true)
            ->assertJsonPath('call_flow_action', 'extensions')->assertJsonPath('call_flow_target', '1001')
            ->assertJsonPath('call_flow_alternate_action', 'voicemails')->assertJsonPath('call_flow_alternate_target', '1001')
            ->assertJsonPath('call_flow_pin_set', true)->assertJsonMissingPath('call_flow_pin_number');
        $this->assertStringNotContainsString('4821', $response->getContent());
        $uuid = $response->json('call_flow_uuid');
        $response->assertHeader('Location', $this->url($uuid));
        $this->assertDatabaseHas('v_call_flows', ['call_flow_uuid' => $uuid, 'domain_uuid' => self::DOMAIN, 'call_flow_context' => 'local.example.com', 'call_flow_app' => 'transfer', 'call_flow_data' => '1001 XML local.example.com', 'call_flow_alternate_data' => '*991001 XML local.example.com']);

        $dialplan = DB::table('v_dialplans')->first();
        $this->assertSame([self::DOMAIN, 'local.example.com', '9250'], [$dialplan->domain_uuid, $dialplan->dialplan_context, $dialplan->dialplan_number]);
        $this->assertStringContainsString("call_flow_uuid={$uuid}", $dialplan->dialplan_xml);
        $this->assertTrue((new \DOMDocument())->loadXML($dialplan->dialplan_xml));
        $this->assertContains("bgapi luarun lua/flow_notify.lua '9250' 'local.example.com' 'true'", $this->commands);
    }

    public function test_status_switches_on_its_own_and_releases_only_its_group_in_this_domain(): void
    {
        $first = $this->create(['call_flow_group' => 'Reception', 'call_flow_status' => false]);
        $second = $this->create(['call_flow_extension' => '9251', 'call_flow_feature_code' => null, 'call_flow_group' => 'Reception']);
        $other = $this->create(['call_flow_extension' => '9252', 'call_flow_feature_code' => null, 'call_flow_group' => 'Sales', 'call_flow_status' => false]);
        $this->commands = [];

        $this->patchJson($this->url($second), ['call_flow_status' => false])->assertOk()->assertJsonPath('call_flow_status', false)
            ->assertJsonPath('call_flow_name', 'Night Mode')->assertJsonPath('call_flow_target', '1001');
        $this->getJson($this->url($first))->assertOk()->assertJsonPath('call_flow_status', true);
        $this->getJson($this->url($other))->assertOk()->assertJsonPath('call_flow_status', false);
        $this->assertDatabaseHas('v_call_flows', ['call_flow_uuid' => self::FOREIGN_FLOW, 'call_flow_status' => 'false']);
        $this->assertSame([
            "bgapi luarun lua/flow_notify.lua '9250' 'local.example.com' 'true'",
            "bgapi luarun lua/flow_notify.lua '9251' 'local.example.com' 'false'",
        ], $this->commands);

        $this->commands = [];
        $this->patchJson($this->url($second), ['call_flow_description' => 'No light change'])->assertOk()->assertJsonPath('call_flow_status', false);
        $this->assertSame([], $this->commands);
    }

    public function test_update_keeps_what_is_omitted_and_can_clear_the_alternate_route(): void
    {
        $uuid = $this->create(['call_flow_pin_number' => '4821']);
        $this->patchJson($this->url($uuid), ['call_flow_name' => 'Renamed'])->assertOk()->assertJsonPath('call_flow_pin_set', true)
            ->assertJsonPath('call_flow_alternate_action', 'voicemails')->assertJsonPath('call_flow_extension', '9250');
        $this->assertDatabaseHas('v_dialplans', ['dialplan_name' => 'Renamed']);
        $this->patchJson($this->url($uuid), ['call_flow_action' => 'recordings', 'call_flow_target' => 'ours.wav', 'call_flow_alternate_action' => null, 'call_flow_pin_number' => null])
            ->assertOk()->assertJsonPath('call_flow_action', 'recordings')->assertJsonPath('call_flow_target', 'ours.wav')
            ->assertJsonPath('call_flow_alternate_action', null)->assertJsonPath('call_flow_alternate_target', null)->assertJsonPath('call_flow_pin_set', false);
        $this->patchJson($this->url($uuid), ['call_flow_action' => 'hangup'])->assertOk()->assertJsonPath('call_flow_action', 'hangup')->assertJsonPath('call_flow_target', null);
        $this->assertDatabaseHas('v_call_flows', ['call_flow_uuid' => $uuid, 'call_flow_app' => 'hangup', 'call_flow_data' => 'NORMAL_CLEARING']);
        // The alternate route is now empty, so callers would be dropped.
        $this->patchJson($this->url($uuid), ['call_flow_status' => false])->assertStatus(400)->assertJsonPath('error.param', 'call_flow_alternate_action');
        $this->assertDatabaseHas('v_call_flows', ['call_flow_uuid' => $uuid, 'call_flow_status' => 'true']);
    }

    public static function badInput(): array
    {
        return [
            'extension that matches everything' => ['call_flow_extension', '.*'],
            'extension with alternation' => ['call_flow_extension', '9250|1001'],
            'extension with line break' => ['call_flow_extension', "92\n53"],
            'number of an extension' => ['call_flow_extension', '1001'],
            'emergency number' => ['call_flow_extension', '911'],
            'feature code pattern' => ['call_flow_feature_code', '\d+'],
            'feature code of an extension' => ['call_flow_feature_code', '1001'],
            'feature code same as extension' => ['call_flow_feature_code', '9260'],
            'pin' => ['call_flow_pin_number', '12a4'],
            'variable in name' => ['call_flow_name', '${system(id)}'],
            'line break in label' => ['call_flow_label', "Open\nuuid_kill all"],
            'line break in group' => ['call_flow_group', "a\rb"],
            'sound path' => ['call_flow_sound', '../../foreign.example.com/theirs.wav'],
            'sound of another domain' => ['call_flow_sound', 'theirs.wav'],
            'extension of another domain' => ['call_flow_target', '7777'],
            'missing target' => ['call_flow_target', null],
            'nested target' => ['call_flow_target', ['1001']],
            'unknown action' => ['call_flow_action', 'system'],
            'status text' => ['call_flow_status', 'maybe'],
            'empty name' => ['call_flow_name', ''],
        ];
    }

    /** @dataProvider badInput */
    public function test_unsafe_input_is_rejected_on_create_and_update(string $field, mixed $value): void
    {
        $this->postJson($this->url(), [$field => $value, 'call_flow_extension' => $field === 'call_flow_extension' ? $value : '9260'] + $this->body())
            ->assertStatus(400)->assertJsonPath('error.code', 'invalid_parameter')->assertJsonPath('error.param', $field);
        $this->assertSame(1, DB::table('v_call_flows')->count());

        $uuid = $this->create(['call_flow_extension' => '9260']);
        $before = DB::table('v_call_flows')->where('call_flow_uuid', $uuid)->first();
        $this->patchJson($this->url($uuid), [$field => $value] + ($field === 'call_flow_target' ? ['call_flow_action' => 'extensions'] : []))
            ->assertStatus(400)->assertJsonPath('error.param', $field);
        $this->assertEquals($before, DB::table('v_call_flows')->where('call_flow_uuid', $uuid)->first());
    }

    public function test_installed_sounds_are_accepted_and_codes_cannot_be_reused(): void
    {
        $uuid = $this->create(['call_flow_sound' => 'ivr/ivr-night_mode.wav']);
        $this->postJson($this->url(), ['call_flow_extension' => '9251'] + $this->body())->assertStatus(400)->assertJsonPath('error.param', 'call_flow_feature_code');
        $this->patchJson($this->url($uuid), ['call_flow_extension' => '9250', 'call_flow_feature_code' => '*9250'])->assertOk();
    }

    public function test_list_is_scoped_and_uses_the_cursor(): void
    {
        $this->create();
        $this->create(['call_flow_extension' => '9251', 'call_flow_feature_code' => null]);
        $page = $this->getJson($this->url().'?limit=1')->assertOk()->assertJsonPath('has_more', true)->assertJsonCount(1, 'data');
        $next = $this->getJson($this->url().'?limit=1&starting_after='.$page->json('data.0.call_flow_uuid'))->assertOk()->assertJsonPath('has_more', false)->assertJsonCount(1, 'data');
        $this->assertNotContains(self::FOREIGN_FLOW, [$page->json('data.0.call_flow_uuid'), $next->json('data.0.call_flow_uuid')]);
        $this->getJson($this->url().'?starting_after=nope')->assertStatus(400)->assertJsonPath('error.param', 'starting_after');
    }

    public function test_delete_removes_the_dialplan(): void
    {
        $uuid = $this->create();
        $dialplan = DB::table('v_dialplans')->value('dialplan_uuid');
        DB::table('v_dialplan_details')->insert(['dialplan_detail_uuid' => 'd', 'dialplan_uuid' => $dialplan, 'domain_uuid' => self::DOMAIN]);
        $this->deleteJson($this->url($uuid))->assertOk()->assertExactJson(['uuid' => $uuid, 'object' => 'call_flow', 'deleted' => true]);
        $this->assertSame([0, 0, 1], [DB::table('v_dialplans')->count(), DB::table('v_dialplan_details')->count(), DB::table('v_call_flows')->count()]);
        $this->assertContains('bgapi reloadxml', $this->commands);
    }

    public function test_api_and_web_store_the_same_destinations(): void
    {
        $uuid = $this->create();
        $row = DB::table('v_call_flows')->where('call_flow_uuid', $uuid)->first();
        $web = app(CallFlowService::class)->buildSaveData(['call_flow_action' => 'extensions', 'call_flow_target' => ['extension' => '1001'], 'call_flow_alternate_action' => 'voicemails', 'call_flow_alternate_target' => ['extension' => '1001']], null, 'local.example.com');
        foreach (['call_flow_app', 'call_flow_data', 'call_flow_alternate_app', 'call_flow_alternate_data', 'call_flow_context'] as $column) {
            $this->assertSame($web[$column], $row->$column);
        }
    }

    private function body(): array
    {
        return ['call_flow_name' => 'Night Mode', 'call_flow_extension' => '9250', 'call_flow_feature_code' => '*9250',
            'call_flow_action' => 'extensions', 'call_flow_target' => '1001', 'call_flow_alternate_action' => 'voicemails', 'call_flow_alternate_target' => '1001'];
    }

    private function create(array $fields = []): string
    {
        return $this->postJson($this->url(), $fields + $this->body())->assertCreated()->json('call_flow_uuid');
    }

    private function url(string $uuid = ''): string
    {
        return rtrim('/api/v1/domains/'.self::DOMAIN.'/call-flows/'.$uuid, '/');
    }
}
