<?php

namespace App\Console\Commands\Updates;

use App\Models\Dialplans;
use Illuminate\Support\Str;
use App\Models\DialplanDetails;
use App\Models\FusionCache;

class Update114
{
    /**
     * Apply update steps.
     *
     * @return bool
     */
    public function apply()
    {
        // New FollowMe toggle dialplan
        $dialplanUuid = '8e155021-d957-44d7-aaf0-6fbf8f818c5f';
        $appUuid      = 'b8c28c75-1a03-4dad-9a53-980ca5f487f0'; // same app_uuid as existing follow-me

        // Avoid duplicate insert if this update runs more than once
        if (! Dialplans::where('dialplan_uuid', $dialplanUuid)->exists()) {

            $dialplanXml = <<<XML
<extension name="toggle-follow-me" continue="false" uuid="{$dialplanUuid}">
    <condition field="destination_number" expression="^fm(\\d+)$">
        <action application="lua" data="lua/followme_toggle.lua"/>
    </condition>
</extension>
XML;

            Dialplans::create([
                'dialplan_uuid'        => $dialplanUuid,
                'app_uuid'             => $appUuid,
                'domain_uuid'          => null,
                'hostname'             => null,
                'dialplan_context'     => 'global',
                'dialplan_name'        => 'toggle-follow-me',
                'dialplan_number'      => 'fm[ext]',
                'dialplan_destination' => null,
                'dialplan_continue'    => 'false',
                'dialplan_xml'         => $dialplanXml,
                'dialplan_order'       => 509,
                'dialplan_enabled'     => 'true',
                'dialplan_description' => null,
            ]);
        }

        // ---- Add dialplan_details rows (condition + action) ----

        // condition: destination_number ^fm(\d+)$
        DialplanDetails::create([
            'dialplan_detail_uuid'    => (string) Str::uuid(),
            'domain_uuid'             => null,                 
            'dialplan_uuid'           => $dialplanUuid,
            'dialplan_detail_tag'     => 'condition',
            'dialplan_detail_type'    => 'destination_number',
            'dialplan_detail_data'    => '^fm(\d+)$',
            'dialplan_detail_break'   => null,
            'dialplan_detail_inline'  => null,
            'dialplan_detail_group'   => 0,
            'dialplan_detail_order'   => 5,
            'dialplan_detail_enabled' => 'true',
        ]);

        // action: lua followme_toggle.lua
        DialplanDetails::create([
            'dialplan_detail_uuid'    => (string) Str::uuid(),
            'domain_uuid'             => null,
            'dialplan_uuid'           => $dialplanUuid,
            'dialplan_detail_tag'     => 'action',
            'dialplan_detail_type'    => 'lua',
            'dialplan_detail_data'    => 'lua/followme_toggle.lua',
            'dialplan_detail_break'   => null,
            'dialplan_detail_inline'  => null,
            'dialplan_detail_group'   => 0,
            'dialplan_detail_order'   => 10,
            'dialplan_detail_enabled' => 'true',
        ]);

        //clear fusionpbx cache
        FusionCache::clear("dialplan.*");

        return true;
    }
}
