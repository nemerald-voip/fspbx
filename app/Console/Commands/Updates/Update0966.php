<?php

namespace App\Console\Commands\Updates;

use App\Models\Dialplans;
use App\Models\FusionCache;
use App\Services\DialplanTemplateCatalog;
use Illuminate\Support\Str;

class Update0966
{
    protected string $dpAppUuid = '9f1cb908-0345-4587-88fb-0b7f384d8587';


    public function apply(): bool
    {
        app(DialplanTemplateCatalog::class)->copyToLegacy(['511_hotel-room-status-update.xml']);
        return $this->upsertHotelRoomStatusDialplan();
    }

    protected function upsertHotelRoomStatusDialplan(): bool
    {
        // Check by app_uuid + context to avoid dupes
        $exists = Dialplans::query()
            ->where('app_uuid', $this->dpAppUuid)
            ->where('dialplan_context', 'global')
            ->exists();

        if ($exists) {
            echo "Dialplan already exists. Skipping insert.\n";
            return true;
        }

        $dpUuid = (string) Str::uuid();

        // Minimal XML; captures 1–2 digits after *26 into $1
        $xml = <<<XML
<extension name="hotel-room-status-update" continue="false" uuid="{$dpUuid}">
    <condition field="destination_number" expression="^\\*26(\\d{1,2})$">
        <action application="answer" data=""/>
        <action application="set" data="room_status=$1"/>
        <action application="lua" data="lua/hotel_room_status_update.lua"/>
    </condition>
</extension>
XML;

        Dialplans::create([
            'dialplan_uuid'        => $dpUuid,                        // must match XML uuid
            'app_uuid'             => $this->dpAppUuid,
            'dialplan_name'        => 'hotel-room-status-update',
            'dialplan_number'      => '*26[0-9]{1,2}',                // label for UI
            'dialplan_context'     => 'global',
            'dialplan_continue'    => 'false',
            'dialplan_xml'         => $xml,
            'dialplan_order'       => 511,
            'dialplan_enabled'     => true,
            'dialplan_description' => 'Set room_status from *26 + 1–2 digits, then run Lua',
            // domain_uuid left null for a global dialplan; your model constructor is CLI-safe
        ]);

        echo "Dialplan created: hotel-room-status-update ({$dpUuid}).\n";

        //clear fusionpbx cache
        FusionCache::clear("dialplan.*");

        return true;
    }
}
