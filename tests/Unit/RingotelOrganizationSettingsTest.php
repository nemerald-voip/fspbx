<?php

namespace Tests\Unit;

use App\Console\Commands\Updates\Update239;
use App\Http\Controllers\AppsController;
use App\Http\Requests\PairRingotelOrganizationRequest;
use App\Http\Requests\StoreRingotelOrganizationRequest;
use App\Http\Webhooks\Jobs\ProcessRingotelWebhookJob;
use App\Services\Install\InstallSchema;
use App\Services\RingotelApiService;
use App\Support\DefaultMenu;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Mockery;
use Spatie\WebhookClient\Models\WebhookCall;
use Tests\TestCase;

class RingotelOrganizationSettingsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config([
            'database.default' => 'ringotel_settings',
            'database.connections.ringotel_settings' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);
        DB::purge('ringotel_settings');
        $schema = app(InstallSchema::class);
        $schema->ensureDomainsSchema();
        $schema->ensureSettingsSchema();
    }

    protected function tearDown(): void
    {
        DB::purge('ringotel_settings');
        parent::tearDown();
    }

    private function setting(string $domain, string $key, string $value, bool $enabled = true, string $category = 'app shell'): string
    {
        $id = (string) Str::uuid();
        DB::table('v_domain_settings')->insert([
            'domain_setting_uuid' => $id,
            'domain_uuid' => $domain,
            'domain_setting_category' => $category,
            'domain_setting_subcategory' => $key,
            'domain_setting_name' => 'text',
            'domain_setting_value' => $value,
            'domain_setting_enabled' => $enabled,
            'domain_setting_description' => 'Keep this description',
            'domain_setting_order' => 12,
        ]);

        return $id;
    }

    public function test_upgrade_renames_only_legacy_ringotel_keys_in_place_and_can_run_twice(): void
    {
        Process::fake();
        $active = (string) Str::uuid();
        $disabled = (string) Str::uuid();
        $conflict = (string) Str::uuid();
        $first = $this->setting($active, 'org_id', 'org-a');
        $second = $this->setting($disabled, 'org_id', 'org-b', false);
        $this->setting($active, 'fonimo_org_id', 'other-provider');
        $this->setting($active, 'org_id', 'unrelated', category: 'other');
        $this->setting($conflict, 'org_id', 'old');
        $this->setting($conflict, 'ringotel_org_id', 'current');
        $rows = fn () => DB::table('v_domain_settings')->orderBy('domain_setting_uuid')
            ->get()->keyBy('domain_setting_uuid')->all();
        $expected = $rows();
        $expected[$first]->domain_setting_subcategory = 'ringotel_org_id';
        $expected[$second]->domain_setting_subcategory = 'ringotel_org_id';

        $this->expectOutputRegex('/Renamed 2 Ringotel.*Review 1 unused org_id.*Renamed 0 Ringotel/s');
        $update = new Update239();
        $this->assertTrue($update->apply());
        $this->assertEquals($expected, $rows());
        $this->assertTrue($update->apply());
        $this->assertEquals($expected, $rows());
        $api = app(RingotelApiService::class);
        $this->assertSame('org-a', $api->getOrgIdByDomainUuid($active));
        $this->assertNull($api->getOrgIdByDomainUuid($disabled));
        $this->assertSame('current', $api->getOrgIdByDomainUuid($conflict));
    }

    public function test_upgrade_renames_only_stock_apps_titles_and_translations_once(): void
    {
        Process::fake();
        (new \ReflectionMethod(InstallSchema::class, 'ensureMenuSchema'))->invoke(app(InstallSchema::class));
        $old = 'Ringotel App Settings';
        $new = 'Mobile App Settings';
        $spanish = 'Ajustes de la app Ringotel';
        $expectedItems = $expectedLanguages = [];
        foreach ([
            ['en-us', '/apps', $old, $old, $new, $new],
            ['es-419', '/apps', $spanish, $spanish, 'Ajustes de la aplicación móvil', 'Ajustes de la aplicación móvil'],
            ['en-us', '/apps', 'My phones', 'Phone setup', 'My phones', 'Phone setup'],
            ['en-us', '/apps', $old, 'Custom translation', $new, 'Custom translation'],
            ['en-us', '/other', $old, $old, $old, $old],
        ] as [$locale, $link, $title, $translation, $expectedTitle, $expectedTranslation]) {
            $menu = (string) Str::uuid();
            $item = (string) Str::uuid();
            DB::table('v_menus')->insert(['menu_uuid' => $menu, 'menu_language' => $locale]);
            DB::table('v_menu_items')->insert([
                'menu_uuid' => $menu, 'menu_item_uuid' => $item,
                'menu_item_link' => $link, 'menu_item_title' => $title,
            ]);
            DB::table('v_menu_languages')->insert([
                'menu_language_uuid' => (string) Str::uuid(), 'menu_uuid' => $menu, 'menu_item_uuid' => $item,
                'menu_language' => $locale, 'menu_item_title' => $translation,
            ]);
            $expectedItems[$item] = $expectedTitle;
            $expectedLanguages[$item] = $expectedTranslation;
        }

        $this->expectOutputRegex('/Renamed 5 mobile app menu titles.*Renamed 0 mobile app menu titles/s');
        $update = new Update239();
        $this->assertTrue($update->apply());
        $this->assertTrue($update->apply());
        $this->assertEquals($expectedItems, DB::table('v_menu_items')->pluck('menu_item_title', 'menu_item_uuid')->all());
        $this->assertEquals($expectedLanguages, DB::table('v_menu_languages')->pluck('menu_item_title', 'menu_item_uuid')->all());

        $default = collect(DefaultMenu::categories())->pluck('subcategories')->flatten(1)->sole('link', '/apps');
        $this->assertSame($new, $default['title']);
        $this->assertSame(['superadmin', 'admin'], $default['groups']);
    }

    public function test_new_install_creation_and_pairing_write_only_the_provider_specific_key(): void
    {
        $domain = (string) Str::uuid();
        DB::table('v_domains')->insert(['domain_uuid' => $domain, 'domain_name' => 'example.test']);
        $this->setting($domain, 'fonimo_org_id', 'fonimo');
        $api = Mockery::mock(RingotelApiService::class)->makePartial();
        $api->shouldReceive('createOrganization')->once()->andReturn(['id' => 'created']);
        $request = Mockery::mock(StoreRingotelOrganizationRequest::class);
        $request->shouldReceive('validated')->once()->andReturn([
            'domain_uuid' => $domain, 'dont_send_user_credentials' => 'false',
        ]);
        $controller = new AppsController();
        $this->assertNull($api->getOrgIdByDomainUuid($domain));
        $this->assertSame(201, $controller->createOrganization($request, $api)->getStatusCode());
        $this->assertSame('created', $api->getOrgIdByDomainUuid($domain));
        $settings = DB::table('v_domain_settings')->where('domain_uuid', $domain)
            ->where('domain_setting_category', 'app shell')->where('domain_setting_subcategory', 'ringotel_org_id');
        $id = $settings->sole()->domain_setting_uuid;

        $pair = PairRingotelOrganizationRequest::create('/', 'POST', ['domain_uuid' => $domain, 'org_id' => 'paired']);
        $this->assertSame(200, $controller->pairOrganization($pair)->getStatusCode());
        $this->assertSame($id, $settings->sole()->domain_setting_uuid);
        $this->assertSame('paired', $api->getOrgIdByDomainUuid($domain));
        $this->assertDatabaseMissing('v_domain_settings', ['domain_setting_subcategory' => 'org_id']);
        $this->assertDatabaseHas('v_domain_settings', ['domain_setting_subcategory' => 'fonimo_org_id', 'domain_setting_value' => 'fonimo']);
        $matched = $api->matchLocalDomains(collect([(object) ['id' => 'paired']]));
        $this->assertSame($domain, $matched->sole()->domain_uuid);

        $job = new ProcessRingotelWebhookJob(new WebhookCall());
        $lookup = new \ReflectionMethod($job, 'getMobileAppDomainConfig');
        $this->assertSame($domain, $lookup->invoke($job, 'paired')->domain_uuid);
        Http::assertNothingSent();
    }

    public function test_ringotel_details_can_retry_an_empty_lookup_without_changing_either_provider(): void
    {
        config(['cache.default' => 'array', 'ringotel.url' => 'https://ringotel.test', 'ringotel.token' => 'test-token']);
        Cache::put('ringotel_regions', [['value' => '1', 'name' => 'Test region']]);
        $domain = (string) Str::uuid();
        DB::table('v_domains')->insert(['domain_uuid' => $domain, 'domain_name' => 'office.test']);
        $org = '17519332384825704426';
        $this->setting($domain, 'ringotel_org_id', $org);
        $this->setting($domain, 'fonimo_org_id', (string) Str::uuid());
        $settings = fn () => DB::table('v_domain_settings')->orderBy('domain_setting_uuid')->get()->all();
        $before = $settings();
        request()->merge(['item_uuid' => $domain]);
        $controller = new AppsController();
        $api = app(RingotelApiService::class);
        Http::fakeSequence()
            ->push(['result' => []])
            ->push(['result' => [
                'id' => $org, 'name' => 'Office', 'domain' => 'office', 'packageid' => 2, 'region' => '1',
            ]])
            ->push(['result' => [[
                'id' => 'branch-1', 'accountid' => $org, 'address' => 'sip.office.test', 'created' => 123,
                'domain' => 'office', 'name' => 'Office SIP', 'status' => 1,
            ]]]);

        $unavailable = $controller->getItemOptions($api);
        $this->assertSame(422, $unavailable->getStatusCode());
        $this->assertStringContainsString($org, $unavailable->getData(true)['errors']['organization'][0]);
        Http::assertSentCount(1);

        $details = $controller->getItemOptions($api);
        $this->assertSame($org, $details['orgId']);
        $this->assertSame('Office', $details['organization']->name);
        $this->assertNull($details['organization']->created);
        $this->assertSame('branch-1', $details['connections']->sole()->id);
        $this->assertEquals($before, $settings());
        Http::assertSentInOrder([
            fn ($request) => $request['method'] === 'getOrganization' && $request['params']['id'] === $org,
            fn ($request) => $request['method'] === 'getOrganization' && $request['params']['id'] === $org,
            fn ($request) => $request['method'] === 'getBranches' && $request['params']['orgid'] === $org,
        ]);
    }

    public function test_ringotel_rejects_an_organization_with_a_different_id(): void
    {
        config(['ringotel.url' => 'https://ringotel.test', 'ringotel.token' => 'test-token']);
        Http::fakeSequence()->push(['result' => [
            'id' => '17519332384825704427', 'name' => 'Other', 'domain' => 'other', 'packageid' => 1, 'region' => '1',
        ]]);
        $this->expectException(\UnexpectedValueException::class);
        app(RingotelApiService::class)->getOrganization('17519332384825704426');
    }
}
