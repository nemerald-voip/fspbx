<?php

namespace Tests\Feature\Api\V1;

use App\Http\Controllers\BusinessHoursController;
use App\Models\BusinessHour;
use App\Models\BusinessHourHoliday;
use App\Models\BusinessHourPeriod;
use App\Models\Extensions;
use App\Models\User;
use App\Services\FreeswitchEslService;
use App\Services\FrontendAssets;
use App\Services\HolidayCalendar;
use Illuminate\Cache\RateLimiter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BusinessHoursCrudTest extends TestCase
{
    private const DOMAIN = '11111111-1111-4111-8111-111111111111';
    private const FOREIGN = '22222222-2222-4222-8222-222222222222';
    private const ACTOR = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
    private const ROLE = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
    private const FOREIGN_HOURS = '10000000-0000-4000-8000-000000000009';
    private const FOREIGN_HOLIDAY = '10000000-0000-4000-8000-000000000008';
    private const EXTENSION = '20000000-0000-4000-8000-000000000001';
    private const FOREIGN_EXTENSION = '20000000-0000-4000-8000-000000000002';
    private const CHRISTMAS = 'aaaaaaaaaaaaaaaaaaaa';
    private const LABOUR_DAY = 'bbbbbbbbbbbbbbbbbbbb';

    private array $commands = [];
    private ?string $calendars = null;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('database.connections.hours_test', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        config()->set('database.default', 'hours_test');
        config()->set('cache.default', 'array');
        DB::purge('hours_test');
        Log::spy()->shouldReceive('channel')->andReturnSelf();
        $limiter = new RateLimiter(Cache::store('array'));
        $limiter->for('api', app(RateLimiter::class)->limiter('api'));
        $this->app->instance(RateLimiter::class, $limiter);

        $freeSwitch = \Mockery::mock(FreeswitchEslService::class);
        $freeSwitch->shouldReceive('rawCommand')->andReturnUsing(function (string $command) {
            $this->commands[] = $command;
        });
        $this->app->instance(FreeswitchEslService::class, $freeSwitch);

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
            'business_hours' => ['uuid', ...(new BusinessHour())->getFillable(), 'created_at', 'updated_at'],
            'business_hour_periods' => ['uuid', ...(new BusinessHourPeriod())->getFillable(), 'created_at', 'updated_at'],
            'business_hour_holidays' => ['uuid', ...(new BusinessHourHoliday())->getFillable(), 'created_at', 'updated_at'],
            'holiday_calendar_refreshes' => ['id', 'pending_contexts'],
            'v_dialplans' => ['dialplan_uuid', 'domain_uuid', 'app_uuid', 'dialplan_context', 'dialplan_name', 'dialplan_number', 'dialplan_destination', 'dialplan_continue', 'dialplan_enabled', 'dialplan_order', 'dialplan_xml', 'dialplan_description', 'insert_date', 'insert_user', 'update_date', 'update_user'],
            'v_extensions' => ['extension_uuid', 'domain_uuid', 'extension', 'effective_caller_id_name', 'directory_first_name', 'directory_last_name'],
            'extension_advanced_settings' => ['uuid', 'extension_uuid', 'suspended'],
            'v_voicemails' => ['voicemail_uuid', 'domain_uuid', 'voicemail_id', 'voicemail_description'],
            'v_ring_groups' => ['ring_group_uuid', 'domain_uuid', 'ring_group_extension'],
            'v_call_center_queues' => ['call_center_queue_uuid', 'domain_uuid', 'queue_extension'],
            'v_fax' => ['fax_uuid', 'domain_uuid', 'fax_extension'],
            'v_ivr_menus' => ['ivr_menu_uuid', 'domain_uuid', 'ivr_menu_extension'],
            'v_call_flows' => ['call_flow_uuid', 'domain_uuid', 'call_flow_extension'],
            'v_conference_centers' => ['conference_center_uuid', 'domain_uuid', 'conference_center_extension'],
            'v_conferences' => ['conference_uuid', 'domain_uuid', 'conference_extension'],
            (new \App\Models\AiAgent())->getTable() => ['ai_agent_uuid', 'domain_uuid', 'extension'],
            (new \App\Models\DynamicRoute())->getTable() => ['dynamic_route_uuid', 'domain_uuid', 'extension'],
            (new \App\Models\PagingGroup())->getTable() => ['uuid', 'domain_uuid', 'extension'],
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
        DB::table('v_domain_settings')->insert(['domain_uuid' => self::DOMAIN, 'domain_setting_category' => 'domain', 'domain_setting_subcategory' => 'time_zone', 'domain_setting_enabled' => 'true', 'domain_setting_value' => 'Pacific/Auckland']);
        DB::table('v_groups')->insert(['group_uuid' => self::ROLE, 'group_name' => 'admin', 'group_level' => 50]);
        DB::table('v_user_groups')->insert(['user_uuid' => self::ACTOR, 'domain_uuid' => self::DOMAIN, 'group_uuid' => self::ROLE]);
        DB::table('v_extensions')->insert([
            ['extension_uuid' => self::EXTENSION, 'domain_uuid' => self::DOMAIN, 'extension' => '1001'],
            ['extension_uuid' => self::FOREIGN_EXTENSION, 'domain_uuid' => self::FOREIGN, 'extension' => '7777'],
        ]);
        DB::table('v_voicemails')->insert(['voicemail_uuid' => '20000000-0000-4000-8000-000000000003', 'domain_uuid' => self::DOMAIN, 'voicemail_id' => '1001']);
        DB::table('business_hours')->insert(['uuid' => self::FOREIGN_HOURS, 'domain_uuid' => self::FOREIGN, 'name' => 'Foreign', 'extension' => '9200', 'timezone' => 'UTC', 'context' => 'foreign.example.com', 'after_hours_action' => 'hangup', 'enabled' => '1']);
        DB::table('business_hour_holidays')->insert(['uuid' => self::FOREIGN_HOLIDAY, 'business_hour_uuid' => self::FOREIGN_HOURS, 'holiday_type' => 'recurring_pattern', 'description' => 'Foreign', 'mday' => '1', 'action' => 'hangup']);

        foreach (['list_view', 'create', 'update', 'delete', 'holidays_list_view', 'holidays_create', 'holidays_update', 'holidays_delete'] as $permission) {
            DB::table('v_group_permissions')->insert(['group_uuid' => self::ROLE, 'permission_name' => 'business_hours_'.$permission, 'permission_assigned' => 'true']);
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
        if ($this->calendars) {
            File::deleteDirectory($this->calendars);
        }
        DB::disconnect('hours_test');
        parent::tearDown();
    }

    public static function routes(): array
    {
        $hours = self::FOREIGN_HOURS;
        $holiday = $hours.'/holidays/'.self::FOREIGN_HOLIDAY;

        return [['GET', '', 'list_view'], ['POST', '', 'create'], ['GET', $hours, 'list_view'], ['PATCH', $hours, 'update'], ['DELETE', $hours, 'delete'],
            ['GET', $hours.'/holidays', 'holidays_list_view'], ['POST', $hours.'/holidays', 'holidays_create'], ['GET', $holiday, 'holidays_list_view'],
            ['PATCH', $holiday, 'holidays_update'], ['DELETE', $holiday, 'holidays_delete']];
    }

    /** @dataProvider routes */
    public function test_routes_need_domain_access_and_their_permission(string $method, string $path, string $permission): void
    {
        $body = $method === 'POST' ? ($path === '' ? $this->body() : $this->holiday()) : [];
        $this->json($method, str_replace(self::DOMAIN, self::FOREIGN, $this->url($path)), $body)->assertForbidden();
        if ($path !== '') {
            $this->json($method, $this->url($path), $body)->assertNotFound()->assertJsonPath('error.param', 'business_hour_uuid');
            $this->json($method, $this->url(str_replace(self::FOREIGN_HOURS, 'nope', $path)), $body + ['extension' => '9299'])
                ->assertStatus(400)->assertJsonPath('error.param', 'business_hour_uuid');
        }
        DB::table('v_group_permissions')->where('permission_name', 'business_hours_'.$permission)->delete();
        Cache::flush(); // permissions are cached between requests
        $this->json($method, $this->url($path), $body)->assertForbidden()->assertJsonPath('error.permission', 'business_hours_'.$permission);
        $this->assertSame([1, 1], [DB::table('business_hours')->count(), DB::table('business_hour_holidays')->count()]);
    }

    public function test_a_holiday_is_only_reachable_through_its_own_business_hours(): void
    {
        [$first, $second] = [$this->create(), $this->create(['extension' => '9201'])];
        $holiday = $this->postJson($this->url("$first/holidays"), $this->holiday())->assertCreated()->json('holiday_uuid');
        foreach (['GET', 'PATCH', 'DELETE'] as $method) {
            foreach ([$holiday, self::FOREIGN_HOLIDAY] as $uuid) {
                $this->json($method, $this->url("$second/holidays/$uuid"), ['action' => 'system'])->assertNotFound()->assertJsonPath('error.param', 'holiday_uuid');
            }
            $this->json($method, $this->url("$second/holidays/nope"))->assertStatus(400)->assertJsonPath('error.param', 'holiday_uuid');
        }
        $this->assertDatabaseHas('business_hour_holidays', ['uuid' => $holiday]);
    }

    public function test_create_uses_the_route_domain_and_writes_the_dialplan(): void
    {
        $response = $this->postJson($this->url(), $this->body() + ['domain_uuid' => self::FOREIGN, 'context' => 'foreign.example.com', 'after_hours_target_id' => self::FOREIGN_EXTENSION])
            ->assertCreated()->assertJsonPath('domain_uuid', self::DOMAIN)->assertJsonPath('timezone', 'Pacific/Auckland')->assertJsonPath('enabled', true)
            ->assertJsonPath('after_hours_action', 'voicemails')->assertJsonPath('after_hours_target', '1001')->assertJsonCount(2, 'periods')
            ->assertJsonPath('periods.0', ['day_of_week' => 2, 'start_time' => '09:00', 'end_time' => '17:30', 'action' => 'extensions', 'target' => '1001']);
        $uuid = $response->json('business_hour_uuid');
        $response->assertHeader('Location', $this->url($uuid));
        $this->assertDatabaseHas('business_hours', ['uuid' => $uuid, 'domain_uuid' => self::DOMAIN, 'context' => 'local.example.com']);
        $this->assertDatabaseHas('business_hour_periods', ['business_hour_uuid' => $uuid, 'day_of_week' => '2', 'start_time' => '09:00:00', 'target_type' => Extensions::class, 'target_id' => self::EXTENSION]);

        $dialplan = DB::table('v_dialplans')->first();
        $this->assertSame([1, self::DOMAIN, 'local.example.com', '9200'], [DB::table('v_dialplans')->count(), $dialplan->domain_uuid, $dialplan->dialplan_context, $dialplan->dialplan_number]);
        $xml = $this->xpath();
        $this->assertSame('1001 XML local.example.com', $xml->evaluate('string(//condition[@wday="2,3" and @time-of-day="09:00-17:30"]/action[@application="transfer"]/@data)'));
        $this->assertSame('*991001 XML local.example.com', $xml->evaluate('string(//condition[@field="${slot_matched}"]/action/@data)'));
        $this->assertSame('timezone=Pacific/Auckland', $xml->evaluate('string(//action[starts-with(@data,"timezone=")]/@data)'));
        $this->assertStringNotContainsString('foreign.example.com', $dialplan->dialplan_xml);
        $this->assertSame(['bgapi reloadxml'], $this->commands);
    }

    public function test_update_keeps_what_is_omitted_and_periods_replace_the_week(): void
    {
        $uuid = $this->create();
        $this->patchJson($this->url($uuid), ['name' => 'Renamed'])->assertOk()->assertJsonPath('name', 'Renamed')->assertJsonPath('extension', '9200')
            ->assertJsonPath('after_hours_target', '1001')->assertJsonCount(2, 'periods');
        $this->assertDatabaseHas('v_dialplans', ['dialplan_name' => 'Renamed']);
        $this->patchJson($this->url($uuid), ['periods' => [['day_of_week' => 7, 'start_time' => '10:00', 'end_time' => '12:00', 'action' => 'hangup']], 'after_hours_action' => 'hangup'])
            ->assertOk()->assertJsonCount(1, 'periods')->assertJsonPath('periods.0.target', null)->assertJsonPath('after_hours_target', null);
        $this->assertSame(1, (int) $this->xpath()->evaluate('count(//condition[@wday])'));
        $this->patchJson($this->url($uuid), ['periods' => []])->assertOk()->assertJsonPath('periods', []);
        $this->assertSame([1, 0], [DB::table('v_dialplans')->count(), DB::table('business_hour_periods')->count()]);
    }

    public static function badInput(): array
    {
        $period = ['day_of_week' => 2, 'start_time' => '09:00', 'end_time' => '17:00', 'action' => 'extensions', 'target' => '1001'];

        return [
            'extension pattern' => ['extension', '.*'],
            'extension with line break' => ['extension', "92\n53"],
            'number of an extension' => ['extension', '1001'],
            'emergency number' => ['extension', '911'],
            'empty name' => ['name', ''],
            'variable in name' => ['name', '${system(id)}'],
            'function in timezone' => ['timezone', 'UTC %H)}${system(id)}'],
            'unknown timezone' => ['timezone', 'Mars/Olympus'],
            'empty timezone' => ['timezone', null],
            'extension of another domain' => ['after_hours_target', '7777'],
            'target uuid' => ['after_hours_target', self::EXTENSION],
            'missing target' => ['after_hours_target', null],
            'nested target' => ['after_hours_target', ['1001']],
            'unknown action' => ['after_hours_action', 'system'],
            'empty action' => ['after_hours_action', null],
            'periods text' => ['periods', 'monday'],
            'periods with keys' => ['periods', ['a' => $period]],
            'period day' => ['periods', [['day_of_week' => 8] + $period], 'periods.0.day_of_week'],
            'period without day' => ['periods', [array_diff_key($period, ['day_of_week' => 1])], 'periods.0.day_of_week'],
            'period time' => ['periods', [['start_time' => '9am'] + $period], 'periods.0.start_time'],
            'period time list' => ['periods', [['start_time' => ['09:00']] + $period], 'periods.0.start_time'],
            'period order' => ['periods', [['end_time' => '08:00'] + $period], 'periods.0.end_time'],
            'period target of another domain' => ['periods', [$period, ['target' => '7777'] + $period], 'periods.1.target'],
            'period without target' => ['periods', [array_diff_key($period, ['target' => 1])], 'periods.0.target'],
            'period action' => ['periods', [['action' => 'system'] + $period], 'periods.0.action'],
        ];
    }

    /** @dataProvider badInput */
    public function test_unsafe_input_is_rejected_on_create_and_update(string $field, mixed $value, ?string $param = null): void
    {
        $this->postJson($this->url(), [$field => $value] + $this->body())
            ->assertStatus(400)->assertJsonPath('error.code', 'invalid_parameter')->assertJsonPath('error.param', $param ?? $field);
        $this->assertSame([1, 0, 0], [DB::table('business_hours')->count(), DB::table('business_hour_periods')->count(), DB::table('v_dialplans')->count()]);

        $uuid = $this->create();
        $before = $this->rows();
        $this->patchJson($this->url($uuid), [$field => $value] + ($field === 'after_hours_target' ? ['after_hours_action' => 'extensions'] : []))
            ->assertStatus(400)->assertJsonPath('error.param', $param ?? $field);
        $this->assertEquals($before, $this->rows());
    }

    public static function holidays(): array
    {
        return [
            'single date' => [['holiday_type' => 'single_date', 'start_date' => '2027-03-12', 'mon' => 5], '//condition[@year="2027" and @mon="3" and @mday="12" and not(@time-of-day)]', ['end_date' => '2027-03-12', 'mon' => null]],
            'part of a day' => [['holiday_type' => 'single_date', 'start_date' => '2027-03-12', 'start_time' => '09:00', 'end_time' => '12:00'], '//condition[@mday="12" and @time-of-day="09:00-12:00"]', ['start_time' => '09:00']],
            'range' => [['holiday_type' => 'date_range', 'start_date' => '2027-12-31', 'end_date' => '2028-01-01'], '//condition[@expression="^2028-01-01$"]/condition', ['start_date' => '2027-12-31', 'end_date' => '2028-01-01']],
            'pattern' => [['holiday_type' => 'recurring_pattern', 'wday' => 2, 'mweek' => 6], '//condition[@wday="2" and @mweek="6"]', ['wday' => 2, 'mweek' => 6]],
            'fixed preset' => [['holiday_type' => 'us_holiday', 'mon' => 12, 'mday' => '25'], '//condition[@mon="12" and @mday="25"]', ['mday' => '25']],
            'floating preset' => [['holiday_type' => 'ca_holiday', 'mon' => 9, 'mday' => '1-7', 'wday' => 2], '//condition[@mon="9" and @mday="1-7" and @wday="2"]', ['mday' => '1-7']],
        ];
    }

    /** @dataProvider holidays */
    public function test_each_kind_of_holiday_reaches_the_dialplan(array $holiday, string $condition, array $expected): void
    {
        $uuid = $this->create();
        $response = $this->postJson($this->url("$uuid/holidays"), $holiday + ['description' => 'Day off', 'action' => 'extensions', 'target' => '1001'])->assertCreated()->assertJsonPath('target', '1001');
        foreach ($expected as $field => $value) {
            $response->assertJsonPath($field, $value);
        }
        $response->assertHeader('Location', $this->url("$uuid/holidays/".$response->json('holiday_uuid')));
        $this->assertSame('1001 XML local.example.com', $this->xpath()->evaluate("string($condition/action[@application=\"transfer\"]/@data)"));
        $this->getJson($this->url("$uuid/holidays"))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0', $response->json());
        $this->assertStringNotContainsString('foreign.example.com', DB::table('v_dialplans')->value('dialplan_xml'));
    }

    public function test_a_holiday_update_is_checked_as_a_whole(): void
    {
        $hours = $this->create();
        $url = $this->url("$hours/holidays/".$this->postJson($this->url("$hours/holidays"), $this->holiday() + ['start_time' => '09:00', 'end_time' => '12:00'])->json('holiday_uuid'));
        $this->patchJson($url, ['description' => 'Renamed'])->assertOk()->assertJsonPath('description', 'Renamed')->assertJsonPath('start_date', '2027-03-12')->assertJsonPath('start_time', '09:00')->assertJsonPath('target', '1001');
        $this->patchJson($url, ['end_time' => '08:00'])->assertStatus(400)->assertJsonPath('error.param', 'end_time');
        $this->patchJson($url, ['start_time' => null, 'end_time' => null])->assertOk()->assertJsonPath('start_time', null);
        $this->patchJson($url, ['start_date' => '2027-03-15'])->assertOk()->assertJsonPath('end_date', '2027-03-15');
        $this->patchJson($url, ['holiday_type' => 'recurring_pattern'])->assertStatus(400)->assertJsonPath('error.param', 'mon');
        $this->patchJson($url, ['action' => 'extensions'])->assertStatus(400)->assertJsonPath('error.param', 'target');
        $this->patchJson($url, ['holiday_type' => 'recurring_pattern', 'mon' => 5, 'action' => 'hangup'])->assertOk()->assertJsonPath('start_date', null)->assertJsonPath('end_date', null)->assertJsonPath('mon', 5)->assertJsonPath('target', null);
        $this->assertSame('hangup', $this->xpath()->evaluate('string(//condition[@mon="5"]/action[2]/@application)'));

        $this->deleteJson($url)->assertOk()->assertJsonPath('object', 'business_hours_holiday')->assertJsonPath('deleted', true);
        $this->assertSame(0, (int) $this->xpath()->evaluate('count(//condition[@mon="5"])'));
    }

    public static function badHolidays(): array
    {
        return [
            'type' => ['holiday_type', 'moon_phase'],
            'date' => ['start_date', '12/03/2027'],
            'missing date' => ['start_date', null],
            'range start list' => ['start_date', ['2027-03-12'], ['holiday_type' => 'date_range', 'end_date' => '2027-03-13']],
            'range start day' => ['start_date', '2027-99-99', ['holiday_type' => 'date_range', 'end_date' => '2027-03-13']],
            'range end' => ['end_date', '2027-03-01', ['holiday_type' => 'date_range']],
            'range length' => ['end_date', '2028-03-12', ['holiday_type' => 'date_range']],
            'time' => ['start_time', '9am', ['end_time' => '12:00']],
            'half a time span' => ['end_time', null, ['start_time' => '09:00']],
            'month attribute' => ['mon', '1" year="2027', ['holiday_type' => 'recurring_pattern']],
            'day function' => ['mday', '${system(id)}', ['holiday_type' => 'recurring_pattern']],
            'day range' => ['mday', '21-15', ['holiday_type' => 'recurring_pattern']],
            'day too large' => ['mday', '32', ['holiday_type' => 'recurring_pattern']],
            'weekday' => ['wday', 8, ['holiday_type' => 'recurring_pattern']],
            'week' => ['week', 54, ['holiday_type' => 'recurring_pattern']],
            'preset without month' => ['mon', null, ['holiday_type' => 'us_holiday', 'mday' => '25']],
            'preset without day' => ['mday', null, ['holiday_type' => 'us_holiday', 'mon' => 12]],
            'extension of another domain' => ['target', '7777'],
            'missing target' => ['target', null],
            'action' => ['action', 'system'],
            'empty description' => ['description', ''],
            'country' => ['country', 'Narnia', ['holiday_type' => 'public_holiday_calendar', 'mode' => 'all']],
            'holiday id' => ['holiday_ids', ['../../x'], ['holiday_type' => 'public_holiday_calendar', 'country' => 'NZ', 'mode' => 'selected'], 'holiday_ids.0'],
        ];
    }

    /** @dataProvider badHolidays */
    public function test_unsafe_holidays_are_rejected_on_create_and_update(string $field, mixed $value, array $with = [], ?string $param = null): void
    {
        $hours = $this->create();
        $this->postJson($this->url("$hours/holidays"), [$field => $value] + $with + $this->holiday())
            ->assertStatus(400)->assertJsonPath('error.code', 'invalid_parameter')->assertJsonPath('error.param', $param ?? $field);
        $this->assertSame(1, DB::table('business_hour_holidays')->count());

        $uuid = $this->postJson($this->url("$hours/holidays"), $this->holiday())->assertCreated()->json('holiday_uuid');
        $before = $this->rows();
        $this->patchJson($this->url("$hours/holidays/$uuid"), [$field => $value] + $with + $this->holiday())->assertStatus(400)->assertJsonPath('error.param', $param ?? $field);
        $this->assertEquals($before, $this->rows());
    }

    public function test_public_holiday_calendars_can_be_read_and_used(): void
    {
        $this->useCalendar();
        $base = '/api/v1/domains/'.self::DOMAIN.'/holiday-calendars';
        $this->getJson($base)->assertOk()->assertJsonPath('data', [['country' => 'NZ', 'object' => 'holiday_calendar', 'name' => 'New Zealand']]);
        $this->getJson("$base/NZ?region=AUK")->assertOk()->assertJsonPath('regions', [['region' => 'AUK', 'name' => 'Auckland']])
            ->assertJsonPath('holidays.0', ['holiday_id' => self::CHRISTMAS, 'name' => 'Christmas Day'])->assertJsonCount(1, 'dates');
        $this->getJson("$base/..%2Fmanifest")->assertStatus(404);
        $this->getJson("$base/XX")->assertStatus(400)->assertJsonPath('error.param', 'country');
        $this->getJson("$base/NZ?region[]=AUK")->assertStatus(400)->assertJsonPath('error.param', 'region');

        $hours = $this->create();
        $url = $this->url("$hours/holidays");
        $calendar = ['holiday_type' => 'public_holiday_calendar', 'country' => 'NZ', 'mode' => 'selected', 'action' => 'extensions', 'target' => '1001'];
        $this->postJson($url, $calendar + ['holiday_ids' => [str_repeat('c', 20)]])->assertStatus(400)->assertJsonPath('error.param', 'holiday_ids');
        $uuid = $this->postJson($url, $calendar + ['holiday_ids' => [self::CHRISTMAS]])->assertCreated()
            ->assertJsonPath('description', 'New Zealand')->assertJsonPath('holiday_ids', [self::CHRISTMAS])->assertJsonPath('mode', 'selected')->json('holiday_uuid');
        $condition = '//condition[@year="'.now()->year.'" and @mon="12" and @mday="25"]';
        $this->assertSame('1001 XML local.example.com', $this->xpath()->evaluate("string($condition/action[@application=\"transfer\"]/@data)"));
        $this->patchJson("$url/$uuid", ['action' => 'hangup'])->assertOk()->assertJsonPath('holiday_ids', [self::CHRISTMAS])->assertJsonPath('target', null);
        $this->patchJson("$url/$uuid", $this->holiday())->assertOk()->assertJsonPath('country', null)->assertJsonPath('holiday_ids', [])->assertJsonPath('start_date', '2027-03-12');

        DB::table('v_group_permissions')->where('permission_name', 'business_hours_holidays_list_view')->delete();
        Cache::flush();
        $this->getJson($base)->assertForbidden();
        $this->getJson("$base/NZ")->assertForbidden();
    }

    public function test_a_failed_dialplan_leaves_nothing_behind(): void
    {
        $uuid = $this->create();
        $before = $this->rows();
        // The target of the stored periods is gone, so the dialplan cannot be built.
        DB::table('v_extensions')->where('extension_uuid', self::EXTENSION)->delete();
        $this->patchJson($this->url($uuid), ['name' => 'Renamed'])->assertStatus(400);
        $this->postJson($this->url("$uuid/holidays"), ['action' => 'hangup'] + $this->holiday())->assertStatus(400);
        $this->assertEquals($before, $this->rows());
        $this->getJson($this->url($uuid))->assertOk()->assertJsonPath('periods.0.action', 'extensions')->assertJsonPath('periods.0.target', null);
    }

    public function test_list_is_scoped_and_uses_the_cursor(): void
    {
        $this->create();
        $this->create(['extension' => '9201']);
        $page = $this->getJson($this->url().'?limit=1')->assertOk()->assertJsonPath('has_more', true)->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.periods');
        $next = $this->getJson($this->url().'?limit=1&starting_after='.$page->json('data.0.business_hour_uuid'))->assertOk()->assertJsonPath('has_more', false)->assertJsonCount(1, 'data');
        $this->assertNotContains(self::FOREIGN_HOURS, [$page->json('data.0.business_hour_uuid'), $next->json('data.0.business_hour_uuid')]);
        $this->getJson($this->url().'?starting_after=nope')->assertStatus(400)->assertJsonPath('error.param', 'starting_after');
    }

    public function test_delete_removes_periods_holidays_and_the_dialplan(): void
    {
        $uuid = $this->create();
        $this->postJson($this->url("$uuid/holidays"), $this->holiday())->assertCreated();
        $this->deleteJson($this->url($uuid))->assertOk()->assertExactJson(['uuid' => $uuid, 'object' => 'business_hours', 'deleted' => true]);
        $this->assertSame([1, 0, 1, 0], array_map(fn ($table) => DB::table($table)->count(), ['business_hours', 'business_hour_periods', 'business_hour_holidays', 'v_dialplans']));
    }

    public function test_api_and_web_write_the_same_dialplan(): void
    {
        $uuid = $this->create();
        $api = DB::table('v_dialplans')->value('dialplan_xml');
        session(['domain_uuid' => self::DOMAIN, 'domain_name' => 'local.example.com']);
        app(BusinessHoursController::class)->generateDialPlanXML(BusinessHour::findOrFail($uuid));
        $this->assertSame($api, DB::table('v_dialplans')->value('dialplan_xml'));
    }

    private function body(): array
    {
        $period = ['start_time' => '09:00', 'end_time' => '17:30', 'action' => 'extensions', 'target' => '1001'];

        return ['name' => 'Office Hours', 'extension' => '9200', 'after_hours_action' => 'voicemails', 'after_hours_target' => '1001',
            'periods' => [['day_of_week' => 2] + $period, ['day_of_week' => 3] + $period]];
    }

    private function holiday(): array
    {
        return ['holiday_type' => 'single_date', 'description' => 'Staff day', 'start_date' => '2027-03-12', 'action' => 'extensions', 'target' => '1001'];
    }

    private function create(array $fields = []): string
    {
        return $this->postJson($this->url(), $fields + $this->body())->assertCreated()->json('business_hour_uuid');
    }

    private function rows(): array
    {
        return array_map(fn ($table) => DB::table($table)->get()->all(), ['business_hours', 'business_hour_periods', 'business_hour_holidays', 'v_dialplans']);
    }

    private function xpath(): \DOMXPath
    {
        $document = new \DOMDocument();
        $this->assertTrue($document->loadXML(DB::table('v_dialplans')->value('dialplan_xml')));

        return new \DOMXPath($document);
    }

    /** The real calendars are built with a release, so use a small one here. */
    private function useCalendar(): void
    {
        $this->calendars = sys_get_temp_dir().'/fspbx-calendars-'.bin2hex(random_bytes(6));
        File::makeDirectory($this->calendars);
        $year = now()->year;
        $rows = [["$year-12-25", self::CHRISTMAS]];
        $country = json_encode(['names' => [self::CHRISTMAS => 'Christmas Day', self::LABOUR_DAY => 'Labour Day'], 'regions' => ['' => [...$rows, ["$year-10-25", self::LABOUR_DAY]], 'AUK' => $rows]]);
        File::put($this->calendars.'/NZ.json', $country);
        File::put($this->calendars.'/manifest.json', json_encode(['checksum' => 'x', 'first_year' => $year, 'last_year' => $year + 3, 'files' => ['NZ' => hash('sha256', $country)],
            'countries' => ['NZ' => ['name' => 'New Zealand', 'regions' => ['AUK' => 'Auckland']]]]));
        $assets = \Mockery::mock(FrontendAssets::class);
        $assets->shouldReceive('holidayCalendarDirectory')->andReturn($this->calendars);
        $this->app->bind(HolidayCalendar::class, fn () => new HolidayCalendar($assets));
    }

    private function url(string $path = ''): string
    {
        return rtrim('/api/v1/domains/'.self::DOMAIN.'/business-hours/'.$path, '/');
    }
}
