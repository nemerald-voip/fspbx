<?php

namespace Tests\Unit;

use App\Http\Controllers\AppsController;
use App\Http\Controllers\AppsCredentialsController;
use App\Http\Controllers\MobileAppSettingsController;
use App\Jobs\SendAppCredentials;
use App\Jobs\UpdateAppSettings;
use App\Mail\FonimoCredentials;
use App\Models\Extensions;
use App\Models\MobileAppIntegration;
use App\Models\MobileAppUsers;
use App\Services\MobileApps\FonimoApiService;
use App\Services\MobileApps\FonimoCustomerSettings;
use App\Services\MobileApps\FonimoCustomerTrace;
use App\Services\MobileApps\FonimoExtensionCapture;
use App\Services\MobileApps\FonimoProvider;
use App\Services\MobileApps\MobileAppCredentials;
use App\Services\MobileApps\MobileAppProviderRegistry;
use App\Services\MobileApps\MobileAppService;
use App\Services\RingotelApiService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

class MobileAppProvidersTest extends TestCase
{
    private const USER_UUID = 'a77917f6-e66c-4fd7-b7f8-361723b83b2d';

    private string $domain;
    private string $extension;
    private MobileAppService $apps;
    private MobileAppProviderRegistry $providers;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'mobile_app_tests',
            'database.connections.mobile_app_tests' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'cache.default' => 'array',
        ]);
        DB::purge('mobile_app_tests');
        Queue::fake();
        Http::preventStrayRequests();
        $this->domain = (string) Str::uuid();
        $this->extension = (string) Str::uuid();
        session(['domain_uuid' => $this->domain, 'permissions' => collect([
            'default_setting_edit', 'domain_setting_edit', 'domain_all', 'extension_edit',
            'extension_mobile_app_settings', 'mobile_apps_password_url_show',
        ])->map(fn ($name) => (object) ['permission_name' => $name])]);

        foreach ([
            'v_domains' => ['domain_uuid', 'domain_name'],
            'v_extensions' => ['extension_uuid', 'domain_uuid', 'extension', 'password', 'effective_caller_id_name'],
            'v_voicemails' => ['voicemail_uuid', 'domain_uuid', 'voicemail_id', 'voicemail_mail_to'],
            'extension_advanced_settings' => ['setting_uuid', 'extension_uuid', 'suspended'],
            'v_default_settings' => ['default_setting_uuid', 'default_setting_category', 'default_setting_subcategory', 'default_setting_name', 'default_setting_value', 'default_setting_enabled'],
            'v_domain_settings' => ['domain_setting_uuid', 'domain_uuid', 'domain_setting_category', 'domain_setting_subcategory', 'domain_setting_name', 'domain_setting_value', 'domain_setting_enabled'],
            'mobile_app_password_reset_links' => ['link_uuid', 'extension_uuid', 'token', 'created_at', 'domain'],
        ] as $name => $columns) {
            Schema::create($name, function (Blueprint $table) use ($columns) {
                foreach ($columns as $column) {
                    $table->string($column)->nullable();
                }
                $table->primary($columns[0]);
            });
        }
        Schema::create('mobile_app_users', function (Blueprint $table) {
            $table->uuid('mobile_app_user_uuid')->primary();
            $table->uuid('domain_uuid');
            $table->uuid('extension_uuid');
            $table->string('org_id');
            // SQLite fixtures start with the nullable columns used after the PostgreSQL upgrade.
            $table->string('conn_id')->nullable();
            $table->string('user_id')->nullable();
            $table->integer('status');
            $table->timestamps();
        });
        DB::table('v_domains')->insert(['domain_uuid' => $this->domain, 'domain_name' => 'local.test']);
        DB::table('v_extensions')->insert([
            'extension_uuid' => $this->extension, 'domain_uuid' => $this->domain,
            'extension' => '100', 'password' => 'sip-secret', 'effective_caller_id_name' => 'Ada',
        ]);
        foreach ([(string) Str::uuid() => 'other@example.test', $this->domain => 'ada@example.test'] as $domain => $email) {
            DB::table('v_voicemails')->insert([
                'voicemail_uuid' => Str::uuid(), 'domain_uuid' => $domain,
                'voicemail_id' => '100', 'voicemail_mail_to' => $email,
            ]);
        }
        $this->providers = app(MobileAppProviderRegistry::class);
        $this->apps = app(MobileAppService::class);
    }

    protected function tearDown(): void
    {
        DB::purge('mobile_app_tests');
        parent::tearDown();
    }

    private function migrate(): void
    {
        (require database_path('migrations/2026_12_16_000001_add_mobile_app_providers.php'))->up();
    }

    private function legacy(string $extension): string
    {
        $id = (string) Str::uuid();
        DB::table('mobile_app_users')->insert([
            'mobile_app_user_uuid' => $id, 'domain_uuid' => $this->domain, 'extension_uuid' => $extension,
            'user_id' => 'user', 'org_id' => 'org', 'conn_id' => 'branch', 'status' => 1,
            'created_at' => now()->subDay(),
        ]);

        return $id;
    }

    private function configure(): void
    {
        $this->migrate();
        $this->providers->saveDefault(null, 'fonimo');
        MobileAppIntegration::create(['provider' => 'fonimo', 'credentials' => [
            'url' => 'https://fonimo.test:5001', 'api_key' => 'test-key',
        ]]);
        FonimoCustomerSettings::save($this->domain, 'company', ['domain' => 'office1', 'sip_domain' => 'local.test']);
    }

    public function test_schema_is_repeatable_and_legacy_assignments_remain_null(): void
    {
        $id = $this->legacy($this->extension);
        Schema::table('mobile_app_password_reset_links', fn ($table) => $table->uuid('mobile_app_user_uuid')->nullable());
        DB::table('mobile_app_password_reset_links')->insert([
            'link_uuid' => Str::uuid(), 'extension_uuid' => $this->extension, 'token' => 'old',
        ]);
        $this->migrate();
        $this->migrate();
        $this->assertFalse(Schema::hasColumn('mobile_app_users', 'sip_username'));
        $this->assertFalse(Schema::hasColumn('mobile_app_users', 'app_username'));
        $this->assertFalse(Schema::hasTable('mobile_app_accounts'));
        $this->assertTrue(Schema::hasTable('mobile_app_integrations'));
        $this->assertTrue(Schema::hasIndex('mobile_app_users', ['domain_uuid', 'extension_uuid']));
        $this->assertTrue(Schema::hasIndex('mobile_app_password_reset_links', ['mobile_app_user_uuid']));
        $this->assertDatabaseHas('mobile_app_users', ['mobile_app_user_uuid' => $id, 'provider' => null, 'conn_id' => 'branch']);
        $this->assertDatabaseHas('mobile_app_password_reset_links', ['token' => 'old', 'mobile_app_user_uuid' => null]);
        $this->assertSame('ringotel', $this->providers->forDomain($this->domain));
        $this->providers->saveDefault(null, 'fonimo');
        $this->assertSame('fonimo', $this->providers->forDomain($this->domain));
        $this->assertSame('ringotel', $this->apps->options($this->domain, MobileAppUsers::ringotel()->sole())['provider']);
        $this->providers->saveDefault($this->domain, 'ringotel');
        $this->assertSame('ringotel', $this->providers->forDomain($this->domain));
        $this->assertSame('fonimo', $this->providers->forDomain((string) Str::uuid()));
        $this->providers->saveDefault($this->domain, null);
        $this->assertSame('fonimo', $this->providers->forDomain($this->domain));
        $this->assertNull($this->apps->perform($this->domain, $this->extension, 'create'));
        Http::assertNothingSent();
    }

    public function test_customer_and_secret_management(): void
    {
        $this->migrate();
        $controller = app(MobileAppSettingsController::class);
        $credentials = ['url' => 'https://fonimo.test:5001', 'api_key' => 'sensitive-key'];
        $controller->saveSettings(Request::create('/', 'PUT', [
            'fonimo_url' => $credentials['url'].'/', 'fonimo_api_key' => $credentials['api_key'],
        ]), 'fonimo');
        $this->assertSame($credentials, MobileAppIntegration::sole()->credentials);
        MobileAppIntegration::sole()->update(['credentials' => $credentials + [
            'download_url' => 'https://example.test/old-app', 'client_id' => 'obsolete',
        ]]);
        $values = $controller->settings('fonimo')->getData(true)['values'];
        $this->assertSame($credentials['url'], $values['fonimo_url']);
        $this->assertSame('', $values['fonimo_api_key']);
        $this->assertArrayNotHasKey('fonimo_client_id', $values);
        $controller->saveSettings(Request::create('/', 'PUT', [
            'fonimo_url' => $credentials['url'], 'fonimo_api_key' => '', 'fonimo_client_id' => 'stale-form',
        ]), 'fonimo');
        $this->assertSame($credentials, MobileAppIntegration::sole()->credentials);
        $this->assertStringNotContainsString('sensitive-key', DB::table('mobile_app_integrations')->value('credentials'));
        $this->assertStringNotContainsString('sensitive-key', $controller->settings('fonimo')->getContent());
        Http::fakeSequence()->push(['data' => ['uuid' => 'customer']], 201)
            ->push(['data' => ['uuid' => 'customer']])->push(['message' => 'removed']);
        $fields = [
            'domain_uuid' => $this->domain, 'username' => 'account', 'password' => 'Example@123',
            'company_name' => 'Company', 'first_name' => 'Ada', 'sip_domain' => 'local.test',
            'last_name' => 'Lovelace', 'company_email' => 'ada@example.test',
            'domain' => 'localtest', 'port' => 5060, 'protocol' => 'udp',
        ];
        $api = app(FonimoApiService::class);
        $other = (string) Str::uuid();
        FonimoCustomerSettings::save($other, 'other-customer', ['sip_domain' => 'other.test']);
        DB::table('v_domain_settings')->insert([
            'domain_setting_uuid' => Str::uuid(), 'domain_uuid' => $this->domain,
            'domain_setting_category' => 'app shell', 'domain_setting_subcategory' => 'ringotel_org_id',
            'domain_setting_name' => 'text', 'domain_setting_value' => 'ringotel-org', 'domain_setting_enabled' => true,
        ]);
        $controller->customer(Request::create('/', 'POST', $fields), $api);
        $saved = DB::table('v_domain_settings')->where('domain_uuid', $this->domain)
            ->where('domain_setting_category', 'app shell')->pluck('domain_setting_value', 'domain_setting_subcategory');
        $this->assertSame('customer', $saved['fonimo_org_id']);
        $this->assertSame('ringotel-org', $saved['ringotel_org_id']);
        $this->assertSame('local.test', $saved['fonimo_sip_domain']);
        $this->assertNotContains($fields['password'], $saved);
        $this->assertNotContains('sensitive-key', $saved);
        $this->assertSame('account', $saved['fonimo_username']);
        $this->assertSame('localtest', $saved['fonimo_domain']);
        $this->assertArrayNotHasKey('fonimo_password', $saved);
        $this->assertSame([
            ['label' => 'Fonimo ID', 'value' => 'customer'],
            ['label' => 'Login domain', 'value' => 'localtest'],
        ], app(FonimoProvider::class)->accountDetails($this->domain));
        FonimoCustomerSettings::save($this->domain, 'customer', ['chat_domain' => 'chat.example.test']);
        $fields['chat_domain'] = '';
        $fields['password'] = '';
        $fields['domain'] = 'changed';
        $fields['port'] = '5061';
        $controller->customer(Request::create('/', 'PUT', $fields), $api);
        $this->assertSame('chat.example.test', FonimoCustomerSettings::get($this->domain)['chat_domain']);
        $edit = $controller->customerSettings(Request::create('/', 'GET', ['domain_uuid' => $this->domain]))->getData(true);
        $this->assertTrue($edit['configured']);
        $this->assertSame('5061', $edit['settings']['port']);
        $this->assertSame('Company', $edit['settings']['company_name']);
        $this->assertSame('account', $edit['settings']['username']);
        $this->assertSame('localtest', $edit['settings']['domain']);
        $this->assertArrayNotHasKey('password', $edit['settings']);
        $this->assertArrayNotHasKey('chat_domain', $edit['settings']);
        $this->assertArrayNotHasKey('org_id', $edit['settings']);
        $controller->customer(Request::create('/', 'DELETE', $fields), $api);
        $this->assertSame('ringotel-org', DB::table('v_domain_settings')->where('domain_uuid', $this->domain)
            ->sole()->domain_setting_value);
        $this->assertSame('other-customer', FonimoCustomerSettings::get($other)['org_id']);
        $this->assertNull(FonimoCustomerSettings::get($this->domain));
        Http::assertSentCount(3);
        Http::assertSent(fn ($request) => $request->method() === 'DELETE'
            && $request->url() === 'https://fonimo.test:5001/customer/customer');
        Http::assertSent(fn ($request) => $request->url() === 'https://fonimo.test:5001/customer'
            && $request->isJson() && $request['sip_domain'] === 'local.test:5060'
            && $request['port'] === '5060' && $request['domain'] === 'localtest'
            && ! $request->hasHeader('Authorization') && ! array_key_exists('client_id', $request->data())
            && $request->hasHeader('x-api-key', 'sensitive-key') && $request['external_id'] === $this->domain);
        Http::assertSent(fn ($request) => $request->method() === 'PUT' && $request->isForm()
            && ! array_key_exists('chat_domain', $request->data())
            && ! array_key_exists('username', $request->data())
            && ! array_key_exists('password', $request->data())
            && $request['sip_domain'] === 'local.test:5061' && ! isset($request['domain']));
    }

    public function test_fonimo_customer_login_updates_are_validated_and_saved_only_after_success(): void
    {
        $this->configure();
        FonimoCustomerSettings::save($this->domain, 'company', ['username' => 'original', 'domain' => 'office1']);
        $controller = app(MobileAppSettingsController::class);
        $fields = [
            'domain_uuid' => $this->domain, 'company_name' => 'Company', 'first_name' => 'Ada',
            'last_name' => 'Lovelace', 'company_email' => 'ada@example.test',
            'sip_domain' => 'local.test', 'port' => '5060', 'protocol' => 'udp',
            'domain' => 'forged', 'username' => 'revised', 'password' => 'Replacement@123',
        ];
        $update = fn (array $changes = []) => $controller->customer(
            Request::create('/', 'PUT', $changes + $fields), app(FonimoApiService::class)
        );
        Http::fakeSequence()->push([], 422)
            ->push(['data' => ['uuid' => 'company', 'password' => 'sensitive-response']])
            ->push(['data' => ['uuid' => 'company']]);
        try {
            $update(['username' => str_repeat('a', 256), 'password' => 'weak']);
            $this->fail('Invalid customer credentials should be rejected before contacting Fonimo.');
        } catch (ValidationException $error) {
            $this->assertEqualsCanonicalizing(['username', 'password'], array_keys($error->errors()));
        }
        Http::assertNothingSent();
        try {
            $update();
            $this->fail('A rejected change must leave the local username intact.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('provider', $error->errors());
        }
        $this->assertSame('original', FonimoCustomerSettings::get($this->domain)['username']);
        $response = $update();
        $this->assertStringNotContainsString('sensitive-response', $response->getContent());
        $this->assertStringNotContainsString($fields['password'], $response->getContent());
        $update(['username' => null, 'password' => null]);
        $requests = Http::recorded()->pluck(0);
        $this->assertSame('revised', $requests[1]['username']);
        $this->assertSame($fields['password'], $requests[1]['password']);
        $this->assertArrayNotHasKey('domain', $requests[1]->data());
        $this->assertArrayNotHasKey('password', $requests[2]->data());
        $this->assertArrayNotHasKey('username', $requests[2]->data());
        $settings = FonimoCustomerSettings::get($this->domain);
        $this->assertSame('revised', $settings['username']);
        $this->assertSame('office1', $settings['domain']);
        $this->assertNotContains($fields['password'], DB::table('v_domain_settings')->pluck('domain_setting_value'));
    }

    public function test_customer_in_fonimo_message_is_linked_once_without_exposing_the_returned_credentials(): void
    {
        $this->migrate();
        MobileAppIntegration::create(['provider' => 'fonimo', 'credentials' => [
            'url' => 'https://fonimo.test', 'api_key' => 'private-api-key',
        ]]);
        $controller = app(MobileAppSettingsController::class);
        $api = app(FonimoApiService::class);
        $fields = [
            'domain_uuid' => $this->domain, 'username' => 'account', 'password' => 'Example@123',
            'company_name' => 'Company', 'first_name' => 'Ada', 'sip_domain' => 'local.test',
            'last_name' => 'Lovelace', 'company_email' => 'ada@example.test',
            'domain' => 'localtest', 'port' => '36000', 'protocol' => 'udp',
        ];
        $remote = (string) Str::uuid();
        Http::fakeSequence()->push([
            'statusCode' => 201, 'data' => 'Customer created',
            'message' => ['uuid' => $remote, 'external_id' => $this->domain,
                'password' => 'private-response', 'company_email' => 'ada@example.test'],
        ], 201);
        Log::spy();
        $result = $controller->customer(Request::create('/', 'POST', $fields), $api);
        $this->assertSame(200, $result->getStatusCode());
        $this->assertStringNotContainsString('private-response', $result->getContent());
        $this->assertSame($remote, FonimoCustomerSettings::get($this->domain)['org_id']);
        $this->assertTrue($controller->customerSettings(Request::create('/', 'GET', [
            'domain_uuid' => $this->domain,
        ]))->getData(true)['configured']);
        Log::shouldHaveReceived('info')->withArgs(function ($message, $context) use ($remote) {
            if ($message !== 'Fonimo customer create result.') {
                return false;
            }
            $this->assertSame(['uuid' => $remote, 'external_id' => $this->domain], $context['response']['message']);
            $this->assertStringNotContainsString('private-response', json_encode($context));
            $this->assertStringNotContainsString('ada@example.test', json_encode($context));

            return true;
        })->once();
        try {
            $controller->customer(Request::create('/', 'POST', $fields), $api);
            $this->fail('A stale create form must not submit another POST to Fonimo.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('provider', $error->errors());
        }
        Http::assertSentCount(1);
    }

    public function test_unconfirmed_fonimo_creation_and_conflicts_return_a_safe_reference_without_linking(): void
    {
        $this->migrate();
        MobileAppIntegration::create(['provider' => 'fonimo', 'credentials' => [
            'url' => 'https://fonimo.test', 'api_key' => 'private-api-key',
        ]]);
        $controller = app(MobileAppSettingsController::class);
        $api = app(FonimoApiService::class);
        $fields = [
            'domain_uuid' => $this->domain, 'username' => 'account', 'password' => 'Example@123',
            'company_name' => 'Company', 'first_name' => 'Ada', 'sip_domain' => 'local.test',
            'last_name' => 'Lovelace', 'company_email' => 'ada@example.test',
            'domain' => 'localtest', 'port' => '5060', 'protocol' => 'udp',
        ];
        $customer = ['uuid' => (string) Str::uuid(), 'external_id' => $this->domain, 'password' => 'private-response'];
        $cases = [
            [201, ['data' => ['_id' => 'private-response', 'domain_uuid' => $this->domain]]],
            [409, ['error' => ['message' => 'private-response'], 'data' => $customer]],
            [201, ['data' => ['external_id' => (string) Str::uuid()] + $customer]],
            [201, ['data' => ['uuid' => $this->domain]]],
            [201, ['data' => 'Created', 'message' => ['uuid' => $customer['uuid']]]],
            [201, ['data' => 'Created', 'message' => ['external_id' => (string) Str::uuid()] + $customer]],
            [201, ['data' => 'Created', 'message' => ['uuid' => $this->domain] + $customer]],
            [201, ['data' => 'Created', 'message' => ['uuid' => 'private-response'] + $customer]],
            [201, ['data' => 'Created', 'message' => [$customer, $customer]]],
            [201, ['data' => 'Created', 'message' => ['domain_uuid' => $customer['uuid'], 'external_id' => $this->domain]]],
            [201, ['uuid' => $customer['uuid']]],
            [201, 'private-response'],
            [204, ''],
            [500, ['error' => 'private-response']],
        ];
        $sequence = Http::fakeSequence();
        foreach ($cases as [$status, $response]) {
            $sequence->push($response, $status);
        }
        Log::spy();
        foreach ($cases as $i => [$status]) {
            try {
                $controller->customer(Request::create('/', 'POST', $fields), $api);
                $this->fail('An unconfirmed customer must not be linked.');
            } catch (ValidationException $error) {
                $message = $error->errors()['customer_setup'][0];
                $this->assertStringContainsString($this->domain, $message);
                $this->assertStringNotContainsString('private-response', $message);
                $this->assertSame($status === 409, str_contains($message, 'conflict'));
                $this->assertSame($status === 201, str_contains($message, 'Do not create it again'));
            }
            $this->assertNull(FonimoCustomerSettings::get($this->domain));
            Http::assertSentCount($i + 1);
        }
        Log::shouldHaveReceived('warning')->times(count($cases))->withArgs(function ($message, $context) {
            $this->assertSame($this->domain, $context['external_id']);
            $this->assertStringNotContainsString('private-', $message.json_encode($context));
            $this->assertStringNotContainsString('Example@123', $message.json_encode($context));

            return true;
        });
    }

    public function test_one_time_fonimo_capture_keeps_the_exact_response_encrypted_and_expires(): void
    {
        $this->configure();
        $api = app(FonimoApiService::class);
        $customer = ['external_id' => $this->domain, 'password' => 'request-secret'];
        $raw = "  {\"message\":{\"password\":\"response-secret\"}, \"unknown\": [42]}\n";
        Http::fakeSequence()
            ->push(['data' => ['uuid' => 'first']], 201)
            ->push(['data' => ['uuid' => self::USER_UUID]], 201)
            ->push($raw, 422, ['X-Test' => ['header-secret', 'second']])
            ->push(['data' => ['uuid' => 'last']], 201);
        Log::spy();
        $api->createCustomer($customer);
        $this->assertFalse(Cache::has(FonimoCustomerTrace::CAPTURED_RESPONSE));
        Cache::put(FonimoCustomerTrace::CAPTURE_NEXT, true, now()->addDay());
        $api->request('POST', '/extension', []);
        $this->assertFalse(Cache::has(FonimoCustomerTrace::CAPTURED_RESPONSE));
        try {
            $api->createCustomer($customer);
            $this->fail('The original provider error should still be returned.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('provider', $error->errors());
        }
        $this->assertFalse(Cache::has(FonimoCustomerTrace::CAPTURE_NEXT));
        $encrypted = Cache::get(FonimoCustomerTrace::CAPTURED_RESPONSE);
        $this->assertStringNotContainsString('response-secret', $encrypted);
        $capture = Crypt::decrypt($encrypted);
        $this->assertSame($this->domain, $capture['external_id']);
        $this->assertSame(422, $capture['status']);
        $this->assertSame(['header-secret', 'second'], $capture['headers']['X-Test']);
        $this->assertSame($raw, $capture['body']);
        $this->assertStringNotContainsString('request-secret', serialize($capture));
        $this->assertStringNotContainsString('test-key', serialize($capture));
        $this->assertSame(['uuid' => 'last'], $api->createCustomer($customer));
        $this->assertSame($encrypted, Cache::get(FonimoCustomerTrace::CAPTURED_RESPONSE));
        Log::shouldHaveReceived('info')->withArgs(function ($message, $context) {
            $this->assertStringNotContainsString('-secret', $message.json_encode($context));

            return true;
        })->times(7);
        $this->travel(25)->hours();
        $this->assertFalse(Cache::has(FonimoCustomerTrace::CAPTURED_RESPONSE));
    }

    public function test_customer_capture_keeps_ids_before_parsing_an_unexpected_response_without_logging_secrets(): void
    {
        $this->configure();
        $remote = (string) Str::uuid();
        $vendorRequest = (string) Str::uuid();
        $marker = 'sensitive-marker';
        Http::fakeSequence()->push([
            'result' => [['company_uuid' => $remote, 'password' => $marker, 'api_key' => $marker]],
            'message' => 'Invalid username '.$marker,
        ], 201, ['X-Request-ID' => $vendorRequest, 'Location' => "/customer/$remote?token=$marker"]);
        Log::spy();
        try {
            app(FonimoApiService::class)->createCustomer([
                'external_id' => $this->domain, 'domain' => 'office1', 'password' => $marker,
                'username' => $marker, 'company_email' => $marker, 'sip_domain' => 'local.test:5060',
            ]);
            $this->fail('An unknown envelope cannot establish a customer link.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('customer_setup', $error->errors());
        }
        $attempt = null;
        Log::shouldHaveReceived('info')->twice()->withArgs(function ($message, $context) use (&$attempt, $marker, $remote, $vendorRequest) {
            $this->assertSame($this->domain, $context['external_id']);
            $this->assertStringNotContainsString($marker, json_encode($context));
            $this->assertStringNotContainsString('test-key', json_encode($context));
            if (isset($context['format'])) {
                $attempt = $context['attempt'];
                $this->assertSame('application/json', $context['format']);
            } else {
                $this->assertSame($attempt, $context['attempt']);
                $this->assertSame(201, $context['http_status']);
                $this->assertSame($vendorRequest, $context['request_id']);
                $this->assertSame($remote, $context['location_uuid']);
                $this->assertSame($remote, $context['response']['result'][0]['company_uuid']);
            }

            return true;
        });
        Http::assertSentCount(1);
    }

    public function test_alternate_customer_responses_require_a_matching_external_id_and_return_only_the_uuid(): void
    {
        $this->configure();
        $api = app(FonimoApiService::class);
        $record = ['uuid' => (string) Str::uuid(), 'external_id' => $this->domain, 'password' => 'private-response'];
        Http::fakeSequence()->push($record, 201)
            ->push(['data' => ['customer' => $record]], 201)
            ->push(['data' => ['company' => $record]], 201)
            ->push(['data' => 'Created', 'message' => [$record]], 201)
            ->push(['data' => 'Created', 'message' => json_encode($record)], 201);
        for ($i = 0; $i < 5; $i++) {
            $this->assertSame(['uuid' => $record['uuid']], $api->createCustomer(['external_id' => $this->domain]));
        }
    }

    public function test_fonimo_message_records_for_updates_and_extensions_must_match_the_target(): void
    {
        $this->configure();
        $api = app(FonimoApiService::class);
        $company = (string) Str::uuid();
        $user = (string) Str::uuid();
        $fields = ['external_id' => $this->domain, 'company_uuid' => $company, 'sip_username' => '100'];
        Http::fakeSequence()
            ->push(['data' => 'Updated', 'message' => ['uuid' => $company]])
            ->push(['data' => 'Created', 'message' => ['uuid' => $user, 'password' => 'private'] + $fields], 201)
            ->push(['data' => 'Created', 'message' => ['uuid' => $user, 'sip_username' => '101'] + $fields], 201)
            ->push(['data' => 'Updated', 'message' => ['uuid' => (string) Str::uuid()]]);
        $api->updateCustomer($company, []);
        $this->assertSame(['uuid' => $user], $api->request('POST', '/extension', $fields));
        try {
            $api->request('POST', '/extension', $fields);
            $this->fail('A different extension cannot be assigned.');
        } catch (ValidationException $error) {
            $this->assertStringContainsString('different user', $error->getMessage());
        }
        $this->expectException(ValidationException::class);
        $api->updateCustomer($company, []);
    }

    public function test_extension_capture_keeps_only_the_targeted_first_success_even_when_parsing_fails(): void
    {
        $this->configure();
        $api = app(FonimoApiService::class);
        $target = ['external_id' => $this->domain, 'company_uuid' => 'company', 'sip_username' => '100'];
        $raw = '{"statusCode":201,"data":{"password":"private-response"}}';
        $success = ['data' => ['uuid' => self::USER_UUID]];
        Http::fakeSequence()->push($success, 201)->push($success)->push([], 409)
            ->push($raw, 201)->push($success, 201);
        Cache::put(FonimoExtensionCapture::CAPTURE_NEXT, $target, now()->addHour());
        $api->request('POST', '/extension', ['sip_username' => '101'] + $target);
        $api->request('PUT', '/extension/'.$this->domain.'/100', $target);
        foreach ([409, 201] as $status) {
            $this->assertFalse(Cache::has(FonimoExtensionCapture::CAPTURED_RESPONSE));
            try {
                $api->request('POST', '/extension', $target + ['password' => 'private-request']);
                $this->fail("Expected a validation error for the $status response.");
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('mobile_app', $error->errors());
            }
        }
        $this->assertFalse(Cache::has(FonimoExtensionCapture::CAPTURE_NEXT));
        $encrypted = Cache::get(FonimoExtensionCapture::CAPTURED_RESPONSE);
        $this->assertStringNotContainsString('private-response', $encrypted);
        $capture = Crypt::decrypt($encrypted);
        $this->assertSame($raw, $capture['body']);
        $this->assertSame($target, $capture['target']);
        $this->assertStringNotContainsString('private-request', serialize($capture));
        $api->request('POST', '/extension', $target);
        $this->assertSame($encrypted, Cache::get(FonimoExtensionCapture::CAPTURED_RESPONSE));
        $this->travel(61)->minutes();
        $this->assertFalse(Cache::has(FonimoExtensionCapture::CAPTURED_RESPONSE));
    }

    public function test_fonimo_status_only_updates_preserve_the_initial_uuid_through_a_rename(): void
    {
        $this->configure();
        Http::fake(fn ($request) => match ($request->method()) {
            'POST' => Http::response(['data' => ['uuid' => self::USER_UUID]], 201),
            'PUT' => Http::response(['statusCode' => 200, 'data' => 'Resource updated successfully']),
            'DELETE' => Http::response(['statusCode' => 200, 'data' => 'Resource deleted successfully']),
        });
        $created = $this->apps->perform($this->domain, $this->extension, 'create');
        $user = MobileAppUsers::sole();
        $this->assertSame(self::USER_UUID, $user->user_id);
        $this->assertSame('100@office1', $created['user']['username']);
        $this->assertNull($this->apps->perform($this->domain, $this->extension, 'enable'));
        Http::assertSentCount(1);
        Queue::assertPushed(SendAppCredentials::class, 1);

        $this->apps->synchronize($this->domain, $user->getKey(), 'fonimo', 'password', '100');
        DB::table('v_extensions')->where('extension_uuid', $this->extension)->update(['extension' => '0101']);
        $this->apps->synchronize($this->domain, $user->getKey(), 'fonimo', 'update', '100');
        $this->assertSame(self::USER_UUID, $user->refresh()->user_id);
        Http::assertSent(fn ($request) => $request->method() === 'PUT'
            && str_ends_with($request->url(), '/extension/'.$this->domain.'/100')
            && ($request['sip_username'] ?? null) === '0101');
        $this->apps->perform($this->domain, $this->extension, 'deactivate');
        $this->assertSame(-1, (int) $user->refresh()->status);
        $this->apps->perform($this->domain, $this->extension, 'activate');
        $reset = $this->apps->perform($this->domain, $this->extension, 'reset_credentials');
        $this->assertSame('0101@office1', $reset['user']['username']);
        $this->apps->perform($this->domain, $this->extension, 'remove');
        Http::assertSent(fn ($request) => $request->method() === 'DELETE'
            && str_ends_with($request->url(), '/extension/'.$this->domain.'/0101'));
        $this->assertDatabaseCount('mobile_app_users', 0);
    }

    public function test_fonimo_status_only_update_keeps_a_known_uuid_and_does_not_disable_mismatch_checks(): void
    {
        $this->configure();
        $uuid = (string) Str::uuid();
        Http::fakeSequence()->push(['data' => ['uuid' => $uuid]], 201)
            ->push(['statusCode' => 200, 'data' => 'Resource updated successfully'])
            ->push(['data' => ['uuid' => (string) Str::uuid()]]);
        $this->apps->perform($this->domain, $this->extension, 'create');
        $this->apps->perform($this->domain, $this->extension, 'deactivate');
        $this->assertSame($uuid, MobileAppUsers::sole()->user_id);
        try {
            $this->apps->perform($this->domain, $this->extension, 'activate');
            $this->fail('A different user cannot be activated.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('mobile_app', $error->errors());
        }
        $this->assertSame(-1, (int) MobileAppUsers::sole()->status);
    }

    public function test_status_only_fonimo_operations_use_the_local_assignment_for_synchronization(): void
    {
        $this->configure();
        Http::fake(fn ($request) => match ($request->method()) {
            'POST' => Http::response(['statusCode' => 201, 'data' => 'SIP device created successfully'], 201),
            'PUT' => Http::response(['statusCode' => 200, 'data' => 'Profile updated successfully.']),
            'DELETE' => Http::response(['statusCode' => 200, 'data' => 'SIP device deleted successfully']),
        });

        $created = $this->apps->perform($this->domain, $this->extension, 'create');
        $user = MobileAppUsers::sole();
        $this->assertNull($user->user_id);
        $this->assertNull($user->conn_id);
        $this->assertSame('100@office1', $created['user']['username']);
        $this->assertNull($this->apps->perform($this->domain, $this->extension, 'enable'));
        Http::assertSentCount(1);
        Queue::assertPushed(SendAppCredentials::class, 1);
        $this->providers->saveDefault(null, 'ringotel');
        MobileAppService::queue(Extensions::firstOrFail(), 'password');
        DB::table('v_extensions')->where('extension_uuid', $this->extension)->update(['extension' => '0101']);
        MobileAppService::queue(Extensions::firstOrFail(), previousNumber: '100');
        Queue::assertPushed(UpdateAppSettings::class, 2);
        foreach (Queue::pushed(UpdateAppSettings::class) as $job) {
            $this->assertSame($user->getKey(), $job->assignment);
            $this->assertSame('fonimo', $job->provider);
            $this->apps->synchronize($job->domain, $job->assignment, $job->provider, $job->action, $job->previousNumber);
        }
        Http::assertSent(fn ($request) => $request->data() === ['sip_password' => 'sip-secret']);
        Http::assertSent(fn ($request) => $request->method() === 'PUT'
            && str_ends_with($request->url(), '/extension/'.$this->domain.'/100')
            && ($request['sip_username'] ?? null) === '0101');
        $this->apps->perform($this->domain, $this->extension, 'deactivate');
        $this->assertSame(-1, (int) $user->refresh()->status);
        $this->apps->perform($this->domain, $this->extension, 'activate');
        $reset = $this->apps->perform($this->domain, $this->extension, 'reset_credentials');
        $this->assertSame('0101@office1', $reset['user']['username']);
        $this->assertNull($user->refresh()->user_id);
        $this->apps->perform($this->domain, $this->extension, 'remove');
        Http::assertSent(fn ($request) => $request->method() === 'DELETE'
            && str_ends_with($request->url(), '/extension/'.$this->domain.'/0101'));
        $this->assertDatabaseCount('mobile_app_users', 0);
    }

    public function test_ambiguous_extension_responses_return_safe_validation_errors_without_retrying_or_linking(): void
    {
        $this->configure();
        $cases = [
            [201, []],
            [201, ['statusCode' => 201, 'data' => 'Resource created successfully']],
            [201, ['data' => ['uuid' => '100']]],
            [201, ['data' => ['uuid' => $this->domain]]],
            [201, ['statusCode' => 400, 'data' => 'Resource created successfully']],
            [201, ['statusCode' => 201, 'data' => 'Resource updated successfully']],
            [201, ['statusCode' => 201, 'data' => 'Resource not created successfully']],
            [201, ['statusCode' => 201, 'data' => 'Resource created successfully', 'message' => ['password' => 'private-secret']]],
            [201, ['data' => ['uuid' => (string) Str::uuid(), 'company_uuid' => 'another-company']]],
            [200, ['data' => ['sip_password' => 'private-secret']]],
            [200, 'private-secret'],
        ];
        Log::spy();
        $sequence = Http::fakeSequence();
        foreach ($cases as [$status, $body]) {
            $sequence->push($body, $status);
        }
        foreach ($cases as $case) {
            try {
                $this->apps->perform($this->domain, $this->extension, 'create');
                $this->fail('Ambiguous success must not assign an extension.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('mobile_app', $error->errors());
                $this->assertDoesNotMatchRegularExpression('/fonimo|private-secret/i', $error->getMessage());
            }
        }
        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context) =>
            ! str_contains(json_encode($context), 'private-secret')
        )->times(count($cases) - 1);
        Http::assertSentCount(count($cases));
        Queue::assertNothingPushed();
        $this->assertDatabaseCount('mobile_app_users', 0);
    }

    public function test_documented_validation_messages_reach_the_notification_as_separate_items(): void
    {
        $this->configure();
        $messages = [
            'external_id should not be empty', 'email_address must be an email',
            'username must contain only digits', 'username must be at least 3 characters',
        ];
        $body = ['statusCode' => 400, 'message' => $messages, 'error' => 'Bad Request'];
        Http::fakeSequence()->push($body, 400)->push($body, 201);
        $response = $this->withoutMiddleware()->postJson(route('apps.user.create'), [
            'extension_uuid' => $this->extension, 'provider' => 'fonimo', 'status' => 1,
        ]);
        $response->assertUnprocessable()->assertJsonValidationErrors(['mobile_app', 'voicemail_mail_to']);
        $this->assertSame(array_map(fn ($message) => [$message], $messages), array_values($response->json('errors')));

        $bulk = (new AppsController())->bulkUserAction(Request::create('/', 'POST', [
            'items' => [$this->extension], 'action' => 'enable',
        ]), $this->apps)->getData(true);
        $this->assertSame($messages, array_column(array_slice($bulk['messages'], 1), 0));
        $this->assertDatabaseCount('mobile_app_users', 0);
        Queue::assertNothingPushed();
    }

    public function test_documented_service_failures_have_distinct_white_label_notifications(): void
    {
        $this->configure();
        $this->withoutMiddleware();
        $cases = [
            401 => ['Unauthorized', 'credentials were rejected'],
            403 => ['Forbidden resource', 'access to the mobile app service was denied'],
            404 => ['SIP extension not found', 'sip extension not found'],
            409 => ['SIP device already exist', 'already exists'],
            422 => ['Validation failed', 'check the extension and account settings'],
            429 => ['ThrottlerException: Too Many Requests', 'too many mobile app requests'],
            500 => ['Internal server error', 'internal server error'],
        ];
        $sequence = Http::fakeSequence();
        foreach ($cases as $status => [$message]) {
            $sequence->push(['statusCode' => $status, 'message' => $message], $status);
        }
        foreach ($cases as [, $expected]) {
            $response = $this->postJson(route('apps.user.create'), [
                'extension_uuid' => $this->extension, 'provider' => 'fonimo', 'status' => 1,
            ]);
            $response->assertUnprocessable()->assertJsonValidationErrors(['mobile_app']);
            $this->assertStringContainsString($expected, strtolower($response->json('errors.mobile_app.0')));
            $this->assertDoesNotMatchRegularExpression('/fonimo|throttlerexception|request failed with status code/i', $response->getContent());
        }
        Http::assertSentCount(count($cases));
        $this->assertDatabaseCount('mobile_app_users', 0);
        Queue::assertNothingPushed();
    }

    public function test_fonimo_errors_in_successful_http_responses_never_enable_or_remove_a_user(): void
    {
        $this->configure();
        $notFound = ['statusCode' => 404, 'message' => 'SIP extension not found'];
        Http::fakeSequence()
            ->push($notFound, 201)
            ->push(['statusCode' => 409, 'message' => 'SIP device already exist'], 201)
            ->push(['statusCode' => 201, 'data' => 'SIP device created successfully'], 201)
            ->push($notFound)
            ->push(['statusCode' => '404', 'message' => 'SIP extension not found']);
        foreach (['SIP extension not found', 'already exists'] as $message) {
            try {
                $this->apps->perform($this->domain, $this->extension, 'create');
                $this->fail('An embedded error must not create an assignment.');
            } catch (ValidationException $error) {
                $this->assertStringContainsString($message, $error->errors()['mobile_app'][0]);
            }
        }
        Queue::assertNothingPushed();
        $this->apps->perform($this->domain, $this->extension, 'create');
        foreach (['deactivate', 'remove'] as $action) {
            try {
                $this->apps->perform($this->domain, $this->extension, $action);
                $this->fail('An embedded error must preserve the existing assignment.');
            } catch (ValidationException $error) {
                $this->assertStringContainsString('SIP extension not found', $error->errors()['mobile_app'][0]);
            }
            $this->assertSame(1, (int) MobileAppUsers::sole()->status);
        }
        Http::assertSentCount(5);
    }

    public function test_customer_update_acknowledgment_and_form_errors_preserve_the_company_link(): void
    {
        $this->configure();
        $api = app(FonimoApiService::class);
        Http::fakeSequence()
            ->push(['statusCode' => 200, 'data' => 'Customer updated successfully'])
            ->push(['statusCode' => 400, 'message' => ['company_email must be an email', 'last_name should not be empty'], 'error' => 'Bad Request'], 400)
            ->push(['statusCode' => 404, 'message' => 'Customer not found']);
        $api->updateCustomer('company', []);
        try {
            $api->updateCustomer('company', []);
            $this->fail('Customer form errors must be available to the notification.');
        } catch (ValidationException $error) {
            $this->assertSame([
                'company_email' => ['company_email must be an email'],
                'last_name' => ['last_name should not be empty'],
            ], $error->errors());
        }
        try {
            app(MobileAppSettingsController::class)->customer(Request::create('/', 'DELETE', ['domain_uuid' => $this->domain]), $api);
            $this->fail('An embedded 404 must preserve the local customer.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('provider', $error->errors());
        }
        $this->assertSame('company', FonimoCustomerSettings::get($this->domain)['org_id']);
    }

    public function test_fonimo_authentication_and_permission_errors_are_distinct(): void
    {
        $this->configure();
        Http::fakeSequence()->push(['error' => 'private response'], 401)->push(['error' => 'private response'], 403);
        foreach (['The mobile app credentials were rejected. Contact your administrator.', 'Access to the mobile app service was denied. Contact your administrator.'] as $message) {
            try {
                $this->apps->perform($this->domain, $this->extension, 'create');
                $this->fail('Expected Fonimo to reject the request.');
            } catch (ValidationException $e) {
                $this->assertSame([$message], $e->errors()['mobile_app']);
            }
        }
        $this->assertDatabaseCount('mobile_app_users', 0);
        Queue::assertNothingPushed();
    }

    public function test_fonimo_uses_both_saved_headers_for_all_customer_and_extension_operations(): void
    {
        $this->configure();
        $jwt = 'eyJhbGciOiJIUzI1NiJ9.e30.signature';
        app(MobileAppSettingsController::class)->saveSettings(Request::create('/', 'PUT', ['fonimo_jwt' => 'Bearer '.$jwt]), 'fonimo');
        Http::fake(fn ($request) => Http::response(['data' => [
            'uuid' => str_contains($request->url(), '/customer') ? 'customer' : self::USER_UUID,
        ]]));
        $api = app(FonimoApiService::class);
        $api->createCustomer(['company_name' => 'Example', 'external_id' => $this->domain]);
        $api->updateCustomer('customer', ['company_name' => 'Updated']);
        $api->deleteCustomer('customer');
        $this->apps->perform($this->domain, $this->extension, 'create');
        $this->apps->perform($this->domain, $this->extension, 'deactivate');
        $this->apps->perform($this->domain, $this->extension, 'remove');
        Http::assertSentCount(6);
        foreach (Http::recorded() as [$request]) {
            $this->assertSame(['Bearer '.$jwt], $request->header('Authorization'));
            $this->assertSame(['test-key'], $request->header('x-api-key'));
            $this->assertStringNotContainsString($jwt, $request->body().$request->url());
        }
    }

    public function test_enabling_the_app_keeps_the_actual_username_rule_without_echoing_credentials(): void
    {
        $this->configure();
        $rule = 'Username may only contain letters, digits, and special characters (._-).';
        Log::spy();
        Http::fake(fn ($request) => Http::response([
            'error' => ['message' => 'Fonimo: '.$rule],
            'data' => $request->data(),
        ], 400));

        try {
            $this->apps->perform($this->domain, $this->extension, 'create');
            $this->fail('Expected a username validation error.');
        } catch (ValidationException $error) {
            $this->assertSame(['mobile_app' => [$rule]], $error->errors());
        }
        Log::shouldHaveReceived('warning')->once()->withArgs(fn ($message, $context) =>
            $context['validation'] === ['username' => [$rule]]
            && ! str_contains(json_encode($context), 'sip-secret')
        );
        Http::assertSentCount(1);
        Queue::assertNothingPushed();
        $this->assertDatabaseCount('mobile_app_users', 0);
    }

    public function test_extension_errors_keep_length_limits_and_reject_echoes_even_in_rule_text(): void
    {
        $this->configure();
        $api = app(FonimoApiService::class);
        Log::spy();
        Http::fakeSequence()
            ->push(['errors' => ['username' => ['must be between 4 and 20 characters.']]], 422)
            ->push(['message' => ['Username must contain only digits.']], 400)
            ->push(['message' => 'Username must be at least 8 characters.'], 500);

        foreach (['Username must be between 4 and 20 characters.', null, null] as $expected) {
            try {
                $api->request('POST', '/extension', ['sip_password' => 'only digits']);
                $this->fail('Expected a validation error.');
            } catch (ValidationException $error) {
                $message = $error->errors()['mobile_app'][0];
                if ($expected !== null) {
                    $this->assertSame($expected, $message);
                } else {
                    $this->assertStringNotContainsString('Username must', $message);
                }
            }
        }
        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context) => $context['validation'] === [])->twice();
    }

    public function test_extension_errors_use_local_fields_and_never_forward_untrusted_text_or_credentials(): void
    {
        $this->configure();
        $api = app(FonimoApiService::class);
        $cases = [
            [400, ['error' => ['message' => 'Fonimo: email_address is invalid (private-email)']], 'voicemail_mail_to'],
            [422, ['errors' => ['last_name' => ['private-name is required']]], 'directory_last_name'],
            [422, ['message' => ['sip_username must be numeric']], 'extension'],
            [422, ['message' => ['SIP username is invalid']], 'extension'],
            [400, ['message' => 'Fonimo username must be between 6 and 20 characters: private-login'], 'mobile_app'],
            [400, ['error' => ['message' => 'First name is missing']], 'directory_first_name'],
            [422, ['errors' => ['emailAddress' => ['private-email already exists']]], 'voicemail_mail_to'],
            [422, ['message' => 'sip_password is invalid: private-password'], 'mobile_app'],
            [400, ['error' => ['message' => 'Invalid input data']], 'mobile_app'],
            [409, ['message' => 'Fonimo: private-user already exists'], 'mobile_app'],
            [429, ['error' => 'private-response'], 'mobile_app'],
            [500, ['message' => 'private-response'], 'mobile_app'],
        ];
        Log::spy();
        $sequence = Http::fakeSequence();
        foreach ($cases as [$status, $body]) {
            $sequence->push($body + ['data' => ['password' => 'private-secret']], $status, ['X-Request-ID' => 'private-header']);
        }
        foreach ($cases as [$status, $body, $key]) {
            try {
                $api->request('POST', '/extension', ['password' => 'private-request']);
                $this->fail('Expected a rejected extension request.');
            } catch (ValidationException $error) {
                $this->assertSame([$key], array_keys($error->errors()));
                $this->assertDoesNotMatchRegularExpression('/fonimo|private-/i', json_encode($error->errors()));
            }
        }
        Log::shouldHaveReceived('warning')->times(count($cases))->withArgs(function ($message, $context) {
            $this->assertStringNotContainsString('private-', json_encode([$message, $context]));
            $this->assertNull($context['request_id']);
            return true;
        });
        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context) =>
            $context['http_status'] === 422 && $context['fields'] === ['sip_password'] && $context['reasons'] === ['invalid']
        )->once();
        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context) =>
            $context['http_status'] === 400 && $context['fields'] === ['username'] && $context['reasons'] === ['between', 'characters']
        )->once();
        Http::assertSentCount(count($cases));
    }

    public function test_fonimo_url_is_editable_with_a_linked_customer_and_keeps_the_assignment(): void
    {
        $this->configure();
        $controller = app(MobileAppSettingsController::class);
        $form = $controller->settings('fonimo')->getData(true);
        $api = collect($form['sections'])->sole('name', 'api');
        $this->assertFalse(collect($api['fields'])->sole('name', 'fonimo_url')['disabled']);

        $controller->saveSettings(Request::create('/', 'PUT', [
            'fonimo_url' => 'https://other.test', 'fonimo_api_key' => 'new-key',
        ]), 'fonimo');
        $this->assertSame(['url' => 'https://other.test', 'api_key' => 'new-key'], MobileAppIntegration::sole()->credentials);
        $this->assertSame('company', FonimoCustomerSettings::get($this->domain)['org_id']);
        Http::assertNothingSent();
    }

    public function test_disabled_customer_cannot_be_replaced(): void
    {
        $this->configure();
        DB::table('v_domain_settings')->where('domain_setting_subcategory', 'fonimo_org_id')
            ->update(['domain_setting_enabled' => false]);
        $this->assertNull(FonimoCustomerSettings::get($this->domain));
        $controller = app(MobileAppSettingsController::class);
        try {
            $controller->customer(Request::create('/', 'POST', ['domain_uuid' => $this->domain]), app(FonimoApiService::class));
            $this->fail('A disabled customer must not be recreated.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('provider', $error->errors());
        }
        $controller->saveSettings(Request::create('/', 'PUT', ['fonimo_api_key' => 'rotated-key']), 'fonimo');
        $this->assertSame(['url' => 'https://fonimo.test:5001', 'api_key' => 'rotated-key'], MobileAppIntegration::sole()->credentials);
        Http::assertNothingSent();
    }

    public function test_a_customer_id_copied_to_another_domain_cannot_be_used_for_remote_actions(): void
    {
        $this->configure();
        DB::table('v_domain_settings')->insert([
            'domain_setting_uuid' => Str::uuid(), 'domain_uuid' => Str::uuid(),
            'domain_setting_category' => 'app shell', 'domain_setting_subcategory' => 'fonimo_org_id',
            'domain_setting_name' => 'text', 'domain_setting_value' => 'company', 'domain_setting_enabled' => true,
        ]);
        try {
            app(MobileAppSettingsController::class)->customer(
                Request::create('/', 'DELETE', ['domain_uuid' => $this->domain]), app(FonimoApiService::class)
            );
            $this->fail('Ambiguous customer mappings must not allow a remote delete.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('provider', $error->errors());
        }
        Http::assertNothingSent();
        $this->assertSame(2, FonimoCustomerSettings::organizationIds()->count());
    }

    public function test_unknown_default_does_not_provision_with_another_provider(): void
    {
        $this->configure();
        DB::table('v_default_settings')->where('default_setting_subcategory', 'mobile_app_provider')
            ->update(['default_setting_value' => 'unknown']);

        try {
            $this->apps->perform($this->domain, $this->extension, 'create');
            $this->fail('Unknown provider should be rejected.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('provider', $error->errors());
        }
        Http::assertNothingSent();
        $this->assertDatabaseCount('mobile_app_users', 0);
    }

    public function test_extension_can_enable_fonimo_without_a_connection_and_refresh_its_status(): void
    {
        $this->configure();
        $controller = new AppsController();
        $options = fn () => $controller->getMobileAppOptions(
            Request::create('/', 'POST', ['extension_uuid' => $this->extension]), $this->apps
        )->getData(true);
        $initial = $options();
        $this->assertNull($initial['mobile_app']);
        $this->assertSame('fonimo', $initial['provider']);
        $this->assertArrayNotHasKey('provider_label', $initial);
        $this->assertNotContains('connections', $initial['capabilities']);
        Http::assertNothingSent();

        Http::fakeSequence()->push(['statusCode' => 201, 'data' => 'SIP device created successfully'], 201);
        $request = Request::create(route('apps.user.create'), 'POST', [
            'extension_uuid' => $this->extension, 'provider' => $initial['provider'], 'status' => 1,
        ]);
        $request->setRouteResolver(fn () => app('router')->getRoutes()->match($request));
        $response = $controller->userAction($request, $this->apps)->getData(true);
        $this->assertSame('100@office1', $response['user']['username']);
        $this->assertSame('office1', $response['user']['domain']);
        $this->assertSame(1, (int) $options()['mobile_app']['status']);
        $this->assertNull($options()['mobile_app']['user_id']);
        $this->assertNull(MobileAppUsers::sole()->conn_id);
        Http::assertSentCount(1);
        Queue::assertPushed(SendAppCredentials::class, 1);
    }

    public function test_fonimo_enable_requires_email_on_the_current_account_before_provisioning(): void
    {
        $this->configure();
        DB::table('v_voicemails')->where('domain_uuid', $this->domain)->where('voicemail_id', '100')
            ->update(['voicemail_mail_to' => null]);

        try {
            $this->apps->perform($this->domain, $this->extension, 'create');
            $this->fail('The same extension number on another account must not supply the email.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('voicemail_mail_to', $error->errors());
            $this->assertStringNotContainsString('Fonimo', $error->errors()['voicemail_mail_to'][0]);
        }
        Http::assertNothingSent();
        Queue::assertNothingPushed();
        $this->assertDatabaseCount('mobile_app_users', 0);
    }

    public function test_fonimo_does_not_substitute_the_sip_host_for_a_missing_login_domain(): void
    {
        $this->configure();
        FonimoCustomerSettings::save($this->domain, 'company', ['domain' => null]);
        try {
            $this->apps->perform($this->domain, $this->extension, 'create');
            $this->fail('A login domain is required before creating a mobile app user.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('mobile_app', $error->errors());
        }
        Http::assertNothingSent();
        Queue::assertNothingPushed();
        $this->assertDatabaseCount('mobile_app_users', 0);
    }

    public function test_fonimo_login_tracks_the_extension_and_password_sync_stays_separate(): void
    {
        $this->configure();
        Http::fake(fn ($request) => Http::response(['data' => ['uuid' => self::USER_UUID, 'sip_password' => 'never-return']]));
        $response = $this->apps->perform($this->domain, $this->extension, 'create');
        $this->assertSame('100@office1', $response['user']['username']);
        $this->assertSame('office1', $response['user']['domain']);
        $this->assertNull($response['qrcode']);
        $this->assertStringNotContainsString('never-return', json_encode($response));
        $user = MobileAppUsers::sole();
        $this->assertSame('fonimo', $user->provider);
        $this->assertNull($user->conn_id);
        $this->assertSame(0, MobileAppUsers::ringotel()->count());
        $this->assertNull($this->apps->perform($this->domain, $this->extension, 'enable'));
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->method() === 'POST' && $request->isForm()
            && $request->hasHeader('x-api-key', 'test-key') && ! $request->hasHeader('Authorization')
            && ! array_key_exists('last_name', $request->data())
            && ! array_key_exists('client_id', $request->data())
            && $request['email_address'] === 'ada@example.test' && $request['email_send'] === 'false'
            && $request['company_uuid'] === 'company' && $request['sip_username'] === '100'
            && $request['external_id'] === $this->domain
            && $request['username'] === '100'
            && $request['sip_password'] === 'sip-secret' && $request['password'] !== 'sip-secret');
        Queue::assertPushed(SendAppCredentials::class, fn ($job) => $job->attributes['provider'] === 'fonimo'
            && ! isset($job->attributes['google_play_link']) && ! isset($job->attributes['sip_password']));

        $this->providers->saveDefault(null, 'ringotel');
        // Ringotel's download links must never appear in the Fonimo email; Fonimo's own links do.
        foreach (['google_play_link' => 'https://ringotel.test/android', 'fonimo_apple_store_link' => 'https://fonimo.test/ios'] as $key => $link) {
            DB::table('v_default_settings')->insert([
                'default_setting_uuid' => Str::uuid(), 'default_setting_category' => 'mobile_apps',
                'default_setting_subcategory' => $key, 'default_setting_name' => 'text',
                'default_setting_value' => $link, 'default_setting_enabled' => true,
            ]);
        }
        $mail = $this->providers->credentialsMail(Queue::pushed(SendAppCredentials::class)->sole()->attributes);
        $this->assertInstanceOf(FonimoCredentials::class, $mail);
        $this->assertArrayNotHasKey('download_url', $mail->attributes);
        $this->assertArrayNotHasKey('qrCodeUrl', $mail->attributes);
        $this->assertSame('', $mail->attributes['google_play_link']);
        $this->assertSame('https://fonimo.test/ios', $mail->attributes['apple_store_link']);
        $this->apps->perform($this->domain, $this->extension, 'deactivate');
        $this->assertSame(-1, (int) $user->refresh()->status);
        $this->apps->perform($this->domain, $this->extension, 'activate');
        $this->assertSame(1, (int) $user->refresh()->status);
        $this->apps->perform($this->domain, $this->extension, 'reset_credentials');
        $this->apps->synchronize($this->domain, $user->getKey(), 'fonimo', 'password', '100');
        Http::assertSent(fn ($request) => $request->data() === ['sip_password' => 'sip-secret']);
        DB::table('v_extensions')->update(['extension' => '101']);
        DB::table('v_voicemails')->update(['voicemail_id' => '101']);
        MobileAppService::queue(Extensions::firstOrFail(), previousNumber: '100');
        $job = Queue::pushed(UpdateAppSettings::class)->sole();
        $this->apps->synchronize($job->domain, $job->assignment, $job->provider, $job->action, $job->previousNumber);
        Http::assertSent(fn ($request) => $request->method() === 'PUT' && str_ends_with($request->url(), '/100')
            && ($request['sip_username'] ?? null) === '101' && $request['username'] === '101'
            && ! isset($request['password']));
        $this->apps->perform($this->domain, $this->extension, 'deactivate');
        $activated = $this->apps->perform($this->domain, $this->extension, 'activate');
        $this->assertSame('101@office1', $activated['user']['username']);
        $reset = $this->apps->perform($this->domain, $this->extension, 'reset_credentials');
        $this->assertSame('101@office1', $reset['user']['username']);
        foreach ([$activated, $reset] as $result) {
            Http::assertSent(fn ($request) => $request->method() === 'PUT'
                && ($request['password'] ?? null) === $result['user']['password']
                && $request['username'] === '101');
        }
        $this->assertSame('101@office1', Queue::pushed(SendAppCredentials::class)->last()->attributes['username']);
        DB::table('v_extensions')->delete();
        $calls = Http::recorded()->count();
        $this->apps->synchronize($this->domain, $user->getKey(), 'fonimo', 'password', '101');
        Http::assertSentCount($calls);
        $this->apps->synchronize($this->domain, $user->getKey(), 'fonimo', 'delete', '101');
        Http::assertSent(fn ($request) => $request->method() === 'DELETE'
            && str_ends_with($request->url(), '/extension/'.$this->domain.'/101'));
        $this->assertDatabaseCount('mobile_app_users', 0);
    }

    public function test_fonimo_rename_still_updates_both_usernames_after_voicemail_removal(): void
    {
        $this->configure();
        Http::fake(fn () => Http::response(['data' => ['uuid' => self::USER_UUID]]));
        $this->apps->perform($this->domain, $this->extension, 'create');
        DB::table('v_voicemails')->where('domain_uuid', $this->domain)->delete();
        DB::table('v_extensions')->where('extension_uuid', $this->extension)->update(['extension' => '0101']);
        $this->apps->synchronize($this->domain, MobileAppUsers::sole()->getKey(), 'fonimo', 'update', '100');
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/100')
            && $request['sip_username'] === '0101' && $request['username'] === '0101'
            && ! isset($request['email_address']));
    }

    public function test_sip_domain_change_leaves_fonimo_logins_and_waiting_mail_unchanged(): void
    {
        $this->configure();
        Http::fake(fn ($request) => Http::response(['data' => [
            'uuid' => str_contains($request->url(), '/customer/') ? 'company' : self::USER_UUID,
        ]]));
        $this->apps->perform($this->domain, $this->extension, 'create');
        $settings = [
            'domain_uuid' => $this->domain, 'company_name' => 'Company', 'first_name' => 'Ada',
            'last_name' => 'Lovelace', 'company_email' => 'ada@example.test',
            'sip_domain' => 'local.test', 'port' => '5061', 'protocol' => 'tls',
        ];
        $controller = app(MobileAppSettingsController::class);
        $api = app(FonimoApiService::class);
        $controller->customer(Request::create('/', 'PUT', $settings), $api);
        Queue::assertNotPushed(UpdateAppSettings::class);

        $settings['sip_domain'] = 'new.test';
        $controller->customer(Request::create('/', 'PUT', $settings), $api);
        Queue::assertNotPushed(UpdateAppSettings::class);
        Http::assertSentCount(3);
        $this->assertSame('new.test', FonimoCustomerSettings::get($this->domain)['sip_domain']);
        Mail::fake();
        Redis::shouldReceive('throttle')->with('emails')->once()->andReturnSelf();
        Redis::shouldReceive('allow')->andReturnSelf();
        Redis::shouldReceive('every')->andReturnSelf();
        Redis::shouldReceive('then')->once()->andReturnUsing(fn ($callback) => $callback());
        Queue::pushed(SendAppCredentials::class)->sole()->handle();
        Mail::assertSent(FonimoCredentials::class, fn ($mail) => $mail->attributes['username'] === '100@office1'
            && $mail->attributes['domain'] === 'office1');
    }

    public function test_password_links_are_bound_to_the_assignment_and_redeemed_once(): void
    {
        $this->configure();
        DB::table('v_default_settings')->insert([
            'default_setting_uuid' => Str::uuid(), 'default_setting_category' => 'mobile_apps',
            'default_setting_subcategory' => 'dont_send_user_credentials',
            'default_setting_enabled' => 'true', 'default_setting_value' => 'true',
        ]);
        Http::fake(fn () => Http::response(['data' => ['uuid' => self::USER_UUID]]));
        $response = $this->apps->perform($this->domain, $this->extension, 'create');
        $this->assertArrayNotHasKey('password', $response['user']);
        Queue::assertPushed(SendAppCredentials::class, fn ($job) => ! isset($job->attributes['password']) && isset($job->attributes['password_url']));
        $link = DB::table('mobile_app_password_reset_links')->sole();
        $this->assertSame(MobileAppUsers::sole()->getKey(), $link->mobile_app_user_uuid);
        DB::table('v_extensions')->where('extension_uuid', $this->extension)->update(['extension' => '105']);
        FonimoCustomerSettings::save($this->domain, 'company', ['sip_domain' => 'new.test']);
        $page = Request::create($response['user']['password_url'], 'GET');
        $page->headers->set('X-Inertia', 'true');
        $page->setRouteResolver(fn () => app('router')->getRoutes()->match($page));
        $props = (new AppsCredentialsController())->getPasswordByToken($page)->toResponse($page)->getData(true)['props'];
        $this->assertSame('105@office1', $props['username']);
        $this->assertSame('office1', $props['domain']);
        $request = Request::create($response['user']['password_url'], 'POST');
        $request->setRouteResolver(fn () => app('router')->getRoutes()->match($request));
        $controller = new AppsCredentialsController();
        $data = $controller->retrievePasswordByToken($request, $this->providers, app(MobileAppCredentials::class))->getData(true);
        $this->assertNotEmpty($data['password']);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/105')
            && $request['username'] === '105' && $request['password'] === $data['password']);
        $this->assertNull($data['qrcode']);
        $this->assertDatabaseCount('mobile_app_password_reset_links', 0);
    }

    public function test_mixed_bulk_actions_use_the_assigned_driver_and_leave_foreign_accounts_untouched(): void
    {
        $this->configure();
        Http::fake(fn () => Http::response(['data' => ['uuid' => self::USER_UUID]]));
        $this->apps->perform($this->domain, $this->extension, 'enable');
        $other = (string) Str::uuid();
        DB::table('v_extensions')->insert(['domain_uuid' => $this->domain, 'extension_uuid' => $other, 'extension' => '200']);
        $this->legacy($other);
        $ringotel = Mockery::mock(RingotelApiService::class);
        $ringotel->shouldReceive('deactivateUser')->once()->with(['org_id' => 'org', 'user_id' => 'user']);
        $ringotel->shouldReceive('getUsers')->once()->with('org', 'branch')->andReturn([]);
        app()->instance(RingotelApiService::class, $ringotel);
        $result = (new AppsController())->bulkUserAction(Request::create('/', 'POST', [
            'items' => [$other, $this->extension, (string) Str::uuid()], 'action' => 'deactivate',
        ]), $this->apps)->getData(true);
        $this->assertCount(1, $result['failures']);
        $this->assertSame(2, MobileAppUsers::where('status', -1)->count());
        Http::assertSent(fn ($request) => $request->data() === ['softphone_enabled' => 'false']);
    }

    public function test_ringotel_import_skips_existing_assignments_and_repeated_imports(): void
    {
        $this->configure();
        Http::fake(fn () => Http::response(['data' => ['uuid' => self::USER_UUID]]));
        $this->apps->perform($this->domain, $this->extension, 'create');
        $other = (string) Str::uuid();
        DB::table('v_extensions')->insert(['extension_uuid' => $other, 'extension' => '102', 'domain_uuid' => $this->domain]);
        $api = Mockery::mock(RingotelApiService::class);
        $api->shouldReceive('getOrgIdByDomainUuid')->andReturn('org');
        $api->shouldReceive('getConnections')->andReturn([(object) ['id' => 'branch']]);
        $api->shouldReceive('getUsers')->andReturn([
            (object) ['id' => self::USER_UUID, 'extension' => '100', 'status' => 1],
            (object) ['id' => 'another-id', 'extension' => '102', 'status' => -1],
        ]);
        $request = Request::create('/', 'POST', ['domain_uuid' => $this->domain, 'org_id' => 'org']);
        $controller = new AppsController();
        $controller->syncUsers($request, $api);
        $controller->syncUsers($request, $api);
        $this->assertDatabaseCount('mobile_app_users', 2);
        $this->assertDatabaseHas('mobile_app_users', ['extension_uuid' => $this->extension, 'provider' => 'fonimo']);
        $this->assertDatabaseHas('mobile_app_users', ['extension_uuid' => $other, 'provider' => 'ringotel']);
    }

    public function test_a_new_ringotel_user_uses_the_account_connection_and_vendor_credentials(): void
    {
        $this->migrate();
        DB::table('v_domain_settings')->insert([
            'domain_setting_uuid' => Str::uuid(), 'domain_uuid' => $this->domain,
            'domain_setting_category' => 'app shell', 'domain_setting_subcategory' => 'ringotel_org_id',
            'domain_setting_enabled' => true, 'domain_setting_value' => 'local-org',
        ]);
        $ringotel = Mockery::mock(RingotelApiService::class)->makePartial();
        $ringotel->shouldReceive('getConnections')->with('local-org')->andReturn([(object) ['id' => 'branch', 'name' => 'Main']]);
        $ringotel->shouldReceive('createUser')->once()->withArgs(fn ($values) => $values['org_id'] === 'local-org'
            && $values['conn_id'] === 'branch' && $values['email'] === 'ada@example.test' && $values['noemail'])
            ->andReturn(['id' => 'ring', 'username' => '100', 'domain' => 'local', 'password' => 'issued', 'status' => 1]);
        app()->instance(RingotelApiService::class, $ringotel);
        $request = Request::create(route('apps.user.create'), 'POST', [
            'extension_uuid' => $this->extension, 'status' => 1, 'connection' => 'branch', 'org_id' => 'foreign',
        ]);
        $request->setRouteResolver(fn () => app('router')->getRoutes()->match($request));
        $response = (new AppsController())->userAction($request, $this->apps)->getData(true);
        $this->assertSame('issued', $response['user']['password']);
        $this->assertNotEmpty($response['qrcode']);
        $this->assertDatabaseHas('mobile_app_users', ['org_id' => 'local-org', 'provider' => 'ringotel', 'conn_id' => 'branch']);
    }

    public function test_a_legacy_password_link_cannot_reset_a_fonimo_replacement(): void
    {
        $this->configure();
        $id = $this->legacy($this->extension);
        DB::table('mobile_app_password_reset_links')->insert([
            'link_uuid' => Str::uuid(), 'extension_uuid' => $this->extension, 'token' => 'old', 'created_at' => now(),
        ]);
        $request = Request::create(route('appsGetPasswordByToken', 'old'), 'GET');
        $request->setRouteResolver(fn () => app('router')->getRoutes()->match($request));
        $controller = new AppsCredentialsController();
        $this->assertInstanceOf(\Inertia\Response::class, $controller->getPasswordByToken($request));
        DB::table('mobile_app_users')->where('mobile_app_user_uuid', $id)->update(['provider' => 'fonimo']);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $controller->getPasswordByToken($request);
    }

    public function test_unconfigured_fonimo_never_falls_back_to_ringotel(): void
    {
        $this->migrate();
        $this->providers->saveDefault(null, 'fonimo');
        $this->expectException(ValidationException::class);
        $this->apps->perform($this->domain, $this->extension, 'create');
    }

    public function test_suspension_does_not_activate_a_user_on_subsequent_password_sync(): void
    {
        $this->configure();
        Http::fake(fn () => Http::response(['data' => ['uuid' => self::USER_UUID]]));
        $this->apps->perform($this->domain, $this->extension, 'create');
        $user = MobileAppUsers::sole();
        DB::table('extension_advanced_settings')->insert([
            'setting_uuid' => Str::uuid(), 'extension_uuid' => $this->extension, 'suspended' => 1,
        ]);
        $this->apps->synchronize($this->domain, $user->getKey(), 'fonimo', 'suspend', '100');
        $this->apps->synchronize($this->domain, $user->getKey(), 'fonimo', 'password', '100');
        $this->assertSame(-1, (int) $user->refresh()->status);
        Http::assertSentCount(3);
        Http::assertSent(fn ($request) => $request->data() === ['softphone_enabled' => 'false']);
        Http::assertSent(fn ($request) => $request->data() === ['sip_password' => 'sip-secret']);
    }

    public function test_failed_removal_preserves_mapping_and_skips_stale_jobs(): void
    {
        $this->configure();
        Http::fakeSequence()->push(['data' => ['uuid' => self::USER_UUID]])->push([], 503);
        $this->apps->perform($this->domain, $this->extension, 'enable');
        $user = MobileAppUsers::sole();
        $this->apps->synchronize($this->domain, $user->getKey(), 'ringotel', 'delete', '100');
        $this->apps->synchronize((string) Str::uuid(), $user->getKey(), 'fonimo', 'delete', '100');
        try {
            $this->apps->perform($this->domain, $this->extension, 'remove');
            $this->fail('Expected rejection');
        } catch (ValidationException) {
            $this->assertDatabaseCount('mobile_app_users', 1);
            Http::assertSentCount(2);
        }
    }

    public function test_global_credentials_require_settings_permission(): void
    {
        $this->configure();
        session(['permissions' => [(object) ['permission_name' => 'extension_mobile_app_settings']]]);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(MobileAppSettingsController::class)->settings('fonimo');
    }

    public function test_rejected_create_does_not_assign_or_mail_credentials(): void
    {
        $this->configure();
        Http::fake(fn () => Http::response(['error' => 'private response'], 409));
        try {
            $this->apps->perform($this->domain, $this->extension, 'create');
            $this->fail('Expected rejection');
        } catch (ValidationException $e) {
            $this->assertStringNotContainsString('private response', $e->getMessage());
        }
        $this->assertDatabaseCount('mobile_app_users', 0);
        Queue::assertNothingPushed();
    }
}
