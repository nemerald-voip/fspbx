<?php

namespace App\Services;

use App\Services\MobileApps\MobileAppService;
use App\Models\Extensions;
use Illuminate\Support\Facades\DB;

class ExtensionPasswordService
{
    public function update(Extensions $extension, string $password): void
    {
        DB::transaction(function () use ($extension, $password) {
            $extension->password = $password;
            $extension->save();

            MobileAppService::queue($extension, 'password');
        });

        // The registration domain can differ from the extension's dialplan context (e.g. public).
        app(AgentDirectoryCacheService::class)->extensionsChanged([$extension->getAttributes()]);
    }
}
