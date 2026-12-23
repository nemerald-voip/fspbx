<?php

use App\Http\Controllers\LegacyProvisioningController;
use App\Http\Middleware\LegacyProvisionAuth;
use Illuminate\Support\Facades\Route;

// Keep the original URI (including index.php and its query string) for Digest.
foreach (['app/provision', 'provision'] as $prefix) {
    Route::prefix($prefix)->group(function () {
        Route::get('{asset}', [LegacyProvisioningController::class, 'asset'])
            ->where('asset', '(?:[A-Za-z0-9_./-]+\.ld|(?:Yealink|Polycom)[A-Za-z0-9_.-]*\.(?:png|jpg|gif))');

        Route::match(['GET', 'HEAD', 'POST'], '{path?}', [LegacyProvisioningController::class, 'serve'])
            ->where('path', '.*')
            ->middleware(LegacyProvisionAuth::class);
    });
}
