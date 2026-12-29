<?php

namespace Tests\Feature\Api\V1;

use App\Jobs\FireFollowMePresenceJob;
use App\Models\User;
use Illuminate\Cache\RateLimiter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ExtensionForwardingTest extends TestCase
{
    private const DOMAIN = '11111111-1111-4111-8111-111111111111';
    private const FOREIGN = '22222222-2222-4222-8222-222222222222';
    private const ACTOR = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
    private const ROLE = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
    private const EXTENSION = '10000000-0000-4000-8000-000000000001';
    private const FOREIGN_EXTENSION = '10000000-0000-4000-8000-000000000003';
    private const FOREIGN_FOLLOW_ME = '30000000-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('database.connections.forwarding_test', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        config()->set('database.default', 'forwarding_test');
        config()->set('cache.default', 'array');
        config()->set('data.structure_caching.cache.store', 'array');
        config()->set('activitylog.enabled', false);
        DB::purge('forwarding_test');
        Log::spy()->shouldReceive('channel')->andReturnSelf();
        $limiter = new RateLimiter(Cache::store('array'));
        $limiter->for('api', app(RateLimiter::class)->limiter('api'));
        $this->app->instance(RateLimiter::class, $limiter);
        Queue::fake();
        Event::fake([\App\Events\ExtensionUpdated::class]);

        $forwarding = [];
        foreach (['forward_all', 'forward_busy', 'forward_no_answer', 'forward_user_not_registered'] as $type) {
            array_push($forwarding, "{$type}_enabled", "{$type}_destination");
        }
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
            'v_extensions' => ['extension_uuid', 'domain_uuid', 'extension', 'number_alias', 'password', 'enabled', 'effective_caller_id_name', 'effective_caller_id_number', 'outbound_caller_id_number', 'emergency_caller_id_number', 'directory_first_name', 'directory_last_name', 'directory_visible', 'directory_exten_visible', 'do_not_disturb', 'user_record', 'description', 'user_context', 'follow_me_uuid', 'follow_me_enabled', 'update_date', 'update_user', ...$forwarding],
            'extension_advanced_settings' => ['uuid', 'extension_uuid', 'suspended'],
            'mobile_app_users' => ['mobile_app_user_uuid', 'extension_uuid', 'domain_uuid', 'provider', 'org_id', 'conn_id', 'user_id', 'status', 'exclude_from_stale_report'],
            'v_voicemails' => ['voicemail_uuid', 'domain_uuid', 'voicemail_id', 'voicemail_mail_to', 'voicemail_enabled'],
            'v_ring_groups' => ['ring_group_uuid', 'domain_uuid', 'ring_group_extension', 'ring_group_name', 'ring_group_enabled'],
            'v_dialplans' => ['dialplan_uuid', 'domain_uuid', 'app_uuid', 'dialplan_context', 'dialplan_name', 'dialplan_number', 'dialplan_destination', 'dialplan_enabled', 'dialplan_order', 'dialplan_xml'],
            'v_follow_me' => ['follow_me_uuid', 'domain_uuid', 'follow_me_enabled', 'insert_date', 'insert_user'],
            'v_follow_me_destinations' => ['follow_me_destination_uuid', 'follow_me_uuid', 'domain_uuid', 'follow_me_destination', 'follow_me_delay', 'follow_me_timeout', 'follow_me_prompt', 'follow_me_order', 'insert_date', 'insert_user'],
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
        foreach ([[self::EXTENSION, self::DOMAIN, '1001'], ['10000000-0000-4000-8000-000000000002', self::DOMAIN, '1002'],
            [self::FOREIGN_EXTENSION, self::FOREIGN, '1001'], ['10000000-0000-4000-8000-000000000004', self::FOREIGN, '7777']] as [$uuid, $domain, $number]) {
            DB::table('v_extensions')->insert(['extension_uuid' => $uuid, 'domain_uuid' => $domain, 'extension' => $number, 'enabled' => 'true', 'user_context' => $domain === self::DOMAIN ? 'local.example.com' : 'foreign.example.com']);
        }
        DB::table('v_voicemails')->insert(['voicemail_uuid' => '20000000-0000-4000-8000-000000000001', 'domain_uuid' => self::DOMAIN, 'voicemail_id' => '1002', 'voicemail_enabled' => 'true']);
        DB::table('v_ring_groups')->insert([
            ['ring_group_uuid' => '20000000-0000-4000-8000-000000000002', 'domain_uuid' => self::DOMAIN, 'ring_group_extension' => '9000', 'ring_group_name' => 'Sales', 'ring_group_enabled' => 'true'],
            ['ring_group_uuid' => '20000000-0000-4000-8000-000000000003', 'domain_uuid' => self::FOREIGN, 'ring_group_extension' => '9001', 'ring_group_name' => 'Other', 'ring_group_enabled' => 'true'],
        ]);
        DB::table('v_dialplans')->insert(['dialplan_uuid' => '20000000-0000-4000-8000-000000000004', 'domain_uuid' => self::DOMAIN, 'dialplan_context' => 'local.example.com', 'dialplan_name' => 'Sales', 'dialplan_number' => '9000', 'dialplan_enabled' => 'true', 'dialplan_order' => '101', 'dialplan_xml' => '<action application="set" data="ring_group_uuid=20000000-0000-4000-8000-000000000002"/>']);

        $this->grant('extension_view', 'extension_edit', 'extension_forward_all', 'extension_forward_busy', 'extension_forward_no_answer', 'extension_forward_not_registered', 'extension_call_sequence');
        Sanctum::actingAs((new User())->forceFill(['user_uuid' => self::ACTOR, 'domain_uuid' => self::DOMAIN]));
        $this->withToken('test-token');
        // A different domain in the web session must never affect an API request.
        session(['domain_uuid' => self::FOREIGN, 'domain_name' => 'foreign.example.com', 'user_uuid' => 'session-user']);

        $router = app('router');
        $router->setRoutes(new RouteCollection());
        $router->prefix('api/v1')->middleware('api')->group(base_path('routes/api_v1.php'));
    }

    protected function tearDown(): void
    {
        DB::disconnect('forwarding_test');
        parent::tearDown();
    }

    public function test_forwarding_is_saved_and_read_back_for_every_type(): void
    {
        $response = $this->patchJson($this->url(), [
            'forward_all' => ['enabled' => true, 'action' => 'extensions', 'target' => '1002'],
            'forward_busy' => ['enabled' => true, 'action' => 'voicemails', 'target' => '1002'],
            'forward_no_answer' => ['enabled' => true, 'action' => 'ring_groups', 'target' => 9000],
            'forward_user_not_registered' => ['enabled' => true, 'action' => 'external', 'target' => '+64 (21) 555-0123'],
        ])->assertOk()
            ->assertJsonPath('forward_all', ['enabled' => true, 'action' => 'extensions', 'target' => '1002'])
            ->assertJsonPath('forward_busy', ['enabled' => true, 'action' => 'voicemails', 'target' => '1002'])
            ->assertJsonPath('forward_no_answer', ['enabled' => true, 'action' => 'ring_groups', 'target' => '9000'])
            ->assertJsonPath('forward_user_not_registered', ['enabled' => true, 'action' => 'external', 'target' => '+64215550123'])
            ->assertJsonPath('forward_all_enabled', true);

        $this->assertDatabaseHas('v_extensions', ['extension_uuid' => self::EXTENSION, 'forward_all_enabled' => 'true', 'forward_all_destination' => '1002', 'forward_busy_destination' => '*991002', 'forward_no_answer_destination' => '9000', 'forward_user_not_registered_destination' => '+64215550123']);
        $this->assertSame($response->json('forward_busy'), $this->getJson($this->url())->assertOk()->json('forward_busy'));
        $this->assertDatabaseHas('v_extensions', ['extension_uuid' => self::FOREIGN_EXTENSION, 'forward_all_enabled' => null, 'forward_all_destination' => null]);
    }

    public function test_omitted_fields_and_parts_are_unchanged(): void
    {
        $this->patchJson($this->url(), ['forward_all' => ['enabled' => true, 'action' => 'extensions', 'target' => '1002']])->assertOk();
        $this->patchJson($this->url(), ['description' => 'Desk'])->assertOk()->assertJsonPath('forward_all.enabled', true)->assertJsonPath('forward_all.target', '1002');
        $this->patchJson($this->url(), ['forward_all' => ['enabled' => false]])->assertOk()->assertJsonPath('forward_all', ['enabled' => false, 'action' => 'extensions', 'target' => '1002']);
        $this->patchJson($this->url(), ['forward_all' => ['action' => 'external', 'target' => '0215550123']])->assertOk()->assertJsonPath('forward_all', ['enabled' => false, 'action' => 'external', 'target' => '0215550123']);
        $this->patchJson($this->url(), ['forward_all' => ['enabled' => true]])->assertOk()->assertJsonPath('forward_all.enabled', true);
    }

    public static function badForwarding(): array
    {
        return [
            'no stored target' => [['enabled' => true], 'forward_all.target'],
            'empty object' => [[], 'forward_all'],
            'not an object' => ['true', 'forward_all'],
            'unknown key' => [['enabled' => true, 'destination' => '1002'], 'forward_all'],
            'target without action' => [['target' => '1002'], 'forward_all.action'],
            'action without target' => [['action' => 'extensions'], 'forward_all.target'],
            'unknown action' => [['action' => 'bridges', 'target' => '1002'], 'forward_all.action'],
            'hangup is not a forward' => [['action' => 'hangup', 'target' => '1002'], 'forward_all.action'],
            'extension in another domain' => [['action' => 'extensions', 'target' => '7777'], 'forward_all.target'],
            'ring group in another domain' => [['action' => 'ring_groups', 'target' => '9001'], 'forward_all.target'],
            'nested target' => [['action' => 'extensions', 'target' => ['1002']], 'forward_all.target'],
            'nested external' => [['action' => 'external', 'target' => ['1002']], 'forward_all.target'],
            'dial string injection' => [['action' => 'external', 'target' => 'sofia/gateway/x/900'], 'forward_all.target'],
            'variable injection' => [['action' => 'external', 'target' => '${system(id)}'], 'forward_all.target'],
            'second leg injection' => [['action' => 'external', 'target' => '021555,900555'], 'forward_all.target'],
            'line break injection' => [['action' => 'external', 'target' => "021555\nbgapi x"], 'forward_all.target'],
            'feature code' => [['action' => 'external', 'target' => '*98'], 'forward_all.target'],
        ];
    }

    /** @dataProvider badForwarding */
    public function test_unusable_forwarding_is_rejected_and_nothing_is_saved(mixed $value, string $param): void
    {
        $this->patchJson($this->url(), ['description' => 'changed', 'forward_all' => $value])->assertStatus(400)
            ->assertJsonPath('error.code', 'invalid_parameter')->assertJsonPath('error.param', $param);
        $this->assertDatabaseHas('v_extensions', ['extension_uuid' => self::EXTENSION, 'description' => null, 'forward_all_enabled' => null, 'forward_all_destination' => null]);
    }

    public function test_follow_me_is_saved_in_order_for_the_route_domain_and_user(): void
    {
        $body = ['enabled' => true, 'destinations' => [
            ['destination' => '1001', 'delay' => 0, 'timeout' => 20, 'prompt' => false],
            ['destination' => '+64 21 555 0123', 'delay' => 20, 'timeout' => 25, 'prompt' => true],
            ['destination' => 1002],
        ]];
        $this->patchJson($this->url(), ['follow_me' => $body])->assertOk()->assertJsonPath('follow_me_enabled', true)
            ->assertJsonPath('follow_me.destinations', [
                ['destination' => '1001', 'delay' => 0, 'timeout' => 20, 'prompt' => false],
                ['destination' => '+64215550123', 'delay' => 20, 'timeout' => 25, 'prompt' => true],
                ['destination' => '1002', 'delay' => 0, 'timeout' => 30, 'prompt' => false],
            ]);

        $uuid = DB::table('v_extensions')->where('extension_uuid', self::EXTENSION)->value('follow_me_uuid');
        $this->assertDatabaseHas('v_follow_me', ['follow_me_uuid' => $uuid, 'domain_uuid' => self::DOMAIN, 'follow_me_enabled' => 'true', 'insert_user' => self::ACTOR]);
        $this->assertDatabaseHas('v_follow_me_destinations', ['follow_me_uuid' => $uuid, 'domain_uuid' => self::DOMAIN, 'follow_me_destination' => '+64215550123', 'follow_me_prompt' => '1', 'follow_me_order' => 2, 'insert_user' => self::ACTOR]);
        $this->assertSame(0, DB::table('v_follow_me_destinations')->where('domain_uuid', self::FOREIGN)->count());
        Queue::assertPushed(FireFollowMePresenceJob::class, 1);

        // Turning it off keeps the list, and sending a list replaces it without a second parent row.
        $this->patchJson($this->url(), ['follow_me' => ['enabled' => false]])->assertOk()->assertJsonPath('follow_me.enabled', false)->assertJsonCount(3, 'follow_me.destinations');
        $this->assertDatabaseHas('v_follow_me', ['follow_me_uuid' => $uuid, 'follow_me_enabled' => 'false']);
        $this->patchJson($this->url(), ['follow_me' => ['enabled' => true, 'destinations' => [['destination' => '1002']]]])->assertOk()->assertJsonCount(1, 'follow_me.destinations');
        $this->assertSame(1, DB::table('v_follow_me')->count());
        $this->assertSame(1, DB::table('v_follow_me_destinations')->count());
    }

    public static function badFollowMe(): array
    {
        return [
            'nothing to ring' => [['enabled' => true], 'follow_me.destinations'],
            'empty list' => [['enabled' => true, 'destinations' => []], 'follow_me.destinations'],
            'injection' => [['enabled' => true, 'destinations' => [['destination' => '[leg_timeout=1]user/1']]], 'follow_me.destinations.0.destination'],
            'missing number' => [['enabled' => true, 'destinations' => [['delay' => 1]]], 'follow_me.destinations.0.destination'],
            'negative delay' => [['enabled' => true, 'destinations' => [['destination' => '1002', 'delay' => -1]]], 'follow_me.destinations.0.delay'],
            'zero timeout' => [['enabled' => true, 'destinations' => [['destination' => '1002', 'timeout' => 0]]], 'follow_me.destinations.0.timeout'],
            'too many' => [['enabled' => true, 'destinations' => array_fill(0, 21, ['destination' => '1002'])], 'follow_me.destinations'],
            'owner fields' => [['enabled' => true, 'destinations' => [['destination' => '1002', 'domain_uuid' => self::FOREIGN]]], 'follow_me.destinations.0'],
        ];
    }

    /** @dataProvider badFollowMe */
    public function test_unusable_follow_me_is_rejected(array $value, string $param): void
    {
        $this->patchJson($this->url(), ['follow_me' => $value])->assertStatus(400)->assertJsonPath('error.param', $param);
        $this->assertSame(0, DB::table('v_follow_me')->count());
    }

    public function test_a_follow_me_row_from_another_domain_is_never_read_or_changed(): void
    {
        DB::table('v_follow_me')->insert(['follow_me_uuid' => self::FOREIGN_FOLLOW_ME, 'domain_uuid' => self::FOREIGN, 'follow_me_enabled' => 'true']);
        DB::table('v_follow_me_destinations')->insert(['follow_me_destination_uuid' => '30000000-0000-4000-8000-000000000002', 'follow_me_uuid' => self::FOREIGN_FOLLOW_ME, 'domain_uuid' => self::FOREIGN, 'follow_me_destination' => '7777']);
        DB::table('v_extensions')->where('extension_uuid', self::EXTENSION)->update(['follow_me_uuid' => self::FOREIGN_FOLLOW_ME]);

        $this->getJson($this->url())->assertOk()->assertJsonPath('follow_me.destinations', []);
        $this->patchJson($this->url(), ['follow_me' => ['enabled' => true, 'destinations' => [['destination' => '1002']]]])->assertOk();
        $this->assertDatabaseHas('v_follow_me_destinations', ['follow_me_uuid' => self::FOREIGN_FOLLOW_ME, 'follow_me_destination' => '7777']);
        $this->assertNotSame(self::FOREIGN_FOLLOW_ME, DB::table('v_extensions')->where('extension_uuid', self::EXTENSION)->value('follow_me_uuid'));
    }

    public static function permissions(): array
    {
        $forward = ['enabled' => true, 'action' => 'extensions', 'target' => '1002'];

        return [
            ['forward_all', 'extension_forward_all', $forward],
            ['forward_busy', 'extension_forward_busy', $forward],
            ['forward_no_answer', 'extension_forward_no_answer', $forward],
            ['forward_user_not_registered', 'extension_forward_not_registered', $forward],
            ['follow_me', 'extension_call_sequence', ['enabled' => true, 'destinations' => [['destination' => '1002']]]],
        ];
    }

    /** @dataProvider permissions */
    public function test_each_field_needs_its_own_permission(string $field, string $permission, array $value): void
    {
        DB::table('v_group_permissions')->where('permission_name', $permission)->delete();
        $this->patchJson($this->url(), ['description' => 'changed', $field => $value])->assertForbidden()
            ->assertJsonPath('error.code', 'forbidden_permission')->assertJsonPath('error.param', $field);
        $this->assertDatabaseHas('v_extensions', ['extension_uuid' => self::EXTENSION, 'description' => null]);
        $this->patchJson($this->url(), ['description' => 'changed'])->assertOk();
    }

    public function test_other_domains_are_out_of_reach(): void
    {
        $body = ['forward_all' => ['enabled' => true, 'action' => 'extensions', 'target' => '1002']];
        $this->patchJson('/api/v1/domains/'.self::DOMAIN.'/extensions/'.self::FOREIGN_EXTENSION, $body)->assertNotFound();
        $this->patchJson('/api/v1/domains/'.self::FOREIGN.'/extensions/'.self::FOREIGN_EXTENSION, $body)->assertForbidden();
        $this->assertDatabaseHas('v_extensions', ['extension_uuid' => self::FOREIGN_EXTENSION, 'forward_all_enabled' => null]);
    }

    private function grant(string ...$permissions): void
    {
        foreach ($permissions as $permission) {
            DB::table('v_group_permissions')->insert(['group_uuid' => self::ROLE, 'permission_name' => $permission, 'permission_assigned' => 'true']);
        }
    }

    private function url(): string
    {
        return '/api/v1/domains/'.self::DOMAIN.'/extensions/'.self::EXTENSION;
    }
}
