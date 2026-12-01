<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class SipProfileDefaultsSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('LOCK TABLE v_sip_profiles, v_sofia_global_settings IN SHARE ROW EXCLUSIVE MODE');
            }
            $this->seedSofiaGlobalSettings();

            if (DB::table('v_sip_profiles')->exists()) {
                return;
            }

            foreach ($this->profileFiles() as $file) {
                $profile = simplexml_load_file($file, options: LIBXML_NONET);
                if ($profile === false || trim((string) $profile['name']) === '') {
                    throw new RuntimeException("Invalid SIP profile in {$file}.");
                }
                $name = (string) $profile['name'];
                if ((string) $profile['enabled'] === 'false' || $name === '{v_sip_profile_name}') {
                    continue;
                }

                $uuid = (string) Str::uuid();
                DB::table('v_sip_profiles')->insert([
                    'sip_profile_uuid' => $uuid,
                    'sip_profile_name' => $name,
                    'sip_profile_enabled' => 'true',
                    'sip_profile_description' => match ($name) {
                        'internal' => 'The internal profile requires endpoint registration and binds to port 5060 by default.',
                        'external' => 'The external profile accepts anonymous calls in the public context and binds to port 5080 by default.',
                        'internal-ipv6' => 'The internal profile for IPv6 endpoints.',
                        'external-ipv6' => 'The external profile for IPv6 calls.',
                        'lan' => 'The internal profile bound to the LAN IP.',
                        default => '',
                    },
                ]);
                foreach ($profile->domains->domain as $domain) {
                    DB::table('v_sip_profile_domains')->insert([
                        'sip_profile_domain_uuid' => (string) Str::uuid(),
                        'sip_profile_uuid' => $uuid,
                        'sip_profile_domain_name' => (string) $domain['name'],
                        'sip_profile_domain_alias' => (string) $domain['alias'],
                        'sip_profile_domain_parse' => (string) $domain['parse'],
                    ]);
                }
                $settings = [];
                foreach ($profile->settings->param as $param) {
                    $settings[] = [
                        'sip_profile_setting_uuid' => (string) Str::uuid(),
                        'sip_profile_uuid' => $uuid,
                        'sip_profile_setting_name' => (string) $param['name'],
                        'sip_profile_setting_value' => (string) $param['value'],
                        'sip_profile_setting_enabled' => (string) $param['enabled'] === 'false' ? 'false' : 'true',
                    ];
                }
                DB::table('v_sip_profile_settings')->insert($settings);
            }
        });
    }

    private function seedSofiaGlobalSettings(): void
    {
        $defaults = [
            'log-level' => ['9a0e83b3-e71c-4a9a-9f1c-680d32f756f8', '0', true],
            'auto-restart' => ['c2aa551a-b6d2-49a6-b633-21b5b1ddd5df', 'true', true],
            'debug-presence' => ['a9901c0c-efd8-4e66-9648-239566af576e', '0', true],
            'capture-server' => ['31054912-3b07-422d-a109-b995fd8d67f7', 'udp:127.0.0.1:9060', false],
            'inbound-reg-in-new-thread' => ['b27af7db-4ba5-452b-a5ed-a922c8f201aa', 'true', true],
            'max-reg-threads' => ['cd33b89f-55ef-4b47-833a-538dba70e27e', '8', true],
        ];
        $existing = DB::table('v_sofia_global_settings')->pluck('global_setting_name', 'sofia_global_setting_uuid');
        $rows = [];
        foreach ($defaults as $name => [$uuid, $value, $enabled]) {
            if ($existing->has($uuid) || $existing->containsStrict($name)) {
                continue;
            }
            $rows[] = [
                'sofia_global_setting_uuid' => $uuid,
                'global_setting_name' => $name,
                'global_setting_value' => $value,
                'global_setting_enabled' => $enabled,
                'global_setting_description' => '',
                'insert_date' => now(),
            ];
        }
        DB::table('v_sofia_global_settings')->insert($rows);
    }

    private function profileFiles(): array
    {
        $files = glob(resource_path('freeswitch_conf/sip_profiles/*.xml.noload'));
        if (!$files) {
            throw new RuntimeException('Could not find the FreeSWITCH SIP profile defaults.');
        }

        return $files;
    }
}
