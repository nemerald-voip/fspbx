<?php

namespace Tests\Feature;

use App\Console\Commands\Updates\Update213;
use App\Http\Controllers\DialplanTemplateController;
use App\Models\DialplanTemplate;
use App\Models\Domain;
use App\Models\User;
use App\Services\DialplanProvisioningService;
use App\Services\DialplanService;
use App\Services\DialplanTemplateCatalog;
use App\Services\Install\InstallSchema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class DialplanTemplatesTest extends TestCase
{
    private string $directory;
    private const TENANT = '020_domain-variables.xml';
    private const SHARED = '018_global-variables.xml';
    private const STATUS_MIGRATION = 'migrations/2026_12_10_000001_add_enabled_to_dialplan_templates.php';

    protected function setUp(): void
    {
        parent::setUp();
        $lab = getenv('FSPBX_INSTALL_LAB');
        if (! $lab) {
            $this->markTestSkipped('Run bash tests/Feature/run-fresh-install-lab.sh for disposable PostgreSQL.');
        }
        $this->assertSame($lab, config('database.connections.pgsql.host'));
        $schema = 'dialplan_test_'.bin2hex(random_bytes(8));
        config([
            'database.default' => 'pgsql',
            'database.connections.pgsql.database' => 'dialplan_test',
            'database.connections.pgsql.search_path' => [$schema, 'public'],
        ]);
        DB::purge('pgsql');
        $this->assertSame($lab.'/data', DB::scalar('SHOW data_directory'));
        DB::statement("CREATE SCHEMA $schema");
        $this->beforeApplicationDestroyed(fn () => DB::statement("DROP SCHEMA $schema CASCADE"));

        $this->directory = sys_get_temp_dir().'/dialplan-templates-'.Str::uuid();
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($this->directory));
        $this->app->usePublicPath($this->directory);
        $this->app->useStoragePath($this->directory.'/storage');
        app(InstallSchema::class)->ensureDialplansSchema();
        $this->partialMock(DialplanService::class)->shouldReceive('clearDialplanCache')->andReturnNull();
    }

    private function migrate(): void
    {
        (require database_path('migrations/2026_12_08_000001_create_dialplan_templates.php'))->up();
        (require database_path(self::STATUS_MIGRATION))->up();
    }

    private function domain(): Domain
    {
        $domain = new Domain(['domain_name' => 'tenant.example']);
        $domain->domain_uuid = (string) Str::uuid();
        return $domain;
    }

    private function source(string $name): string
    {
        return File::get(resource_path('dialplans/templates/'.$name));
    }

    public function test_migration_creates_an_empty_catalog_and_rolls_back(): void
    {
        $this->assertFalse(Schema::hasTable('dialplan_templates'));
        $this->migrate();
        $columnDefault = "SELECT column_default FROM information_schema.columns WHERE table_schema = current_schema()
            AND table_name = 'dialplan_templates' AND column_name = 'template_uuid'";
        $this->assertSame('uuid_generate_v4()', DB::scalar($columnDefault));
        $this->assertTrue(Schema::hasColumns('dialplan_templates', ['name', 'dialplan_order']));
        $this->assertDatabaseCount('dialplan_templates', 0);
        $this->assertTrue(Schema::hasColumn('v_dialplans', 'template_signature'));

        $migration = require database_path('migrations/2026_12_08_000001_create_dialplan_templates.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('dialplan_templates'));
        $this->assertFalse(Schema::hasColumn('v_dialplans', 'template_signature'));
    }

    public function test_independent_inserts_get_database_assigned_ids_and_deduplicate_by_template_identity(): void
    {
        $this->migrate();
        app(DialplanTemplateCatalog::class)->ensureSeeded();
        $first = DialplanTemplate::where('name', 'domain-variables')->sole();
        $attributes = $first->only(['template_key', 'name', 'dialplan_order', 'type', 'content']);
        $secondId = DB::table('dialplan_templates')->insertGetId($attributes + ['created_at' => now()->addMinute()], 'template_uuid');
        $this->assertTrue(Str::isUuid($secondId));
        $this->assertNotSame($first->getKey(), $secondId);
        $this->assertSame(1, app(DialplanTemplateCatalog::class)->deduplicate());
        $this->assertSame($first->getKey(), DialplanTemplate::where('name', 'domain-variables')->sole()->getKey());
    }

    public function test_an_interrupted_import_rolls_back_and_blocks_incomplete_tenant_creation(): void
    {
        $this->migrate();
        app(InstallSchema::class)->ensureDomainsSchema();
        $catalog = app(DialplanTemplateCatalog::class);
        $legacy = public_path(DialplanTemplateCatalog::LEGACY_DIRECTORY);
        File::ensureDirectoryExists($legacy);
        $custom = ['type' => 'custom', 'name' => 'local', 'content' => '<extension name="local"/>'];
        File::put($legacy.'/local.xml', $custom['content']);
        DB::statement("ALTER TABLE dialplan_templates ADD CONSTRAINT reject_local CHECK (name <> 'local')");
        try {
            $this->domain()->save();
            $this->fail('The tenant was created before the catalog was ready.');
        } catch (\Illuminate\Database\QueryException $exception) {
            $this->assertSame('23514', $exception->getCode());
        }
        $this->assertDatabaseMissing('v_domains', ['domain_name' => 'tenant.example']);
        $this->assertDatabaseCount('dialplan_templates', 0);
        DB::statement('ALTER TABLE dialplan_templates DROP CONSTRAINT reject_local');
        DB::beginTransaction();
        $catalog->ensureSeeded();
        DB::rollBack();
        $this->assertDatabaseCount('dialplan_templates', 0);
        $catalog->ensureSeeded();
        $this->assertDatabaseHas('dialplan_templates', $custom);
    }

    public function test_first_import_uses_only_shipped_defaults_when_the_legacy_folder_was_removed(): void
    {
        $legacy = public_path(DialplanTemplateCatalog::LEGACY_DIRECTORY);
        File::ensureDirectoryExists($legacy);
        File::put($legacy.'/custom.xml', '<extension name="site-only"/>');
        $this->migrate();
        File::deleteDirectory($legacy);

        $this->artisan('dialplan:templates:seed')->assertSuccessful();
        $this->assertSame(32, DialplanTemplate::where('type', 'default')->count());
        $this->assertSame(0, DialplanTemplate::where('type', 'custom')->count());
        $this->assertDirectoryDoesNotExist($legacy);

        File::ensureDirectoryExists($legacy);
        File::put($legacy.'/custom.xml', '<extension name="site-only"/>');
        $this->artisan('dialplan:templates:seed')->assertSuccessful();
        $this->assertDatabaseMissing('dialplan_templates', ['name' => 'site-only']);
    }

    public function test_pending_pickup_update_refreshes_the_old_folder_before_migration(): void
    {
        $legacy = public_path(DialplanTemplateCatalog::LEGACY_DIRECTORY);
        File::ensureDirectoryExists($legacy);
        $pickup = '230_group-intercept.xml';
        File::copy(base_path('tests/Fixtures/dialplans/'.$pickup), $legacy.'/'.$pickup);
        $custom = str_replace('name="domain-variables"', 'name="site-variables"', $this->source(self::TENANT));
        File::put($legacy.'/'.self::TENANT, $custom);
        $update = new class extends Update213 {
            public function removeLegacyQueueServices(): bool { return true; }
            protected function reloadXml(): void {}
        };
        $this->assertTrue($update->apply());
        $this->assertSame($this->source($pickup), File::get($legacy.'/'.$pickup));
        $this->assertSame($this->source('290_intercept-ext.xml'), File::get($legacy.'/290_intercept-ext.xml'));
        $this->assertSame($custom, File::get($legacy.'/'.self::TENANT));

        $this->migrate();
        $domain = $this->domain();
        app(DialplanProvisioningService::class)->bootstrapForDomain($domain);
        $this->assertSame('site-variables', DialplanTemplate::where('type', 'custom')->sole()->name);
        $this->assertSame($this->source($pickup), DialplanTemplate::where('name', 'group-intercept')->sole()->content);
        $this->assertStringContainsString('intercept.lua', DB::table('v_dialplans')->where('domain_uuid', $domain->domain_uuid)
            ->where('dialplan_name', 'group-intercept')->sole()->dialplan_xml);
    }

    public function test_historical_additions_and_removals_are_scoped_to_an_installed_legacy_catalog(): void
    {
        $legacy = public_path(DialplanTemplateCatalog::LEGACY_DIRECTORY);
        $catalog = app(DialplanTemplateCatalog::class);
        $name = '009_agent_call_track.xml';
        $retired = '560_extension_queue.xml';
        $catalog->copyToLegacy([$name], onlyMissing: true);
        $this->assertSame(0, $catalog->removeFromLegacy([$retired]));
        $this->assertDirectoryDoesNotExist($legacy);

        File::ensureDirectoryExists($legacy);
        $catalog->copyToLegacy([$name], onlyMissing: true);
        $this->assertSame($this->source($name), File::get($legacy.'/'.$name));
        File::put($legacy.'/'.$name, '<extension name="local-agent-tracking"/>');
        $catalog->copyToLegacy([$name], onlyMissing: true);
        $this->assertSame('<extension name="local-agent-tracking"/>', File::get($legacy.'/'.$name));
        File::copy(base_path('tests/Fixtures/dialplans/'.$retired), $legacy.'/'.$retired);
        $this->assertSame(1, $catalog->removeFromLegacy([$retired]));
        $this->assertSame(0, $catalog->removeFromLegacy([$retired]));
        $this->assertFileDoesNotExist($legacy.'/'.$retired);
    }

    #[\PHPUnit\Framework\Attributes\TestWith([false])]
    #[\PHPUnit\Framework\Attributes\TestWith([true])]
    public function test_old_stock_uses_current_defaults_and_edits_to_the_same_files_survive(bool $edited): void
    {
        $legacy = public_path(DialplanTemplateCatalog::LEGACY_DIRECTORY);
        File::ensureDirectoryExists($legacy);
        $pickup = '230_group-intercept.xml';
        $fifo = '560_extension_queue.xml';
        foreach ([$pickup, $fifo] as $name) {
            File::copy(base_path('tests/Fixtures/dialplans/'.$name), $legacy.'/'.$name);
            if ($edited) {
                File::append($legacy.'/'.$name, '<!-- site edit -->');
            }
        }
        $this->migrate();
        $this->artisan('dialplan:templates:seed')->assertSuccessful();
        $this->assertSame($this->source($pickup), DialplanTemplate::where('type', 'default')->where('name', 'group-intercept')->sole()->content);
        if (! $edited) {
            $this->assertSame(0, DialplanTemplate::where('type', 'custom')->count());
            $this->assertDatabaseMissing('dialplan_templates', ['name' => 'extension_queue']);
            return;
        }
        foreach ([$pickup => 'group-intercept', $fifo => 'extension_queue'] as $filename => $name) {
            $custom = DialplanTemplate::where('type', 'custom')->where('name', $name)->sole();
            $this->assertSame(File::get(base_path('tests/Fixtures/dialplans/'.$filename)).'<!-- site edit -->', $custom->content);
        }
    }

    public function test_even_one_existing_custom_record_skips_the_entire_legacy_import(): void
    {
        $legacy = public_path(DialplanTemplateCatalog::LEGACY_DIRECTORY);
        File::ensureDirectoryExists($legacy);
        File::put($legacy.'/secondary.xml', '<extension name="secondary"/>');
        $this->migrate();
        DialplanTemplate::create(['type' => 'custom', 'template_key' => 'first', 'name' => 'first', 'content' => '<extension name="first"/>']);
        $catalog = app(DialplanTemplateCatalog::class);
        $this->assertSame(0, $catalog->ensureSeeded());
        $this->assertDatabaseCount('dialplan_templates', 1);
        $this->artisan('dialplan:templates:seed')->assertSuccessful();
        $this->assertSame(32, DialplanTemplate::where('type', 'default')->count());
        $this->assertSame('first', DialplanTemplate::where('type', 'custom')->sole()->name);
    }

    public function test_one_time_import_and_subsequent_tenant_creation(): void
    {
        $legacy = public_path('app/dialplans/resources/switch/conf/dialplan');
        File::ensureDirectoryExists($legacy);
        $custom = str_replace('name="domain-variables"', 'name="site-variables"', $this->source(self::TENANT));
        File::put($legacy.'/'.self::TENANT, $custom);
        File::put($legacy.'/250_custom.xml', '<extension name="site-extra" context="${domain_name}"><condition/></extension>');
        File::put($legacy.'/malformed.xml', '<bad');
        File::put($legacy.'/shared.xml', '<extension name="local-shared" global="true"/>');
        $this->artisan('dialplan:templates:seed')->assertSuccessful();
        $this->migrate();
        $this->assertDatabaseCount('dialplan_templates', 0);
        $this->assertDatabaseCount('v_dialplans', 0);
        $service = app(DialplanProvisioningService::class);
        $first = $this->domain();
        Log::spy();
        $service->bootstrapForDomain($first);
        Log::shouldHaveReceived('warning')->with('Skipped malformed.xml. Expected a dialplan XML extension.')->once();
        Log::shouldHaveReceived('warning')->with('Review shared dialplan shared.xml in Dialplan Manager.')->once();
        $this->assertSame(32, DialplanTemplate::where('type', 'default')->count());
        $this->assertSame(2, DialplanTemplate::where('type', 'custom')->count());
        $service->bootstrapForDomain($first);
        $this->assertDatabaseCount('v_dialplans', 33);
        $this->assertDatabaseHas('v_dialplans', ['domain_uuid' => $first->domain_uuid, 'dialplan_name' => 'site-variables']);
        $this->assertDatabaseHas('v_dialplans', ['domain_uuid' => $first->domain_uuid, 'dialplan_name' => 'site-extra', 'dialplan_order' => 250]);

        $stock = DialplanTemplate::where('type', 'default')->where('name', 'domain-variables')->sole();
        $stock->update(['content' => 'outdated', 'dialplan_order' => 99]);
        $this->artisan('dialplan:templates:seed')->assertSuccessful();
        $this->assertSame($this->source(self::TENANT), $stock->refresh()->content);
        $this->assertSame(20, $stock->dialplan_order);
        $this->assertSame($custom, DialplanTemplate::where('type', 'custom')->where('name', 'site-variables')->sole()->content);
        DialplanTemplate::where('type', 'custom')->where('name', 'site-variables')->delete();
        $this->artisan('dialplan:templates:seed')->assertSuccessful();
        $this->assertSame(0, app(DialplanTemplateCatalog::class)->ensureSeeded(refreshDefaults: true));
        $next = $this->domain();
        $service->bootstrapForDomain($next);
        $this->assertDatabaseHas('v_dialplans', ['domain_uuid' => $next->domain_uuid, 'dialplan_name' => 'domain-variables']);
        $this->assertDatabaseHas('v_dialplans', ['domain_uuid' => $first->domain_uuid, 'dialplan_name' => 'site-variables']);
        $this->assertDatabaseMissing('v_dialplans', ['domain_uuid' => null]);
    }

    public function test_import_preserves_route_order_and_uses_the_filename_for_missing_metadata(): void
    {
        $legacy = public_path(DialplanTemplateCatalog::LEGACY_DIRECTORY);
        File::ensureDirectoryExists($legacy);
        File::put($legacy.'/075_After hours.xml', '<extension/>');
        File::put($legacy.'/180_site.xml', '<extension name="Site route" order="0"/>');
        $this->migrate();
        $domain = $this->domain();
        app(DialplanProvisioningService::class)->bootstrapForDomain($domain);

        foreach (['After hours' => 75, 'Site route' => 0, 'domain-variables' => 20, 'valet_park_in' => 470] as $name => $order) {
            $this->assertDatabaseHas('dialplan_templates', ['name' => $name, 'dialplan_order' => $order]);
            $this->assertDatabaseHas('v_dialplans', [
                'domain_uuid' => $domain->domain_uuid, 'dialplan_name' => $name, 'dialplan_order' => $order,
            ]);
        }
        $orders = app(DialplanTemplateCatalog::class)->effective()->pluck('dialplan_order');
        $this->assertSame($orders->sort()->values()->all(), $orders->all());
    }

    public function test_default_template_flag_applies_to_new_accounts_and_survives_a_refresh(): void
    {
        // Upgrade a populated catalog, including an account created before the flag existed.
        (require database_path('migrations/2026_12_08_000001_create_dialplan_templates.php'))->up();
        $service = app(DialplanProvisioningService::class);
        $existing = $this->domain();
        $service->bootstrapForDomain($existing);
        $migration = require database_path(self::STATUS_MIGRATION);
        $migration->up();
        $default = DialplanTemplate::where('name', 'domain-variables')->sole();
        $this->assertTrue($default->enabled);
        $this->actingAs((new User)->forceFill(['user_uuid' => (string) Str::uuid(), 'domain_uuid' => $existing->domain_uuid]));
        $this->withSession(['user.groups' => [(object) ['group_name' => 'superadmin', 'group_level' => 80]], 'domain.language.code' => 'en-us']);
        $url = route('dialplan-templates.new-account-status', $default);
        $this->patchJson($url, ['enabled' => 'invalid'])->assertUnprocessable()->assertJsonValidationErrors('enabled');
        $this->patchJson($url, ['enabled' => false, 'content' => 'ignored'])->assertOk()->assertJsonPath('enabled', false);
        $migration->up();
        $this->assertFalse($default->refresh()->enabled);
        $this->assertSame($this->source(self::TENANT), $default->refresh()->content);
        $this->artisan('dialplan:templates:seed')->assertSuccessful();
        $this->getJson(route('dialplan-templates.data', ['filter' => ['name' => 'domain-variables']]))
            ->assertOk()->assertJsonPath('data.0.enabled', false);

        $next = $this->domain();
        $service->bootstrapForDomain($next);
        $route = ['app_uuid' => $default->template_key];
        $this->assertDatabaseMissing('v_dialplans', $route + ['domain_uuid' => $next->domain_uuid]);
        $this->assertDatabaseHas('v_dialplans', $route + ['domain_uuid' => $existing->domain_uuid]);
        $this->assertDatabaseHas('v_dialplans', ['domain_uuid' => $next->domain_uuid, 'dialplan_name' => 'group-intercept']);

        $this->postJson(route('dialplan-templates.store'), [
            'base_template_key' => $default->template_key, 'name' => 'Custom variables',
            'content' => str_replace('name="domain-variables"', 'name="custom-variables"', $default->content),
        ])->assertOk();
        $custom = DialplanTemplate::where('type', 'custom')->sole();
        $this->patchJson(route('dialplan-templates.new-account-status', $custom), ['enabled' => false])->assertForbidden();
        $overridden = $this->domain();
        $service->bootstrapForDomain($overridden);
        $this->assertDatabaseHas('v_dialplans', $route + ['domain_uuid' => $overridden->domain_uuid, 'dialplan_name' => 'custom-variables']);
        $this->deleteJson(route('dialplan-templates.destroy', $custom))->assertOk();
        $this->assertFalse(app(DialplanTemplateCatalog::class)->effective()->contains('template_key', $default->template_key));

        $this->patchJson($url, ['enabled' => true])->assertOk()->assertJsonPath('enabled', true);
        $restored = $this->domain();
        $service->bootstrapForDomain($restored);
        $this->assertDatabaseHas('v_dialplans', $route + ['domain_uuid' => $restored->domain_uuid, 'dialplan_name' => 'domain-variables']);
        $this->assertDatabaseMissing('v_dialplans', $route + ['domain_uuid' => $next->domain_uuid]);

        app(InstallSchema::class)->ensureUsersSchema();
        $this->withSession(['user.groups' => []]);
        $this->patchJson($url, ['enabled' => false])->assertForbidden();
        $this->assertTrue($default->refresh()->enabled);
        $migration->down();
        $this->assertFalse(Schema::hasColumn('dialplan_templates', 'enabled'));
    }

    public function test_custom_identity_and_read_only_default(): void
    {
        $this->migrate();
        $this->app['session']->put('user.groups', [(object) ['group_name' => 'superadmin', 'group_level' => 80]]);
        $controller = app(DialplanTemplateController::class);
        $catalog = app(DialplanTemplateCatalog::class);
        $controller->index();
        $default = DialplanTemplate::where('name', 'domain-variables')->sole();
        $request = Request::create('/', 'POST', [
            'name' => 'My domain variables',
            'base_template_key' => $default->template_key,
            'dialplan_order' => 12,
            'content' => str_replace(' app_uuid="'.$default->template_key.'"', '', $default->content),
        ]);
        $this->assertSame(200, $controller->store($request, $catalog)->getStatusCode());
        $custom = DialplanTemplate::where('type', 'custom')->sole();
        $this->assertSame($default->template_key, $custom->template_key);
        $this->assertSame(200, $controller->update(Request::create('/', 'PUT', [
            'name' => 'Office variables', 'dialplan_order' => 0, 'content' => $custom->content,
        ]), $catalog, $custom)->getStatusCode());
        $this->artisan('dialplan:templates:seed')->assertSuccessful();
        $result = $controller->data(Request::create('/', 'GET', ['filter' => ['name' => 'Office']]))->items();
        $this->assertCount(1, $result);
        $this->assertSame('Office variables', $result[0]['name']);
        $this->assertSame(0, $result[0]['dialplan_order']);
        $domain = $this->domain();
        app(DialplanProvisioningService::class)->bootstrapForDomain($domain);
        $route = DB::table('v_dialplans')->where('domain_uuid', $domain->domain_uuid)->where('app_uuid', $default->template_key)->sole();
        $this->assertSame(0, (int) $route->dialplan_order);
        $this->assertSame('domain-variables', $route->dialplan_name);
        $later = $custom->replicate();
        $later->content = 'different later XML';
        $later->save();
        $this->assertSame(33, $controller->data(Request::create('/', 'GET'))->total());
        $this->artisan('dialplan:templates:seed', ['--dedupe-only' => true])->assertSuccessful();
        $this->assertSame($custom->getKey(), DialplanTemplate::where('type', 'custom')->sole()->getKey());
        $this->assertSame(200, $controller->destroy($custom)->getStatusCode());
        $this->assertDatabaseMissing('dialplan_templates', ['template_uuid' => $custom->getKey()]);
        $this->assertSame(32, $controller->data(Request::create('/', 'GET'))->total());
        $this->assertSame(200, $controller->store($request, $catalog)->getStatusCode());
        $this->assertNotSame($custom->getKey(), DialplanTemplate::where('type', 'custom')->sole()->getKey());
        try {
            $controller->update($request, $catalog, $default);
            $this->fail('The shipped row must be read-only.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->app['session']->forget('user.groups');
        $this->expectException(HttpException::class);
        $controller->store($request, $catalog);
    }

    public function test_database_only_template_keeps_its_identity_when_renamed(): void
    {
        $this->migrate();
        $this->app['session']->put('user.groups', [(object) ['group_name' => 'superadmin', 'group_level' => 80]]);
        $controller = app(DialplanTemplateController::class);
        $catalog = app(DialplanTemplateCatalog::class);
        $request = Request::create('/', 'POST', ['name' => 'Night service', 'content' => '<extension order="80"/>']);
        $controller->store($request, $catalog);
        $custom = DialplanTemplate::where('type', 'custom')->sole();
        $key = $custom->template_key;
        $this->assertSame(80, $custom->dialplan_order);
        $controller->update(Request::create('/', 'PUT', [
            'name' => 'Night service west', 'content' => $custom->content, 'dialplan_order' => 70,
        ]), $catalog, $custom);
        $controller->store($request, $catalog);
        $this->assertSame($key, $custom->refresh()->template_key);
        $this->assertNotSame($key, DialplanTemplate::where('name', 'Night service')->sole()->template_key);
        $domain = $this->domain();
        app(DialplanProvisioningService::class)->bootstrapForDomain($domain);
        $this->assertDatabaseHas('v_dialplans', [
            'domain_uuid' => $domain->domain_uuid, 'dialplan_name' => 'Night service west', 'dialplan_order' => 70,
        ]);
        $xml = DB::table('v_dialplans')->where('domain_uuid', $domain->domain_uuid)->where('app_uuid', $key)->value('dialplan_xml');
        $this->assertSame('Night service west', (string) simplexml_load_string($xml)['name']);
    }

    public function test_shared_release_only_updates_previous_stock_and_preserves_the_route_uuid(): void
    {
        $this->migrate();
        $domain = $this->domain();
        $service = app(DialplanProvisioningService::class);
        $old = str_replace('name="global-variables"', 'name="previous-global-variables"', $this->source(self::SHARED));
        File::ensureDirectoryExists($this->directory);
        $file = $this->directory.'/previous.xml';
        File::put($file, $old);
        $service->importTemplates($domain, [$file]);
        $routes = DB::table('v_dialplans');
        $uuid = $routes->value('dialplan_uuid');
        $route = DB::table('v_dialplans')->where('dialplan_uuid', $uuid);
        $service->applySharedTemplate($domain, self::SHARED, $old);
        $this->assertSame('global-variables', $route->value('dialplan_name'));
        $this->assertStringContainsString($uuid, $route->value('dialplan_xml'));

        (clone $route)->update(['dialplan_enabled' => 'false']);
        $service->applySharedTemplate($domain, self::SHARED, $this->source(self::SHARED));
        $this->assertSame('false', $route->first()->dialplan_enabled);
        (clone $route)->update(['dialplan_enabled' => 'true']);
        $details = DB::table('v_dialplan_details')->where('dialplan_uuid', $uuid);
        (clone $details)->update(['dialplan_detail_data' => 'administrator edit']);
        $service->applySharedTemplate($domain, self::SHARED, $this->source(self::SHARED));
        $this->assertSame('administrator edit', $details->value('dialplan_detail_data'));
        $route->delete();
        $service->applySharedTemplate($domain, self::SHARED, $old);
        $this->assertSame(0, $routes->count());
    }

    public function test_duplicate_injected_shared_routes_and_their_children_are_removed_together(): void
    {
        $this->migrate();
        $service = app(DialplanProvisioningService::class);
        $domain = $this->domain();
        $service->applySharedTemplate($domain, self::SHARED);
        $original = DB::table('v_dialplans')->sole();
        $details = DB::table('v_dialplan_details')->count();
        DB::table('v_dialplans')->delete();
        $service->applySharedTemplate($domain, self::SHARED);
        DB::table('v_dialplans')->insert((array) $original);
        $this->assertSame(1, $service->deduplicateShared());
        $this->assertSame(0, $service->deduplicateShared());
        $this->assertDatabaseCount('v_dialplans', 1);
        $this->assertDatabaseCount('v_dialplan_details', $details);
        $this->assertSame($details, DB::table('v_dialplan_details')->where('dialplan_uuid', DB::table('v_dialplans')->value('dialplan_uuid'))->count());
    }
}
