<?php

namespace App\Console\Commands\Updates;

use App\Models\Dialplans;
use Illuminate\Support\Str;
use App\Models\DialplanDetails;
use App\Models\FusionCache;

class Update163
{
    /**
     * Apply update steps.
     *
     * @return bool
     */
    public function apply()
    {
        // New Call Flow toggle dialplan
        $dialplanUuid = '1e2b2c79-7e2e-4a4f-92f7-0e5bb86e2fd7';
        $appUuid      = 'a9f6c8d3-5b41-4b2c-8c0a-3fd9e7a41b6e'; 

        // Avoid duplicate insert if this update runs more than once
        if (! Dialplans::where('dialplan_uuid', $dialplanUuid)->exists()) {

            $dialplanXml = <<<XML
<extension name="toggle-call-flow" continue="false" uuid="{$dialplanUuid}">
    <condition field="destination_number" expression="^flow(\\d+)$">
        <action application="lua" data="lua/flow_toggle.lua"/>
    </condition>
</extension>
XML;

            Dialplans::create([
                'dialplan_uuid'        => $dialplanUuid,
                'app_uuid'             => $appUuid,
                'domain_uuid'          => null,
                'hostname'             => null,
                'dialplan_context'     => 'global',
                'dialplan_name'        => 'toggle-call-flow',
                'dialplan_number'      => 'flow[ext]',
                'dialplan_destination' => null,
                'dialplan_continue'    => 'false',
                'dialplan_xml'         => $dialplanXml,
                'dialplan_order'       => 508,
                'dialplan_enabled'     => 'true',
                'dialplan_description' => null,
            ]);
        }

        // ---- Add dialplan_details rows (condition + action) ----

        // condition: destination_number ^flow(\d+)$
        DialplanDetails::create([
            'dialplan_detail_uuid'    => (string) Str::uuid(),
            'domain_uuid'             => null,                 
            'dialplan_uuid'           => $dialplanUuid,
            'dialplan_detail_tag'     => 'condition',
            'dialplan_detail_type'    => 'destination_number',
            'dialplan_detail_data'    => '^flow(\d+)$',
            'dialplan_detail_break'   => null,
            'dialplan_detail_inline'  => null,
            'dialplan_detail_group'   => 0,
            'dialplan_detail_order'   => 5,
            'dialplan_detail_enabled' => 'true',
        ]);

        // action: lua flow_toggle.lua
        DialplanDetails::create([
            'dialplan_detail_uuid'    => (string) Str::uuid(),
            'domain_uuid'             => null,
            'dialplan_uuid'           => $dialplanUuid,
            'dialplan_detail_tag'     => 'action',
            'dialplan_detail_type'    => 'lua',
            'dialplan_detail_data'    => 'lua/flow_toggle.lua',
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
