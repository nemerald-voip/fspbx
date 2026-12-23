<?php

namespace App\Services\Install;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class BundledAppCatalog
{
    private array $apps;

    public function __construct()
    {
        $apps = [];
        // Older public packages can still contain retired catalogs.
        $paths = array_diff(glob(public_path('{app,core,themes}/*/app_config.php'), GLOB_BRACE), [
            public_path('app/dialplans/app_config.php'),
            public_path('app/fanvil/app_config.php'),
            public_path('app/flyingvoice/app_config.php'),
            public_path('app/grandstream/app_config.php'),
            public_path('app/htek/app_config.php'),
            public_path('app/polycom/app_config.php'),
            public_path('app/provision/app_config.php'),
            public_path('app/snom/app_config.php'),
            public_path('app/swissvoice/app_config.php'),
            public_path('app/yealink/app_config.php'),
            public_path('core/authentication/app_config.php'),
            public_path('core/databases/app_config.php'),
            public_path('core/groups/app_config.php'),
            public_path('core/menu/app_config.php'),
            public_path('core/permissions/app_config.php'),
            public_path('core/users/app_config.php'),
            public_path('core/user_logs/app_config.php'),
            public_path('core/user_settings/app_config.php'),
            public_path('core/default_settings/app_config.php'),
            public_path('core/domain_settings/app_config.php'),
            public_path('themes/default/app_config.php'),
        ]);
        foreach ($paths as $path) {
            $x = count($apps);
            require $path;
        }
        $this->apps = $apps;
    }

    public function createTables(): void
    {
        foreach ($this->apps as $app) {
            foreach ($app['db'] ?? [] as $definition) {
                $name = $definition['table']['name'];
                $name = is_array($name) ? $name['text'] : $name;
                if (Schema::hasTable($name)) {
                    continue;
                }
                Schema::create($name, function (Blueprint $table) use ($definition) {
                    foreach ($definition['fields'] as $field) {
                        if (($field['deprecated'] ?? '') === 'true') {
                            continue;
                        }
                        $name = is_array($field['name']) ? $field['name']['text'] : $field['name'];
                        $type = is_array($field['type']) ? $field['type']['pgsql'] : $field['type'];
                        $column = $table->rawColumn($name, $type);
                        if (($field['key']['type'] ?? '') === 'primary') {
                            $column->primary();
                        } else {
                            $column->nullable();
                        }
                    }
                });
            }
        }
    }

    public function seedDefaults(InstallSchema $schema): void
    {
        DB::transaction(function () use ($schema) {
            $groups = [
                'superadmin' => [80, 'Super Administrator'],
                'admin' => [50, 'Administrator'],
                'user' => [30, 'User'],
                'agent' => [20, 'Call Center Agent'],
                'fax' => [20, 'Fax User'],
                'public' => [10, 'Public'],
            ];
            foreach ($groups as $name => [$level, $label]) {
                if (!DB::table('v_groups')->whereNull('domain_uuid')->where('group_name', $name)->exists()) {
                    DB::table('v_groups')->insert([
                        'group_uuid' => (string) Str::uuid(), 'group_name' => $name, 'group_level' => $level,
                        'group_description' => $label.' Group', 'group_protected' => 'false',
                    ]);
                }
            }

            // A retry must preserve grants deliberately removed after the initial setup.
            $grantDefaults = DB::table('v_group_permissions')->whereNull('domain_uuid')->doesntExist();
            app(DatabaseSeeder::class)->seedInstallUserPermissions($schema, $grantDefaults);
            foreach ($this->apps as $app) {
                $permissions = [];
                foreach ($app['permissions'] ?? [] as $permission) {
                    $permissions[$permission['name']] = $grantDefaults ? ($permission['groups'] ?? []) : [];
                }
                if ($permissions) {
                    $schema->seedPermissions($permissions, $app['name'], $app['uuid']);
                }
                $settings = [];
                foreach ($app['default_settings'] ?? [] as $setting) {
                    $settings[] = $setting + ['app_uuid' => $app['uuid'], 'default_setting_order' => null];
                }
                if ($settings) {
                    DB::table('v_default_settings')->insertOrIgnore($settings);
                }
            }

            DB::unprepared(File::get(database_path('seeders/data/account-directory.sql')));
        });
    }
}
