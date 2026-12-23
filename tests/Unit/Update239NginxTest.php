<?php

namespace Tests\Unit;

use App\Console\Commands\Updates\Update239;
use App\Services\Install\InstallSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class Update239NginxTest extends TestCase
{
    private string $directory;
    private string $site;
    private Update239 $update;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/provision-nginx-'.bin2hex(random_bytes(8));
        mkdir($this->directory, 0700);
        $this->site = $this->directory.'/site.conf';
        $this->update = new class($this->site) extends Update239 {
            public array $calls = [];
            public string $fail = '';
            public string $extra = '';

            public function __construct(private string $site) {}

            public function patch(string $config): array
            {
                return $this->patchNginxConfig($config);
            }

            protected function nginxBackupRoot(): string
            {
                return dirname($this->site).'/backups';
            }

            protected function runNginxCommand(array $command): string
            {
                $this->calls[] = $key = implode(' ', $command);
                if ($key === $this->fail) {
                    $this->fail = '';
                    throw new RuntimeException('test failure');
                }

                return "# configuration file {$this->site}:\n".file_get_contents($this->site).$this->extra;
            }
        };
        file_put_contents($this->site, $this->legacySite());
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);
        parent::tearDown();
    }

    private function legacySite(): string
    {
        return str_replace('ROOT', public_path(), <<<'NGINX'
# server { root ROOT; }
server {
    listen 80;
    location /.well-known/ { root ROOT; }
    location / { return 301 https://$host$request_uri; }
}
server {
    root ROOT;
    location / { try_files $uri $uri/ /index.php?$query_string; }
    location /app/provision/calls { dav_methods off; }
    rewrite "^.*/provision/([a-f0-9]{12})\.cfg" /app/provision/index.php?mac=$1 last;
    location ~ \.php$ { fastcgi_pass unix:/run/php/php-fpm.sock; }
}
NGINX);
    }

    public function test_update_only_patches_application_sites_once_and_before_legacy_rewrites(): void
    {
        $this->assertTrue($this->update->afterRouteCache());
        $config = file_get_contents($this->site);
        $this->assertSame(1, substr_count($config, 'rewrite ^/(?:app/)?provision(?:/|$) /index.php last;'));
        $this->assertStringStartsWith(explode('server {'."\n".'    root', $this->legacySite())[0], $config);
        $this->assertLessThan(strpos($config, 'rewrite "^.*'), strpos($config, 'rewrite ^/'));
        $this->assertStringContainsString('dav_methods off;', $config);
        $this->assertSame($this->legacySite(), file_get_contents(glob($this->directory.'/backups/*/*.conf')[0]));
        $this->assertTrue($this->update->afterRouteCache());
        $this->assertSame($config, file_get_contents($this->site));
        $this->assertSame(['nginx -T', 'nginx -t', 'systemctl reload nginx', 'nginx -T'], $this->update->calls);
        $this->expectOutputRegex('/Validated nginx/');
    }

    public function test_only_the_new_line_is_inserted_when_the_vendor_rules_are_customized(): void
    {
        $custom = str_replace('ROOT', public_path(), <<<'NGINX'
# Administrator's custom site
server   {
    listen 8443 ssl;
    # Custom provisioning rewrite
    rewrite "^/app/provision/client-([A-F0-9]{12})\.cfg$" /custom/$1.cfg last;
    root "ROOT/";
    location / { try_files $uri $uri/ /index.php?$args; }
    location ~ \.php$ { fastcgi_pass unix:/run/php/custom.sock; }
}
NGINX);

        foreach (["\n", "\r\n"] as $newline) {
            $original = str_replace("\n", $newline, $custom);
            $expected = str_replace('server   {', 'server   {'.$newline.'    rewrite ^/(?:app/)?provision(?:/|$) /index.php last;', $original);
            $this->assertSame([$expected, 1], $this->update->patch($original));
            $this->assertSame([$expected, 1], $this->update->patch($expected));
        }
    }

    public function test_rejected_config_or_reload_restores_the_previous_file(): void
    {
        foreach (['nginx -t', 'systemctl reload nginx'] as $error) {
            $this->update->calls = [];
            $this->update->fail = $error;
            $this->assertFalse($this->update->afterRouteCache());
            $this->assertSame($this->legacySite(), file_get_contents($this->site));
            $this->assertSame($error === 'nginx -t' ? ['nginx -T', 'nginx -t']
                : ['nginx -T', 'nginx -t', $error, 'nginx -t', $error], $this->update->calls);
        }
        $this->expectOutputRegex('/Restored Nginx/');
    }

    public function test_install_templates_include_the_rule_only_on_application_servers(): void
    {
        foreach (['nginx_site_config.conf' => 2, 'nginx_fspbx_internal.conf' => 1] as $file => $count) {
            $config = str_replace('/var/www/fspbx/public', public_path(), file_get_contents(base_path('install/'.$file)));
            $this->assertSame([$config, $count], $this->update->patch($config));
            $this->assertSame($count, substr_count($config, 'rewrite ^/(?:app/)?provision(?:/|$) /index.php last;'));
        }
    }

    public function test_update_activates_laravel_even_with_both_retired_settings(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        app(InstallSchema::class)->ensureSettingsSchema();
        DB::table('v_domain_settings')->insert([
            'domain_setting_uuid' => (string) Str::uuid(), 'domain_setting_category' => 'provision',
            'domain_setting_subcategory' => 'auto_insert_enabled', 'domain_setting_enabled' => 'true',
            'domain_setting_value' => 'true',
        ]);
        $this->update->extra = "\nfastcgi_param auth_server https://fixture.invalid;\n";

        $this->assertTrue($this->update->afterRouteCache());
        $this->assertSame(['nginx -T', 'nginx -t', 'systemctl reload nginx'], $this->update->calls);
        $this->assertStringContainsString('rewrite ^/(?:app/)?provision(?:/|$) /index.php last;', file_get_contents($this->site));
        $this->expectOutputRegex('/Validated nginx/');
    }

    public function test_nginx_discovery_failure_leaves_the_site_untouched(): void
    {
        $this->update->fail = 'nginx -T';
        $this->assertFalse($this->update->afterRouteCache());
        $this->assertSame(['nginx -T'], $this->update->calls);
        $this->assertSame($this->legacySite(), file_get_contents($this->site));
        $this->expectOutputRegex('/Could not complete nginx provisioning update/');
    }
}
