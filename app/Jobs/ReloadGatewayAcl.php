<?php

namespace App\Jobs;

use App\Services\AccessControlService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Bus;
use RuntimeException;
use Throwable;

class ReloadGatewayAcl implements ShouldQueue
{
    use Queueable;

    public int $tries = 8;
    public int $backoff = 30;

    public function handle(AccessControlService $service): void
    {
        $result = $service->sync();
        if (! is_string($result) || ! preg_match('/^\+?OK\b/i', trim($result))) {
            throw new RuntimeException('Failed to reload the gateway ACL: '.($result ?: 'no FreeSWITCH response'));
        }
    }

    public static function runAfterDeletion(): void
    {
        $job = new self();
        try {
            Bus::dispatchNow($job);
        } catch (Throwable $failure) {
            report($failure);
            if (config('queue.connections.'.config('queue.default').'.driver') !== 'sync') {
                rescue(fn () => Bus::dispatch($job->delay(15)));
            }
        }
    }
}
