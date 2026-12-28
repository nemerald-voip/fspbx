<?php

namespace Tests\Unit;

use App\Http\Controllers\AppsController;
use App\Http\Controllers\RegistrationsController;
use App\Http\Controllers\SansayRegistrationsController;
use App\Http\Controllers\UserLogsController;
use App\Services\FreeswitchEslService;
use App\Services\SansayApiService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Mockery;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AdditionalAxiosPagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config()->set('cache.default', 'array');
        config()->set('database.connections.additional_pages_test', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        config()->set('database.default', 'additional_pages_test');
        DB::purge('additional_pages_test');
        Carbon::setTestNow(Carbon::parse('2026-09-21T12:00:00Z'));
        session([
            'domain_uuid' => 'account-a', 'domain_name' => 'alpha.test',
            'domains' => collect([['domain_uuid' => 'account-a'], ['domain_uuid' => 'account-b']]),
            'permissions' => [(object) ['permission_name' => 'user_log_view']],
        ]);
        Cache::put('account-a_timeZone', 'America/New_York', 60);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        DB::disconnect('additional_pages_test');
        parent::tearDown();
    }

    public function test_shells_do_not_load_records_or_contact_sansay(): void
    {
        $service = Mockery::mock(SansayApiService::class);
        $service->shouldNotReceive('fetchStats');
        Carbon::setTestNow(Carbon::parse('2026-09-21T12:00:00Z'));
        DB::enableQueryLog();
        foreach ([new AppsController(), new UserLogsController(), new SansayRegistrationsController($service)] as $controller) {
            $request = $this->request('/page');
            $request->headers->set('X-Inertia', 'true');
            $response = $controller->index($request)->toResponse($request)->getData(true);
            $this->assertArrayNotHasKey('data', $response['props']);
            $this->assertStringContainsString('/api/', $response['props']['routes']['data_route']);
            if ($controller instanceof UserLogsController) {
                $this->assertSame('America/New_York', $response['props']['timezone']);
                $this->assertSame('2026-09-21T04:00:00+00:00', $response['props']['startPeriod']);
            }
        }
        $this->assertSame([], DB::getQueryLog());
    }

    public function test_mobile_app_data_reports_each_app_and_filters_accounts(): void
    {
        $this->domains();
        session(['permissions' => [(object) ['permission_name' => 'domain_all']]]);
        Schema::create('v_default_settings', function (Blueprint $table) {
            foreach (['default_setting_uuid', 'default_setting_category', 'default_setting_subcategory', 'default_setting_name', 'default_setting_value'] as $name) $table->string($name)->nullable();
            $table->boolean('default_setting_enabled');
        });
        Schema::create('v_domain_settings', function (Blueprint $table) {
            foreach (['domain_setting_uuid', 'domain_uuid', 'domain_setting_category', 'domain_setting_subcategory', 'domain_setting_name', 'domain_setting_value'] as $name) $table->string($name)->nullable();
            $table->boolean('domain_setting_enabled');
        });
        Schema::create('mobile_app_users', function (Blueprint $table) {
            foreach (['mobile_app_user_uuid', 'domain_uuid', 'provider'] as $name) $table->string($name)->nullable();
            $table->integer('status');
        });
        DB::table('v_domains')->where('domain_uuid', 'account-c')->update(['domain_enabled' => 'false']);
        $setting = fn (string $domain, string $category, string $key, string $value) => DB::table('v_domain_settings')->insert([
            'domain_setting_uuid' => $domain.$key, 'domain_uuid' => $domain, 'domain_setting_category' => $category,
            'domain_setting_subcategory' => $key, 'domain_setting_name' => 'text',
            'domain_setting_value' => $value, 'domain_setting_enabled' => true,
        ]);
        $setting('account-b', 'app shell', 'ringotel_org_id', 'org-b');
        $setting('account-a', 'app shell', 'fonimo_org_id', 'customer-a');
        $setting('account-c', 'app shell', 'fonimo_org_id', 'disabled-account');
        // A legacy assignment without a provider belongs to Ringotel.
        DB::table('mobile_app_users')->insert(['mobile_app_user_uuid' => 'user-b', 'domain_uuid' => 'account-b', 'provider' => null, 'status' => 1]);

        $controller = new AppsController();
        $rows = fn (array $params = []) => collect($controller->getData($this->request('/api/apps/data', $params + ['sort' => '-domain_name']))->toArray()['data'])
            ->keyBy('domain_uuid')->all();
        $data = $rows();
        $this->assertSame(['account-b', 'account-a'], array_keys($data));
        $this->assertSame(['ringotel', 'ringotel'], array_column($data, 'provider'));
        $this->assertSame([false, true], array_column($data, 'needs_setup'));
        $this->assertSame(['set_up' => true, 'users' => 1], $data['account-b']['apps']['ringotel']);
        $this->assertSame(['set_up' => true, 'users' => 0], $data['account-a']['apps']['fonimo']);
        $this->assertSame(['account-a'], array_keys($rows(['filter' => ['status' => 'needs_setup']])));
        $this->assertSame(['account-b'], array_keys($rows(['filter' => ['status' => 'has_users']])));

        // An account override moves the account to Fonimo, which is set up there.
        $setting('account-a', 'mobile_apps', 'mobile_app_provider', 'Fonimo');
        $data = $rows();
        $this->assertSame(['fonimo', 'fonimo'], [$data['account-a']['provider'], $data['account-a']['provider_override']]);
        $this->assertFalse($data['account-a']['needs_setup']);
        $this->assertSame([], array_keys($rows(['filter' => ['status' => 'needs_setup']])));
        // "Uses" means the app is set up in the account, whichever app its new users get.
        $this->assertSame(['account-a'], array_keys($rows(['filter' => ['app' => 'fonimo']])));
        $this->assertSame(['account-b'], array_keys($rows(['filter' => ['app' => 'ringotel']])));
        $this->assertSame(['account-a'], array_keys($rows(['filter' => ['status' => 'override']])));

        $selection = $controller->selectAll($this->request('/api/apps/select-all', ['filter' => ['app' => 'ringotel']]))->getData(true);
        $this->assertSame(['account-b'], $selection['items']);

        // Users of an app that isn't set up there still count as using it.
        DB::table('mobile_app_users')->insert(['mobile_app_user_uuid' => 'user-a', 'domain_uuid' => 'account-a', 'provider' => 'ringotel', 'status' => 1]);
        $this->assertSame(['account-b', 'account-a'], array_keys($rows(['filter' => ['app' => 'ringotel']])));
        $this->assertSame(['set_up' => false, 'users' => 1], $rows()['account-a']['apps']['ringotel']);
    }

    public function test_user_logs_and_selection_share_dates_and_accessible_account_scope(): void
    {
        $this->domains();
        Schema::create('v_user_logs', function (Blueprint $table) {
            foreach (['user_log_uuid', 'domain_uuid', 'timestamp', 'user_uuid', 'username', 'email', 'type', 'result', 'remote_address', 'user_agent'] as $name) $table->string($name)->nullable();
        });
        foreach ([['local', 'account-a', '2026-09-21T10:00:00+00:00'], ['old', 'account-a', '2026-09-20T10:00:00+00:00'], ['allowed', 'account-b', '2026-09-21T10:00:00+00:00'], ['hidden', 'account-c', '2026-09-21T10:00:00+00:00']] as [$id, $domain, $time]) {
            DB::table('v_user_logs')->insert(['user_log_uuid' => $id, 'domain_uuid' => $domain, 'timestamp' => $time, 'username' => $id]);
        }
        $controller = new UserLogsController();
        $filters = ['dateRange' => ['2026-09-21T04:00:00Z', '2026-09-22T03:59:59Z']];
        $data = $controller->getData($this->request('/api/user-logs/data', ['filter' => $filters]))->toArray();
        $this->assertSame(['local'], array_column($data['data'], 'user_log_uuid'));

        $filters['showGlobal'] = true;
        $data = $controller->getData($this->request('/api/user-logs/data', ['filter' => $filters]))->toArray();
        $selection = $controller->selectAll($this->request('/api/user-logs/select-all', ['filter' => $filters]))->getData(true);
        $this->assertEqualsCanonicalizing(['local', 'allowed'], array_column($data['data'], 'user_log_uuid'));
        $this->assertEqualsCanonicalizing(['local', 'allowed'], $selection['items']);

        $grammar = new \Illuminate\Database\Query\Grammars\PostgresGrammar();
        $grammar->setConnection(DB::connection());
        DB::connection()->setQueryGrammar($grammar);
        $filters['search'] = 'Alice';
        $queries = DB::pretend(fn () => $controller->selectAll($this->request('/api/user-logs/select-all', ['filter' => $filters])));
        $this->assertContains('%Alice%', $queries[0]['bindings']);
        $this->assertContains('account-a', $queries[0]['bindings']);
        $this->assertContains('account-b', $queries[0]['bindings']);
    }

    public function test_user_log_data_and_selection_require_permission(): void
    {
        session(['permissions' => []]);
        foreach (['getData', 'selectAll'] as $method) {
            try {
                (new UserLogsController())->$method($this->request('/api/user-logs/data'));
                $this->fail('Expected a forbidden response.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
    }

    public function test_user_logs_reject_reversed_date_ranges(): void
    {
        $this->expectException(ValidationException::class);
        (new UserLogsController())->getData($this->request('/api/user-logs/data', [
            'filter' => ['dateRange' => ['2026-09-22T00:00:00Z', '2026-09-21T00:00:00Z']],
        ]));
    }

    public function test_registration_search_and_select_all_match_only_the_current_account(): void
    {
        $esl = Mockery::mock(FreeswitchEslService::class);
        $esl->shouldReceive('getAllSipRegistrations')->twice()->andReturn(collect([
            ['call_id' => 'local', 'sip_auth_realm' => 'alpha.test', 'agent' => 'Desk Phone'],
            ['call_id' => 'other', 'sip_auth_realm' => 'alpha.test', 'agent' => 'Softphone'],
            ['call_id' => 'foreign', 'sip_auth_realm' => 'beta.test', 'agent' => 'Desk Phone'],
        ]));
        $controller = new RegistrationsController();
        $request = $this->request('/api/registrations/data', [
            'filter' => ['search' => 'DESK', 'showGlobal' => true],
        ]);

        $rows = $controller->getData($request, $esl)->items();
        $this->assertSame(['local'], array_column($rows, 'call_id'));
        $this->assertSame(['local'], $controller->selectAll($request, $esl)->getData(true)['items']);
    }

    public function test_sansay_local_search_and_select_all_use_the_same_server_and_account(): void
    {
        $service = Mockery::mock(SansayApiService::class);
        $service->shouldReceive('fetchStats')->twice()->with(['server' => 'server2', 'userDomain' => 'alpha.test'])->andReturn(collect([
            ['id' => 'local', 'username' => 'Alice', 'userDomain' => 'alpha.test'],
            ['id' => 'other', 'username' => 'Bob', 'userDomain' => 'alpha.test'],
            ['id' => 'global', 'username' => 'Alice', 'userDomain' => 'beta.test'],
        ]));
        $controller = new SansayRegistrationsController($service);
        $request = $this->request('/api/sansay/registrations/data', ['filter' => ['server' => 'server2', 'showGlobal' => false, 'search' => 'ALICE']]);
        $data = $controller->getData($request)->toArray();
        $selection = $controller->selectAll($request)->getData(true);

        $this->assertSame(['local'], array_column($data['data'], 'id'));
        $this->assertSame(['local'], $selection['items']);
    }

    public function test_sansay_global_sorting_pagination_and_delete_payload(): void
    {
        $service = Mockery::mock(SansayApiService::class);
        $service->shouldReceive('fetchStats')->once()->with(['server' => 'server1'])->andReturn(collect(range(1, 55))->map(fn ($i) => ['id' => 'reg-'.$i, 'userPort' => $i]));
        $service->shouldReceive('deleteStats')->once()->with('server1', [['id' => 'reg-5']])->andReturn([]);
        $controller = new SansayRegistrationsController($service);
        $request = $this->request('/api/sansay/registrations/data', ['filter' => ['server' => 'server1', 'showGlobal' => 'true'], 'sort' => '-userPort', 'page' => 4]);
        $data = $controller->getData($request)->toArray();
        $this->assertSame(2, $data['current_page']);
        $this->assertTrue(array_is_list($data['data']));
        $this->assertSame(['reg-5', 'reg-4', 'reg-3', 'reg-2', 'reg-1'], array_column($data['data'], 'id'));
        $response = $controller->destroy($this->request('/api/sansay/registrations/delete', ['filter' => ['server' => 'server1'], 'statsData' => [['id' => 'reg-5']]]));
        $this->assertSame(200, $response->getStatusCode());
    }

    public function test_new_data_and_action_routes_use_the_authenticated_api_group(): void
    {
        foreach (['apps.data', 'apps.select.all', 'apps.item.options', 'apps.organization.update', 'apps.connection.create', 'apps.settings.update', 'apps.users.sync', 'sansay.registrations.data', 'sansay.registrations.delete', 'user-logs.data'] as $name) {
            $route = app('router')->getRoutes()->getByName($name);
            $this->assertNotNull($route);
            $this->assertStringStartsWith('api/', $route->uri());
            $this->assertContains('auth:sanctum', $route->gatherMiddleware());
        }
    }

    private function domains(): void
    {
        Schema::create('v_domains', function (Blueprint $table) {
            foreach (['domain_uuid', 'domain_name', 'domain_description', 'domain_enabled'] as $name) $table->string($name)->nullable();
        });
        foreach (['a', 'b', 'c'] as $id) {
            DB::table('v_domains')->insert(['domain_uuid' => 'account-'.$id, 'domain_name' => $id.'.test', 'domain_description' => $id, 'domain_enabled' => 'true']);
        }
    }

    private function request(string $path, array $params = []): Request
    {
        $request = Request::create($path, 'GET', $params);
        $this->app->instance('request', $request);
        return $request;
    }
}
