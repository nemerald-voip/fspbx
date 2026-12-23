<?php

namespace Tests\Unit;

use App\Console\Commands\Updates\Update239;
use App\Http\Controllers\MobileAppSettingsController;
use App\Models\MobileAppIntegration;
use App\Services\Install\InstallSchema;
use App\Services\MobileApps\FonimoApiService;
use App\Services\MobileApps\FonimoCustomerSettings;
use App\Services\MobileApps\FonimoProvider;
use App\Services\MobileApps\MobileAppSettings;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MobileAppSettingsScreensTest extends TestCase
{
    private MobileAppSettingsController $controller;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config([
            'database.default' => 'mobile_app_screens',
            'database.connections.mobile_app_screens' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'cache.default' => 'array',
            'ringotel.token' => null,
        ]);
        DB::purge('mobile_app_screens');
        $schema = app(InstallSchema::class);
        $schema->ensureDomainsSchema();
        $schema->ensureSettingsSchema();
        Schema::create('mobile_app_users', function (Blueprint $table) {
            $table->uuid('mobile_app_user_uuid')->primary();
            $table->uuid('domain_uuid');
            $table->uuid('extension_uuid')->nullable();
            $table->string('org_id')->nullable();
            $table->string('conn_id')->nullable();
            $table->string('user_id')->nullable();
            $table->integer('status');
            $table->timestamps();
        });
        (require database_path('migrations/2026_12_16_000001_add_mobile_app_providers.php'))->up();
        session(['permissions' => collect(['default_setting_edit', 'domain_setting_edit', 'domain_all'])
            ->map(fn ($name) => (object) ['permission_name' => $name])]);
        $this->controller = app(MobileAppSettingsController::class);
    }

    protected function tearDown(): void
    {
        DB::purge('mobile_app_screens');
        parent::tearDown();
    }

    private function account(string $name): string
    {
        $id = (string) Str::uuid();
        DB::table('v_domains')->insert(['domain_uuid' => $id, 'domain_name' => $name, 'domain_enabled' => 'true']);

        return $id;
    }

    private function default(string $key, ?string $value, bool $enabled = true, string $category = 'mobile_apps'): string
    {
        $id = (string) Str::uuid();
        DB::table('v_default_settings')->insert([
            'default_setting_uuid' => $id, 'default_setting_category' => $category,
            'default_setting_subcategory' => $key, 'default_setting_name' => 'text',
            'default_setting_value' => $value, 'default_setting_enabled' => $enabled,
        ]);

        return $id;
    }

    private function stored(string $key, string $category = 'mobile_apps'): ?object
    {
        return DB::table('v_default_settings')->where('default_setting_category', $category)
            ->where('default_setting_subcategory', $key)->first();
    }

    private function save(string $scope, array $values): void
    {
        $this->controller->saveSettings(Request::create('/', 'PUT', $values), $scope);
    }

    private function errors(callable $callback): array
    {
        try {
            $callback();
        } catch (ValidationException $error) {
            return $error->errors();
        }
        $this->fail('Expected a validation error.');
    }

    public function test_shared_settings_write_defaults_and_refuse_an_unconnected_default_app(): void
    {
        $this->default('mobile_app_users', '3', false, 'limit');
        $form = $this->controller->settings('shared')->getData(true);
        $this->assertSame(['new_users', 'welcome_email', 'user_limit'], array_column($form['sections'], 'name'));
        $this->assertSame(['mobile_app_provider' => 'ringotel', 'dont_send_user_credentials' => false,
            'mobile_app_users' => '', 'mobile_app_users_limit_error' => ''], $form['values']);

        $this->assertArrayHasKey('mobile_app_provider', $this->errors(fn () => $this->save('shared', ['mobile_app_provider' => 'fonimo'])));
        $this->assertNull($this->stored('mobile_app_provider'));

        $this->save('shared', ['mobile_app_provider' => 'ringotel', 'dont_send_user_credentials' => true,
            'mobile_app_users' => '25', 'mobile_app_users_limit_error' => 'Ask your reseller.']);
        $this->assertSame('true', $this->stored('dont_send_user_credentials')->default_setting_value);
        // get_limit_setting() and get_domain_setting() read these rows; they compare booleans as text, which SQLite cannot.
        $limit = $this->stored('mobile_app_users', 'limit');
        $this->assertSame(['25', true], [$limit->default_setting_value, (bool) $limit->default_setting_enabled]);
        $message = $this->stored('mobile_app_users_limit_error', 'limit');
        $this->assertSame(['Ask your reseller.', true], [$message->default_setting_value, (bool) $message->default_setting_enabled]);

        // Clearing a limit turns the row off instead of storing a blank value.
        $this->save('shared', ['mobile_app_users' => '', 'mobile_app_users_limit_error' => '']);
        $this->assertFalse((bool) $this->stored('mobile_app_users', 'limit')->default_setting_enabled);
        $this->assertFalse((bool) $this->stored('mobile_app_users_limit_error', 'limit')->default_setting_enabled);
        $this->assertSame('', $this->controller->settings('shared')->getData(true)['values']['mobile_app_users']);
    }

    public function test_ringotel_settings_keep_secrets_codec_order_and_custom_pages(): void
    {
        $this->default('ringotel_api_token', 'very-secret-token');
        $this->default('codec_priority', 'Opus, G.722');
        $this->default('opus_enabled', 'true');
        $this->default('g711u_enabled', 'false');
        $this->default('ringotel_conn_protocol', 'sips');
        $form = $this->controller->settings('ringotel')->getData(true);
        $this->assertStringNotContainsString('very-secret-token', json_encode($form));
        $token = collect($form['sections'])->flatMap(fn ($section) => $section['fields'])->firstWhere('name', 'ringotel_api_token');
        $this->assertTrue($token['saved']);
        $this->assertSame('sips', $form['values']['ringotel_conn_protocol']);
        $this->assertSame(['Opus', 'G.722', 'G.711 Ulaw', 'G.711 Alaw', 'G.729'], array_column($form['values']['codecs'], 'name'));
        $this->assertSame([true, false], array_column(array_slice($form['values']['codecs'], 0, 2), 'enabled'));

        $errors = $this->errors(fn () => $this->save('ringotel', ['custom_web_pages' => [['title' => 'CRM', 'url' => 'javascript:alert(1)']]]));
        $this->assertArrayHasKey('custom_web_pages.0.url', $errors);

        $codecs = array_map(fn ($name) => ['name' => $name, 'enabled' => $name === 'G.729'],
            ['G.729', 'G.711 Alaw', 'G.711 Ulaw', 'G.722', 'Opus']);
        $this->save('ringotel', [
            'ringotel_api_token' => '',
            'codecs' => $codecs,
            'custom_web_pages' => [['title' => 'CRM', 'url' => 'https://crm.example.test/?user=$userid$']],
            'allow_video_calls' => false,
            'ringotel_proxy' => ' proxy.example.test:5060 ',
        ]);
        $this->assertSame('very-secret-token', $this->stored('ringotel_api_token')->default_setting_value);
        $this->assertSame('G.729, G.711 Alaw, G.711 Ulaw, G.722, Opus', $this->stored('codec_priority')->default_setting_value);
        $this->assertSame(['true', 'false'], [$this->stored('g729_enabled')->default_setting_value, $this->stored('opus_enabled')->default_setting_value]);
        $this->assertSame([['title' => 'CRM', 'url' => 'https://crm.example.test/?user=$userid$']],
            json_decode($this->stored('custom_web_pages')->default_setting_value, true));
        $this->assertSame('false', $this->stored('allow_video_calls')->default_setting_value);
        $this->assertSame('proxy.example.test:5060', $this->stored('ringotel_proxy')->default_setting_value);
        $this->assertNull($this->stored('mobile_app_proxy'));
    }

    public function test_fonimo_customers_start_from_fonimo_defaults_not_ringotel_values(): void
    {
        $form = $this->controller->settings('fonimo')->getData(true);
        $api = collect($form['sections'])->sole('name', 'api');
        $this->assertSame(['fonimo_url', 'fonimo_api_key', 'fonimo_jwt'], array_column($api['fields'], 'name'));
        $domain = $this->account('fonimo.test');
        $this->default('ringotel_conn_protocol', 'sips');
        $this->default('ringotel_proxy', 'ringotel-proxy.test');
        $this->default('fonimo_default_chat_domain', 'chat.fonimo.test');
        $this->assertArrayNotHasKey('fonimo_default_chat_domain', $form['values']);
        $this->save('fonimo', ['fonimo_conn_protocol' => 'tcp', 'fonimo_proxy' => 'fonimo-proxy.test']);
        $this->assertSame('chat.fonimo.test', $this->stored('fonimo_default_chat_domain')->default_setting_value);
        $this->assertNull(MobileAppIntegration::find('fonimo'), 'Blank API fields must not create an integration.');

        $settings = $this->controller->customerSettings(Request::create('/', 'GET', ['domain_uuid' => $domain]))->getData(true)['settings'];
        $this->assertSame('', $settings['domain']);
        $this->assertSame('', $settings['sip_domain']);
        $this->assertSame('5060', $settings['port']);
        $this->assertSame('fonimo.test', $settings['realm']);
        $this->assertSame(['tcp', 'fonimo-proxy.test'], [$settings['protocol'], $settings['outbound_proxy']]);
        $this->assertArrayNotHasKey('chat_domain', $settings);

        $this->assertArrayHasKey('fonimo_conn_protocol', $this->errors(fn () => $this->save('fonimo', ['fonimo_conn_protocol' => 'sips'])));
        $errors = $this->errors(fn () => $this->save('fonimo', ['fonimo_url' => 'https://fonimo.test']));
        $this->assertSame(['fonimo_api_key'], array_keys($errors));
        $errors = $this->errors(fn () => $this->save('fonimo', ['fonimo_api_key' => 'new-key']));
        $this->assertSame(['fonimo_url'], array_keys($errors));
    }

    public function test_global_fonimo_sip_defaults_only_prefill_new_customers(): void
    {
        $new = $this->account('new.example.test');
        $existing = $this->account('existing.example.test');
        FonimoCustomerSettings::save($existing, 'company', ['sip_domain' => 'original.example.test', 'port' => '5051']);
        DB::table('v_domain_settings')->insert([
            'domain_setting_uuid' => (string) Str::uuid(), 'domain_uuid' => $new,
            'domain_setting_category' => 'provision', 'domain_setting_subcategory' => 'line_sip_port',
            'domain_setting_name' => 'text', 'domain_setting_value' => '36000', 'domain_setting_enabled' => 'true',
        ]);
        $settings = fn ($id) => $this->controller->customerSettings(
            Request::create('/', 'GET', ['domain_uuid' => $id])
        )->getData(true)['settings'];

        $defaults = ['fonimo_default_sip_domain' => 'sip.example.test', 'fonimo_default_sip_port' => '5061'];
        $this->save('fonimo', $defaults);
        $form = $this->controller->settings('fonimo')->getData(true);
        $customers = collect($form['sections'])->sole('name', 'customers');
        $this->assertSame(['fonimo_default_sip_domain', 'fonimo_default_sip_port', 'fonimo_conn_protocol', 'fonimo_proxy'],
            array_column($customers['fields'], 'name'));
        $this->assertSame($defaults, array_intersect_key($form['values'], $defaults));
        $this->assertSame('sip.example.test', $settings($new)['sip_domain']);
        $this->assertSame('5061', $settings($new)['port']);
        $this->assertSame('new.example.test', $settings($new)['realm']);
        $this->assertSame('original.example.test', $settings($existing)['sip_domain']);
        $this->assertSame('5051', $settings($existing)['port']);
        foreach ([0, 65536, '5060.5'] as $port) {
            $errors = $this->errors(fn () => $this->save('fonimo', ['fonimo_default_sip_port' => $port]));
            $this->assertArrayHasKey('fonimo_default_sip_port', $errors);
        }
        $this->save('fonimo', ['fonimo_default_sip_domain' => null, 'fonimo_default_sip_port' => null]);
        $this->assertSame('', $settings($new)['sip_domain']);
        $this->assertSame('36000', $settings($new)['port']);
        Http::assertNothingSent();
    }

    public function test_fonimo_login_domain_and_required_contact_fields_are_checked_before_sending_json(): void
    {
        $this->save('fonimo', ['fonimo_url' => 'https://fonimo.test', 'fonimo_api_key' => 'test-key']);
        $domain = $this->account('office.example.test');
        $fields = [
            'domain_uuid' => $domain, 'external_id' => 'ignore-this', 'domain' => 'abc123',
            'company_name' => 'Example', 'first_name' => 'Ada', 'last_name' => 'Lovelace',
            'username' => 'account', 'password' => 'Example@123', 'company_email' => 'ada@example.test',
            'sip_domain' => 'office.example.test:5051', 'port' => 5060, 'protocol' => 'udp',
            'outbound_proxy' => null, 'chat_domain' => 'stale-form.example.test',
        ];
        $send = fn (array $values) => $this->controller->customer(
            Request::create('/', 'POST', $values + $fields), app(FonimoApiService::class)
        );
        foreach (['', 'abc12', 'Abc123', 'abc.123', 'abc-123', 'abc_123', str_repeat('a', 31)] as $invalid) {
            $this->assertArrayHasKey('domain', $this->errors(fn () => $send(['domain' => $invalid])));
        }
        $errors = $this->errors(fn () => $send(['company_email' => '', 'last_name' => '']));
        $this->assertArrayHasKey('last_name', $errors);
        $this->assertArrayHasKey('company_email', $errors);
        $errors = $this->errors(fn () => $send(['username' => '', 'password' => '']));
        $this->assertEqualsCanonicalizing(['username', 'password'], array_keys($errors));
        Http::assertNothingSent();

        $second = $this->account('other.example.test');
        Http::fakeSequence()->push(['data' => ['uuid' => (string) Str::uuid()]], 201)
            ->push(['data' => ['uuid' => (string) Str::uuid()]], 201);
        foreach ([$domain => 'abc123', $second => str_repeat('a', 30)] as $id => $login) {
            $send(['domain_uuid' => $id, 'domain' => $login]);
            Http::assertSent(fn ($request) => $request->isJson() && $request['domain'] === $login
                && $request['external_id'] === $id && $request['sip_domain'] === 'office.example.test:5051'
                && $request['port'] === '5060' && ! array_key_exists('chat_domain', $request->data())
                && count($request->data()) === 11);
            $this->assertSame('office.example.test', FonimoCustomerSettings::sipHost(FonimoCustomerSettings::get($id)['sip_domain']));
        }
        Http::assertSentCount(2);
    }

    private function jwt(int $expires): string
    {
        $claims = json_encode(['exp' => $expires, 'sub' => 'private-subject']);

        return 'eyJhbGciOiJIUzI1NiJ9.'.rtrim(strtr(base64_encode($claims), '+/', '-_'), '=').'.signature';
    }

    public function test_fonimo_saves_rotates_and_removes_a_masked_jwt_without_losing_the_api_key(): void
    {
        $url = 'https://fonimo.test';
        $this->save('fonimo', ['fonimo_url' => $url, 'fonimo_api_key' => 'secret-key']);
        FonimoCustomerSettings::save($this->account('customer.test'), 'customer', ['sip_domain' => 'customer.test']);
        $expires = time() + 3600;
        $token = $this->jwt($expires);
        $this->save('fonimo', ['fonimo_jwt' => ' Bearer '.$token.' ', 'fonimo_api_key' => '']);
        $this->assertSame(['url' => $url, 'api_key' => 'secret-key', 'jwt' => $token], MobileAppIntegration::sole()->credentials);
        $this->assertStringNotContainsString($token, DB::table('mobile_app_integrations')->value('credentials'));
        $form = $this->controller->settings('fonimo')->getData(true);
        $api = collect($form['sections'])->sole('name', 'api');
        $field = collect($api['fields'])->sole('name', 'fonimo_jwt');
        $this->assertSame('secret', $field['type']);
        $this->assertTrue($field['saved']);
        $this->assertFalse($field['disabled']);
        $this->assertSame('', $form['values']['fonimo_jwt']);
        $this->assertFalse($form['values']['fonimo_remove_jwt']);
        $this->assertStringContainsString(gmdate('Y-m-d H:i', $expires).' UTC', $field['description']);
        $this->assertStringNotContainsString($token, json_encode($form));
        $this->assertStringNotContainsString('private-subject', json_encode($form));
        $this->save('fonimo', ['fonimo_api_key' => 'rotated', 'fonimo_jwt' => '']);
        $this->assertSame($token, MobileAppIntegration::sole()->credentials['jwt']);
        $replacement = $this->jwt($expires + 3600);
        $this->save('fonimo', ['fonimo_jwt' => $replacement]);
        $this->assertSame($replacement, MobileAppIntegration::sole()->credentials['jwt']);
        $this->save('fonimo', ['fonimo_remove_jwt' => true]);
        $this->assertSame(['url' => $url, 'api_key' => 'rotated'], MobileAppIntegration::sole()->credentials);
        Http::assertNothingSent();
    }

    public function test_fonimo_credentials_never_follow_a_server_change(): void
    {
        $this->save('fonimo', ['fonimo_url' => 'https://old.test', 'fonimo_api_key' => 'old-key', 'fonimo_jwt' => $this->jwt(time() + 3600)]);
        $this->assertArrayHasKey('fonimo_api_key', $this->errors(fn () => $this->save('fonimo', ['fonimo_url' => 'https://other.test'])));
        $token = $this->jwt(time() + 7200);
        $this->save('fonimo', ['fonimo_url' => 'https://new.test', 'fonimo_jwt' => $token]);
        $this->assertTrue(app(FonimoProvider::class)->configured());
        $this->assertSame(['url' => 'https://new.test', 'jwt' => $token], MobileAppIntegration::sole()->credentials);
        $this->assertArrayHasKey('fonimo_api_key', $this->errors(fn () => $this->save('fonimo', ['fonimo_remove_jwt' => true])));
        Http::fake(['https://new.test/customer' => Http::response(['data' => ['uuid' => 'customer']], 201)]);
        $customer = ['domain' => 'exampletest', 'external_id' => (string) Str::uuid()];
        app(FonimoApiService::class)->createCustomer($customer);
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer '.$token)
            && ! $request->hasHeader('x-api-key') && $request->data() === $customer);
        $this->save('fonimo', ['fonimo_url' => 'https://third.test', 'fonimo_api_key' => 'third-key']);
        $this->assertSame(['url' => 'https://third.test', 'api_key' => 'third-key'], MobileAppIntegration::sole()->credentials);
    }

    public function test_invalid_or_expired_replacements_keep_the_saved_fonimo_credentials(): void
    {
        $token = $this->jwt(time() + 3600);
        $this->save('fonimo', ['fonimo_url' => 'https://fonimo.test', 'fonimo_jwt' => $token]);
        foreach (['invalid', $this->jwt(time() - 60), $token."\r\nX-Test: injected"] as $invalid) {
            $errors = $this->errors(fn () => $this->save('fonimo', ['fonimo_jwt' => $invalid]));
            $this->assertArrayHasKey('fonimo_jwt', $errors);
            $this->assertStringNotContainsString($invalid, json_encode($errors));
        }
        $this->assertSame($token, MobileAppIntegration::sole()->credentials['jwt']);
    }

    public function test_account_overrides_require_the_app_to_be_set_up_and_bulk_changes_skip_others(): void
    {
        $ready = $this->account('ready.test');
        $other = $this->account('other.test');
        FonimoCustomerSettings::save($ready, 'customer', ['sip_domain' => 'ready.test']);

        $errors = $this->errors(fn () => $this->controller->saveAccount(Request::create('/', 'PUT', ['provider' => 'fonimo']), $other));
        $this->assertArrayHasKey('provider', $errors);

        $this->controller->saveAccount(Request::create('/', 'PUT', ['provider' => 'fonimo', 'user_limit' => '5']), $ready);
        $details = $this->controller->account($ready)->getData(true);
        $this->assertSame(['fonimo', 5], [$details['provider_override'], $details['user_limit']]);
        $this->assertSame('5', DB::table('v_domain_settings')->where('domain_uuid', $ready)
            ->where('domain_setting_category', 'limit')->where('domain_setting_subcategory', 'mobile_app_users')
            ->value('domain_setting_value'));
        $this->assertTrue(collect($details['apps'])->firstWhere('key', 'fonimo')['set_up']);

        $this->controller->saveAccount(Request::create('/', 'PUT', ['provider' => null, 'user_limit' => null]), $ready);
        $details = $this->controller->account($ready)->getData(true);
        $this->assertSame([null, null], [$details['provider_override'], $details['user_limit']]);

        $messages = $this->controller->bulkProvider(Request::create('/', 'PUT', [
            'domain_uuids' => [$ready, $other], 'provider' => 'fonimo',
        ]))->getData(true)['messages'];
        $this->assertCount(2, $messages);
        $this->assertSame('fonimo', $this->controller->account($ready)->getData(true)['provider_override']);
        $this->assertNull($this->controller->account($other)->getData(true)['provider_override']);

        // Make default on the account screen changes only the app, never the saved limit.
        $this->controller->saveAccount(Request::create('/', 'PUT', ['provider' => null, 'user_limit' => '7']), $ready);
        $this->controller->bulkProvider(Request::create('/', 'PUT', ['domain_uuids' => [$ready], 'provider' => 'fonimo']));
        $details = $this->controller->account($ready)->getData(true);
        $this->assertSame(['fonimo', 7], [$details['provider_override'], $details['user_limit']]);

        $summary = $this->controller->summary()->getData(true);
        $this->assertSame(1, collect($summary['apps'])->firstWhere('key', 'fonimo')['accounts']);
    }

    public function test_upgrade_renames_ringotel_connection_settings_in_place(): void
    {
        Process::fake();
        $domain = (string) Str::uuid();
        $protocol = $this->default('mobile_app_conn_protocol', 'sips', false);
        $proxy = $this->default('mobile_app_proxy', 'old-proxy.test');
        $this->default('ringotel_proxy', 'current-proxy.test');
        $override = (string) Str::uuid();
        DB::table('v_domain_settings')->insert([
            'domain_setting_uuid' => $override, 'domain_uuid' => $domain, 'domain_setting_category' => 'mobile_apps',
            'domain_setting_subcategory' => 'mobile_app_conn_protocol', 'domain_setting_name' => 'text',
            'domain_setting_value' => 'sip-tcp', 'domain_setting_enabled' => true,
        ]);

        $this->expectOutputRegex('/Renamed 2 mobile_app_conn_protocol.*Review 1 unused mobile_app_proxy.*Renamed 0 mobile_app_conn_protocol/s');
        $update = new Update239();
        $this->assertTrue($update->apply());
        $this->assertTrue($update->apply());

        $row = DB::table('v_default_settings')->where('default_setting_uuid', $protocol)->first();
        $this->assertSame(['ringotel_conn_protocol', 'sips'], [$row->default_setting_subcategory, $row->default_setting_value]);
        $this->assertFalse((bool) $row->default_setting_enabled);
        $this->assertSame('mobile_app_proxy', DB::table('v_default_settings')->where('default_setting_uuid', $proxy)->value('default_setting_subcategory'));
        $this->assertSame('current-proxy.test', MobileAppSettings::value('ringotel_proxy'));
        $this->assertSame('ringotel_conn_protocol', DB::table('v_domain_settings')->where('domain_setting_uuid', $override)->value('domain_setting_subcategory'));
    }
}
