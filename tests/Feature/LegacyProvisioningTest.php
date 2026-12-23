<?php

namespace Tests\Feature;

use App\Models\Devices;
use App\Services\Install\BundledAppCatalog;
use App\Services\Install\InstallSchema;
use App\Services\Provisioning\Legacy\LineVariables;
use App\Services\Provisioning\Legacy\ProvisioningTarget;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class LegacyProvisioningTest extends TestCase
{
    private const MAC = '0004f2aabbcc';
    private const DOMAIN = '37dbf572-3811-4a09-978e-885659ce1b98';
    private const DEVICE = 'b4def381-83a3-4823-a94c-58975667bbcb';

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/provision-'.bin2hex(random_bytes(8));
        mkdir($this->directory.'/public', 0700, true);
        $this->app->usePublicPath($this->directory.'/public');
        $this->app->useStoragePath($this->directory.'/storage');
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
        ]);
        DB::purge('sqlite');
        $schema = app(InstallSchema::class);
        $schema->ensureDomainsSchema();
        $schema->ensureSettingsSchema();
        $schema->ensureDevicesSchema();
        $schema->ensureContactDirectorySchema();
        DB::statement('alter table v_devices add column device_key_template_uuid text');
        DB::statement('create table device_keys (device_uuid text, device_key_uuid text, key_area text, key_index int, key_type text, key_value text, key_label text)');
        DB::statement('create table device_key_templates (domain_uuid text, device_key_template_uuid text, enabled text)');
        DB::statement('create table device_key_template_keys (device_key_template_uuid text, device_key_template_key_uuid text, key_area text, key_index int, key_type text, key_value text, key_label text)');
        DB::table('v_domains')->insert(['domain_uuid' => self::DOMAIN, 'domain_name' => 'localhost', 'domain_enabled' => true]);
        DB::table('v_devices')->insert([
            'device_uuid' => self::DEVICE, 'domain_uuid' => self::DOMAIN,
            'device_enabled' => 'true', 'device_address' => self::MAC,
            'device_vendor' => 'polycom', 'device_template' => 'polycom/6.x',
        ]);
        $this->setting('enabled', 'true', 'boolean');
        $this->setting('http_auth_enabled', 'true', 'boolean');
        $this->setting('http_auth_username', 'phone');
        $this->setting('http_auth_password', 'secret', 'array');
        $this->setting('http_auth_type', 'basic');
    }

    protected function tearDown(): void
    {
        DB::purge('sqlite');
        if (isset($this->directory)) {
            File::deleteDirectory($this->directory);
        }
        parent::tearDown();
    }

    private function setting(string $key, string $value, string $type = 'text', string $scope = 'default'): void
    {
        $prefix = $scope.'_setting_';
        $row = [
            $prefix.'uuid' => (string) Str::uuid(), $prefix.'category' => 'provision',
            $prefix.'subcategory' => $key, $prefix.'name' => $type,
            $prefix.'value' => $value, $prefix.'enabled' => 'true',
        ];
        if ($scope === 'domain') {
            $row['domain_uuid'] = self::DOMAIN;
        }
        DB::table('v_'.$scope.'_settings')->insert($row);
    }

    public function test_the_installer_ignores_stale_public_provisioning_code(): void
    {
        mkdir(public_path('app/provision'), 0700, true);
        file_put_contents(public_path('app/provision/app_config.php'), '<?php throw new RuntimeException("retired catalog");');
        (new BundledAppCatalog())->createTables();
        $this->assertFileExists(public_path('app/provision/app_config.php'));
    }

    public function test_old_filename_aliases_and_user_agent_resolution(): void
    {
        $mac = self::MAC;
        foreach ([
            "algom$mac.conf" => 'algom{$mac}.conf',
            "MN_{$mac}.cfg" => 'MN_{$mac}.cfg',
            "cfg$mac" => '', "cfg$mac.xml" => '', "$mac.cfg" => '', "$mac.xml" => '',
            "$mac/phonebook.xml" => 'phonebook.xml', "pb/$mac/phonebook.xml" => 'phonebook.xml',
            "phone$mac.cfg" => 'phoneMAC.cfg', "VVX600-$mac.cfg" => 'custom.cfg',
            "Trio8800-$mac.cfg" => 'custom.cfg', "$mac-sip.cfg" => 'sip.cfg',
            "$mac-registration.cfg" => '{$mac}-registration.cfg', "$mac-phone.cfg" => '',
            "file/test.xml?name=SEP$mac" => 'test.xml', "VCS754_{$mac}.cfg" => '',
            "pb$mac/directory.xml" => 'directory.xml', "$mac-contacts.cfg" => '{$mac}-contacts.cfg',
            "$mac-smartblf.cfg" => '{$mac}-smartblf.cfg', "index.php?address=$mac" => '',
            "?mac=$mac&file=%7B%24mac%7D.cfg" => '{$mac}.cfg',
            'y000000000000.boot' => 'y000000000000.boot', 'y000000000108.cfg' => 'y000000000108.cfg',
        ] as $path => $file) {
            foreach (['/provision/', '/app/provision/'] as $prefix) {
                $request = Request::create($prefix.$path);
                $request->headers->set('User-Agent', 'Yealink SIP-T46U 1.0 00:04:F2:AA:BB:CC');
                $target = ProvisioningTarget::resolve($request);
                $this->assertSame($mac, $target?->mac, $path);
                $this->assertSame($file, $target?->file, $path);
            }
        }
        $request = Request::create('/app/provision/directories/000000000000-directory.xml');
        $request->headers->set('User-Agent', 'PolycomVVX-VVX_600-UA/6.4 SN:'.$mac);
        $this->assertSame('{$mac}-directory.xml', ProvisioningTarget::resolve($request)?->file);
    }

    public function test_retired_upload_paths_never_read_or_write_public_files(): void
    {
        $this->withBasicAuth('phone', 'secret');
        foreach (['calls' => 'calls.xml', 'phoneconfigs' => 'phone.cfg', 'logs' => 'app.log',
            'directories' => 'directory.xml', 'corefiles' => 'core.tar.gz'] as $bucket => $file) {
            $relative = $bucket.'/'.self::MAC.'-'.$file;
            $stored = public_path('app/provision/'.$relative);
            mkdir(dirname($stored), 0700, true);
            file_put_contents($stored, 'existing');
            file_put_contents(dirname($stored).'/stale.ld', 'stale');
            foreach (['/app/provision/', '/provision/'] as $prefix) {
                $this->get($prefix.$relative)->assertNotFound();
                $this->head($prefix.$relative)->assertNotFound();
                $this->get($prefix.$bucket.'/stale.ld')->assertNotFound();
                $this->put($prefix.$relative)->assertMethodNotAllowed();
                $this->put($prefix.$relative.'.new')->assertMethodNotAllowed();
                $this->assertSame('existing', file_get_contents($stored));
                $this->assertFileDoesNotExist($stored.'.new');
            }
        }
        $this->assertNull(DB::table('v_devices')->value('device_provisioned_date'));
    }

    public function test_retired_settings_do_not_contact_a_remote_server_or_enroll_unknown_devices(): void
    {
        Http::fake();
        $this->setting('auto_insert_enabled', 'true', 'boolean');
        $this->setting('auto_insert_enabled', 'true', 'boolean', 'domain');
        $this->withServerVariables(['auth_server' => 'https://fixture.invalid']);
        $this->get('/app/provision/'.self::MAC.'.cfg')->assertUnauthorized();
        $this->withBasicAuth('phone', 'secret');
        $this->get('/provision/001565abc123.cfg')->assertNotFound();
        $this->assertDatabaseCount('v_devices', 1);
        Http::assertNothingSent();
    }

    public function test_configuration_uses_effective_credentials_and_rejects_unknown_files(): void
    {
        $path = '/app/provision/'.self::MAC.'.cfg';
        $this->setting('template_dir', $this->templateRoot());
        $this->setting('http_auth_password', 'rotated', 'array', 'domain');
        $this->get($path)->assertUnauthorized();
        $this->withBasicAuth('phone', 'secret')->get($path)->assertUnauthorized();
        $this->withBasicAuth('phone', 'rotated')->get($path)->assertOk();
        $this->get('/app/provision/index.php?mac='.self::MAC.'&file=..%2Findex.php')->assertNotFound();
        $this->get('/app/provision/resources/classes/provision.php')->assertNotFound();
        DB::table('v_devices')->update(['device_enabled' => 'false']);
        $this->get($path)->assertNotFound();
    }

    public function test_digest_authenticates_the_original_config_uri_and_rejects_replay(): void
    {
        $this->setting('template_dir', $this->templateRoot());
        $this->setting('http_auth_type', 'digest', 'text', 'domain');
        $path = '/app/provision/'.self::MAC.'.cfg?x=123';
        $header = $this->get($path)->assertUnauthorized()->headers->get('WWW-Authenticate');
        $this->assertStringStartsWith('Digest realm=""', $header);
        preg_match('/nonce="([^"]+)"/', $header, $parts);
        $nonce = $parts[1];
        $hash = md5(md5('phone::secret').":$nonce:00000001:xyz:auth:".md5('GET:'.$path));
        $auth = 'Digest username="phone", realm="", nonce="'.$nonce.'", uri="'.$path.'", qop=auth, nc=00000001, cnonce="xyz", response="'.$hash.'"';
        $this->withHeader('Authorization', $auth)->get($path)->assertOk();
        $this->get($path)->assertUnauthorized();
        $this->assertNotNull(DB::table('v_devices')->value('device_provisioned_date'));
    }

    public function test_existing_vendor_assets_remain_available_without_running_old_php(): void
    {
        mkdir(public_path('app/polycom/resources/firmware'), 0700, true);
        mkdir(public_path('app/provision'), 0700, true);
        file_put_contents(public_path('app/polycom/resources/firmware/sip.ld'), 'firmware');
        file_put_contents(public_path('app/provision/Yealink.png'), 'image');
        $this->get('/app/provision/sip.ld')->assertOk()->assertHeader('Content-Length', '8');
        $this->head('/provision/Yealink.png')->assertOk()->assertHeader('Content-Length', '5');
        $this->get('/app/provision/Yealink.png.php')->assertNotFound();
    }

    public function test_cidr_and_domain_filter_are_cumulative(): void
    {
        $this->setting('http_auth_enabled', 'false', 'boolean', 'domain');
        $this->setting('cidr', '192.0.2.0/24', 'array');
        $this->withBasicAuth('phone', 'secret')->get('/app/provision/'.self::MAC.'.cfg')->assertNotFound();
        $this->setting('http_domain_filter', 'true', 'boolean');
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.7'])->get('https://other.test/provision/'.self::MAC.'.cfg')->assertNotFound();
    }

    public function test_smarty_boot_and_subsequent_mac_config_requests(): void
    {
        $root = public_path('resources/templates/provision');
        mkdir($root.'/localhost/yealink/t46u', 0700, true);
        $this->setting('template_dir', $root);
        $this->setting('yealink_overwrite_mode', '1');
        DB::table('v_devices')->update(['device_vendor' => 'yealink', 'device_template' => 'yealink/t46u']);
        copy($this->templateRoot().'/yealink/t46u/y000000000000.boot', $root.'/localhost/yealink/t46u/y000000000000.boot');
        file_put_contents($root.'/localhost/yealink/t46u/{$mac}.cfg', '{$mac}:{$lines.1.user_id}:{$sip_port}:{$user_password_1}:{$domain_name}:{$test_setting}');
        DB::table('v_device_lines')->insert([
            'device_line_uuid' => (string) Str::uuid(), 'device_uuid' => self::DEVICE, 'domain_uuid' => self::DOMAIN,
            'line_number' => '1', 'user_id' => '101', 'password' => 'p', 'display_name' => 'Desk',
        ]);
        DB::table('v_device_settings')->insert([
            'device_setting_uuid' => (string) Str::uuid(), 'device_uuid' => self::DEVICE, 'domain_uuid' => self::DOMAIN,
            'device_setting_enabled' => 'true', 'device_setting_subcategory' => 'test_setting', 'device_setting_value' => 'custom',
        ]);
        $this->withBasicAuth('phone', 'secret')->withHeader('User-Agent', 'Yealink SIP-T46U 1.0 '.self::MAC);
        $this->get('/app/provision/y000000000000.boot')->assertOk()->assertSee(self::MAC.'.cfg')->assertSee('overwrite_mode = 1');
        $body = self::MAC.':101:5060:p:localhost:custom';
        $this->get('/provision/'.self::MAC.'.cfg')->assertOk()->assertContent($body);
        $this->get('/app/provision/index.php?mac='.self::MAC)->assertContent($body);
        $this->head('/app/provision/?address='.self::MAC)->assertHeader('Content-Length', strlen($body));
        $this->withHeader('Range', 'bytes=0-3')->get('/app/provision/'.self::MAC.'.cfg')
            ->assertStatus(206)->assertContent('0004');
        $this->assertNotNull(DB::table('v_devices')->value('device_provisioned_date'));
    }

    public function test_linked_smarty_models_must_match_the_shipped_vendor_and_model(): void
    {
        $root = public_path('resources/templates/provision');
        mkdir($root.'/yealink', 0700, true);
        symlink(resource_path('provisioning/yealink/ax83h'), $root.'/yealink/ax83h');
        symlink(resource_path('provisioning/yealink/ax83h'), $root.'/yealink/other');
        $this->setting('template_dir', $root);
        DB::table('v_devices')->update(['device_vendor' => 'yealink', 'device_template' => 'yealink/ax83h']);
        $this->withBasicAuth('phone', 'secret')->withHeader('User-Agent', 'Yealink SIP-AX83H '.self::MAC);
        $url = '/app/provision/y000000000000.boot?mac='.self::MAC;
        $this->get($url)->assertOk()->assertSee('y000000000180.cfg')->assertSee(self::MAC.'.cfg');
        DB::table('v_devices')->update(['device_template' => 'yealink/other']);
        $this->get($url)->assertNotFound();
    }

    public function test_polycom_templates_no_longer_advertise_the_old_upload_directories(): void
    {
        $this->setting('template_dir', $this->templateRoot());
        $this->setting('polycom_log_directory', 'logs');
        $this->withBasicAuth('phone', 'secret');
        foreach (['6.x', '6.3'] as $version) {
            DB::table('v_devices')->update(['device_template' => 'polycom/'.$version]);
            $this->get('/app/provision/'.self::MAC.'.cfg')->assertOk()
                ->assertSee('CONFIG_FILES=', false)
                ->assertDontSee('LOG_FILE_DIRECTORY=', false)
                ->assertDontSee('OVERRIDES_DIRECTORY=', false)
                ->assertDontSee('CALL_LISTS_DIRECTORY=', false)
                ->assertDontSee('CONTACTS_DIRECTORY=', false)
                ->assertDontSee('COREFILE_DIRECTORY=', false);
        }
    }

    public function test_polycom_phonebooks_are_generated_without_public_upload_storage(): void
    {
        $root = $this->templateRoot();
        $this->setting('template_dir', $root);
        $uuid = (string) Str::uuid();
        DB::table('v_contacts')->insert(['contact_uuid' => $uuid, 'domain_uuid' => self::DOMAIN, 'contact_name_given' => 'Casey']);
        DB::table('v_contact_phones')->insert([
            'contact_phone_uuid' => (string) Str::uuid(), 'contact_uuid' => $uuid, 'domain_uuid' => self::DOMAIN,
            'phone_type_voice' => 1, 'phone_number' => '101',
        ]);
        $this->withBasicAuth('phone', 'secret')->withHeader('User-Agent', 'PolycomVVX-VVX_600-UA/6.4 SN:'.self::MAC);
        foreach (['/app/provision/directories/', '/provision/'] as $prefix) {
            $this->get($prefix.'000000000000-directory.xml')
                ->assertOk()->assertSee('<fn>Casey</fn>', false)->assertSee('<ct>101</ct>', false);
        }
        $this->get('/app/provision/directories/'.self::MAC.'-directory.xml')->assertNotFound();
        $this->assertDirectoryDoesNotExist(public_path('app/provision'));
    }

    public function test_key_precedence_and_line_name_are_preserved(): void
    {
        DB::statement('create table v_extensions (domain_uuid text, extension text, effective_caller_id_name text, directory_first_name text, directory_last_name text)');
        DB::table('v_extensions')->insert(['domain_uuid' => self::DOMAIN, 'extension' => '101', 'effective_caller_id_name' => 'Main desk']);
        DB::table('v_device_lines')->insert([
            'device_line_uuid' => (string) Str::uuid(), 'device_uuid' => self::DEVICE, 'domain_uuid' => self::DOMAIN,
            'line_number' => '1', 'user_id' => '101', 'auth_id' => '101',
        ]);
        $profile = (string) Str::uuid();
        $template = (string) Str::uuid();
        DB::table('v_devices')->update(['device_vendor' => 'yealink', 'device_profile_uuid' => $profile, 'device_key_template_uuid' => $template]);
        DB::table('device_key_templates')->insert(['device_key_template_uuid' => $template, 'domain_uuid' => self::DOMAIN, 'enabled' => 'true']);
        foreach ([1, 2, 3, 4] as $index) {
            DB::table('v_device_profile_keys')->insert([
                'device_profile_key_uuid' => (string) Str::uuid(), 'device_profile_uuid' => $profile, 'domain_uuid' => self::DOMAIN,
                'profile_key_category' => 'line', 'profile_key_vendor' => 'yealink', 'profile_key_line' => 1,
                'profile_key_type' => '13', 'profile_key_id' => $index, 'profile_key_value' => '200',
            ]);
            if ($index >= 2) {
                DB::table('device_key_template_keys')->insert([
                    'device_key_template_key_uuid' => (string) Str::uuid(), 'device_key_template_uuid' => $template,
                    'key_area' => 'main', 'key_index' => $index, 'key_type' => 'speed_dial', 'key_value' => '300',
                ]);
            }
            if ($index >= 3) {
                DB::table('v_device_keys')->insert([
                    'device_key_uuid' => (string) Str::uuid(), 'device_uuid' => self::DEVICE, 'domain_uuid' => self::DOMAIN,
                    'device_key_category' => 'line', 'device_key_vendor' => 'yealink', 'device_key_line' => 1,
                    'device_key_type' => '13', 'device_key_id' => $index, 'device_key_value' => '400',
                ]);
            }
        }
        DB::table('device_keys')->insert([
            'device_uuid' => self::DEVICE, 'device_key_uuid' => (string) Str::uuid(), 'key_area' => 'main',
            'key_index' => 4, 'key_type' => 'speed_dial', 'key_value' => '500',
        ]);
        $device = Devices::findOrFail(self::DEVICE);
        $device->domain_name = 'localhost';
        $vars = app(LineVariables::class)->build($device, ['line_display_name_format' => '{name}']);
        $this->assertSame('Main desk', $vars['display_name_1']);
        $this->assertSame(['200', '300', '400', '500'], array_column($vars['keys']['line'], 'device_key_value'));
        $this->assertSame('500', $vars['line_key_value_4']);
    }

    public function test_panasonic_user_agent_retains_the_handsets_own_placeholders(): void
    {
        $this->setting('template_dir', $this->templateRoot());
        foreach (['utg200b', 'utg300b'] as $model) {
            DB::table('v_devices')->update(['device_vendor' => 'panasonic', 'device_template' => 'panasonic/'.$model]);
            $this->withBasicAuth('phone', 'secret')->get('/app/provision/'.self::MAC.'.xml')
                ->assertOk()->assertSee('Panasonic_{MODEL}/{fwver} ({mac})', false);
        }
    }

    private function templateRoot(): string
    {
        $root = base_path('public/resources/templates/provision');
        if (! is_dir($root)) {
            $this->markTestSkipped('Requires the separate public provisioning template catalog.');
        }

        return $root;
    }
}
