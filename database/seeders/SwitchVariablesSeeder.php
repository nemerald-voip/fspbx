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
        });
    }

    private function templateVariables(): array
    {
        $source = resource_path('freeswitch_conf/vars.xml');
        $xml = is_file($source) ? simplexml_load_file($source, options: LIBXML_NONET) : false;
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
