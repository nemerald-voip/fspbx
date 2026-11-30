<?php

namespace Database\Seeders;

use App\Models\DefaultSettings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use SimpleXMLElement;

class ConferenceDefaultsSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('LOCK TABLE v_conference_controls, v_conference_profiles IN SHARE ROW EXCLUSIVE MODE');
            }

            $needsControls = DB::table('v_conference_controls')->doesntExist();
            $needsProfiles = DB::table('v_conference_profiles')->doesntExist();
            if (! $needsControls && ! $needsProfiles) {
                return;
            }

            $confDir = DefaultSettings::query()
                ->where('default_setting_category', 'switch')
                ->where('default_setting_subcategory', 'conf')
                ->where('default_setting_name', 'dir')
                ->where('default_setting_enabled', 'true')
                ->value('default_setting_value');
            $localFile = rtrim($confDir ?: '/etc/freeswitch', '/').'/autoload_configs/conference.conf';
            $source = is_file($localFile.'.xml.noload') ? $localFile.'.xml.noload' : $localFile;
            if (! is_file($source)) {
                $source = resource_path('autoload_configs/conference.conf');
            }
            $xml = simplexml_load_file($source, options: LIBXML_NONET);
            if ($xml === false || $xml->getName() !== 'configuration') {
                throw new RuntimeException("Invalid FreeSWITCH conference configuration in {$source}.");
            }

            if ($needsControls) {
                foreach ($xml->xpath('caller-controls/group') as $group) {
                    $this->importControlGroup($group);
                }
            }
            if ($needsProfiles) {
                foreach ($xml->xpath('profiles/profile') as $profile) {
                    $this->importProfile($profile);
                }
            }
        });
    }

    private function importControlGroup(SimpleXMLElement $group): void
    {
        $uuid = (string) Str::uuid();
        DB::table('v_conference_controls')->insert([
            'conference_control_uuid' => $uuid,
            'control_name' => (string) $group['name'],
            'control_enabled' => 'true',
        ]);
        $details = [];
        foreach ($group->control as $control) {
            $details[] = [
                'conference_control_detail_uuid' => (string) Str::uuid(),
                'conference_control_uuid' => $uuid,
                'control_digits' => (string) $control['digits'],
                'control_action' => (string) $control['action'],
                'control_data' => isset($control['data']) ? (string) $control['data'] : null,
                'control_enabled' => 'true',
            ];
        }
        DB::table('v_conference_control_details')->insert($details);
    }

    private function importProfile(SimpleXMLElement $profile): void
    {
        $uuid = (string) Str::uuid();
        DB::table('v_conference_profiles')->insert([
            'conference_profile_uuid' => $uuid,
            'profile_name' => (string) $profile['name'],
            'profile_enabled' => 'true',
        ]);
        $params = [];
        foreach ($profile->param as $param) {
            $params[] = [
                'conference_profile_param_uuid' => (string) Str::uuid(),
                'conference_profile_uuid' => $uuid,
                'profile_param_name' => (string) $param['name'],
                'profile_param_value' => (string) $param['value'],
                'profile_param_enabled' => 'true',
            ];
        }
        DB::table('v_conference_profile_params')->insert($params);
    }
}
