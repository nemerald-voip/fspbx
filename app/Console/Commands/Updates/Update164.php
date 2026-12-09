<?php

namespace App\Console\Commands\Updates;

use App\Models\FusionCache;
use Illuminate\Support\Facades\DB;

class Update164
{

    /**
     * Apply update steps.
     *
     * @return bool
     */
    public function apply()
    {
        return $this->updateFlowToggleDialplans();
    }

    protected function updateFlowToggleDialplans(): bool
    {
        try {
            $dialplans = DB::table('v_dialplans')
                ->select('dialplan_uuid', 'dialplan_xml')
                ->where('dialplan_xml', 'like', '%feature_code=true%')
                ->where('dialplan_xml', 'like', '%call_flow.lua%')
                ->get();

            $updatedCount = 0;

            foreach ($dialplans as $dialplan) {
                $originalXml = $dialplan->dialplan_xml;

                $updatedXml = preg_replace_callback(
                    '/<condition\b[^>]*>.*?<\/condition>/s',
                    function ($matches) {
                        $conditionXml = $matches[0];

                        // Only modify the feature-code condition
                        if (
                            str_contains($conditionXml, 'feature_code=true') &&
                            str_contains($conditionXml, 'data="call_flow.lua"')
                        ) {
                            return preg_replace(
                                '/data="call_flow\.lua"/',
                                'data="lua/flow_toggle.lua"',
                                $conditionXml,
                                1
                            );
                        }

                        return $conditionXml;
                    },
                    $originalXml
                );

                if ($updatedXml !== null && $updatedXml !== $originalXml) {
                    DB::table('v_dialplans')
                        ->where('dialplan_uuid', $dialplan->dialplan_uuid)
                        ->update([
                            'dialplan_xml' => $updatedXml,
                            'update_date' => now(),
                        ]);

                    $updatedCount++;
                    echo "Updated dialplan {$dialplan->dialplan_uuid}\n";
                }
            }

            echo "Dialplan XML update complete. Updated {$updatedCount} dialplan(s).\n";

            FusionCache::clear("dialplan.*");

            return true;
        } catch (\Exception $e) {
            echo "Error updating dialplans: " . $e->getMessage() . "\n";
            return false;
        }
    }

    // public function getSupervisorProgramsToRestart(): array
    // {
    //     return [
    //         'fs-cdr-service',
    //     ];
    // }
}
