<?php

namespace App\Console\Commands\Updates;

use App\Models\Dialplans;
use App\Models\Domain;
use App\Models\FusionCache;
use App\Services\DialplanProvisioningService;
use App\Services\DialplanTemplateCatalog;
use Illuminate\Support\Facades\DB;

class Update0942
{
    /**
     * Apply update steps.
     *
     * @return bool
     */
    public function apply()
    {
        $files = app(DialplanTemplateCatalog::class)->copyToLegacy(['440_wake-up.xml', '441_remote-wake-up.xml']);
        DB::transaction(function () use ($files) {
            $this->removeDialplans();
            $service = app(DialplanProvisioningService::class);
            Domain::query()->eachById(fn (Domain $domain) => $service->importTemplates($domain, $files));
        });
        FusionCache::clear('dialplan.*');

        return true;
    }

    /**
     * Remove all Dialplans records with dialplan_number "*925"
     * along with their associated dialplan_details.
     */
    protected function removeDialplans()
    {
        $dialplans = Dialplans::where('dialplan_number', '*925')->get();

        if ($dialplans->isEmpty()) {
            echo "ℹ️ No dialplan records with dialplan_number '*925' found.\n";
        } else {
            foreach ($dialplans as $dialplan) {
                // Delete associated dialplan_details
                $dialplan->dialplan_details()->delete();

                // Delete the dialplan record
                $dialplan->delete();
            }
        }
    }
}
