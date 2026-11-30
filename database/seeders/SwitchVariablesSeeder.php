<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class SwitchVariablesSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('LOCK TABLE v_vars IN SHARE ROW EXCLUSIVE MODE');
            }

            // Existing installations with more than two variables already own their catalog.
            $existing = DB::table('v_vars')->limit(3)->get(['var_category', 'var_name', 'var_hostname']);
            if ($existing->count() <= 2) {
                $defaults = [];
                foreach ($this->templateVariables() as $variable) {
                    if (!$existing->contains(fn ($row) => blank($row->var_hostname)
                        && $row->var_category === $variable['var_category'] && $row->var_name === $variable['var_name'])) {
                        $defaults[] = ['var_uuid' => (string) Str::uuid()] + $variable;
                    }
                }
                DB::table('v_vars')->insert($defaults);
            }

            $iso = DB::table('v_default_settings')
                ->where('default_setting_category', 'domain')
                ->where('default_setting_subcategory', 'country')
                ->where('default_setting_name', 'iso_code')
                ->where('default_setting_enabled', 'true')
                ->value('default_setting_value');
            if (!$iso) {
                return;
            }
            require public_path('resources/countries.php');
            if (isset($countries[$iso])) {
                $globalDefaults = DB::table('v_vars')->where('var_category', 'Defaults')
                    ->where(fn ($query) => $query->whereNull('var_hostname')->orWhere('var_hostname', ''));
                $names = $globalDefaults->pluck('var_name');
                $order = (int) $globalDefaults->max('var_order');
                foreach (['default_country' => 'isocode', 'default_countrycode' => 'countrycode', 'default_exitcode' => 'exitcode'] as $name => $key) {
                    if ($names->contains($name)) {
                        continue;
                    }
                    DB::table('v_vars')->insert([
                        'var_uuid' => (string) Str::uuid(), 'var_category' => 'Defaults', 'var_name' => $name,
                        'var_value' => $countries[$iso][$key], 'var_enabled' => 'true', 'var_order' => ++$order,
                    ]);
                }
            }
        });
    }

    private function templateVariables(): array
    {
        $sources = [
            '/usr/share/examples/fusionpbx/resources/templates/conf/vars.xml',
            '/usr/local/share/fusionpbx/resources/templates/conf/vars.xml',
            '/usr/local/www/fusionpbx/app/switch/resources/conf/vars.xml',
            '/var/www/fusionpbx/app/switch/resources/conf/vars.xml',
            public_path('app/switch/resources/conf/vars.xml'),
        ];
        $source = collect($sources)->first(fn ($path) => is_file($path));
        $xml = $source ? simplexml_load_file($source, options: LIBXML_NONET) : false;
        if ($xml === false || !count($xml->{'X-PRE-PROCESS'})) {
            throw new RuntimeException('Unable to load the FreeSWITCH variable defaults from vars.xml.');
        }

        $variables = [];
        foreach ($xml->{'X-PRE-PROCESS'} as $node) {
            [$name, $value] = array_pad(explode('=', (string) $node['data'], 2), 2, null);
            $variables[] = [
                'var_category' => (string) $node['category'], 'var_name' => $name, 'var_value' => $value,
                'var_command' => (string) $node['cmd'], 'var_enabled' => (string) $node['enabled'],
            ];
        }

        return $variables;
    }
}
