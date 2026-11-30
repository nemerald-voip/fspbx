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
                DB::statement('LOCK TABLE v_sip_profiles IN SHARE ROW EXCLUSIVE MODE');
            }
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

    private function profileFiles(): array
    {
        foreach ([
            '/usr/share/examples/fusionpbx/resources/templates/conf/sip_profiles',
            '/usr/local/share/fusionpbx/resources/templates/conf/sip_profiles',
            '/usr/local/www/fusionpbx/app/switch/resources/conf/sip_profiles',
            '/var/www/fusionpbx/app/switch/resources/conf/sip_profiles',
            public_path('app/switch/resources/conf/sip_profiles'),
        ] as $directory) {
            $files = glob($directory.'/*.xml.noload');
            if ($files) {
                return $files;
            }
        }

        throw new RuntimeException('Could not find the FreeSWITCH SIP profile defaults.');
    }
}
