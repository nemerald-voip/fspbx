<?php

namespace App\Console\Commands;

use App\Services\DialplanProvisioningService;
use App\Services\DialplanTemplateCatalog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

class DialplanTemplatesSeed extends Command
{
    protected $signature = 'dialplan:templates:seed {--dedupe-only : Only remove duplicate injected records}';
    protected $description = 'Refresh shipped tenant dialplans and remove duplicate injected records';

    public function handle(DialplanTemplateCatalog $catalog, DialplanProvisioningService $dialplans): int
    {
        // app:update runs before the migration creates the catalog.
        if (! Schema::hasTable('dialplan_templates')) {
            return self::SUCCESS;
        }
        try {
            $changed = $this->option('dedupe-only') ? 0 : $catalog->ensureSeeded(refreshDefaults: true);
        } catch (ServiceUnavailableHttpException $exception) {
            $this->info($exception->getMessage());
            return self::SUCCESS;
        }
        $removed = $catalog->deduplicate();
        $shared = $dialplans->deduplicateShared();
        $this->info("Dialplan defaults refreshed: {$changed}. Duplicate templates removed: {$removed}. Duplicate shared routes removed: {$shared}.");
        return self::SUCCESS;
    }
}
