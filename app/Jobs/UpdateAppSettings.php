<?php

namespace App\Jobs;

use App\Services\MobileApps\MobileAppService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Redis;

class UpdateAppSettings implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $tries = 10;
    public $maxExceptions = 5;
    public $timeout = 120;
    public $backoff = 15;

    public function __construct(
        public string $domain,
        public string $assignment,
        public string $provider,
        public string $action,
        public ?string $previousNumber = null,
    ) {}

    public function handle(MobileAppService $service): void
    {
        Redis::throttle($this->provider)->allow(2)->every(1)->then(
            fn () => $service->synchronize($this->domain, $this->assignment, $this->provider, $this->action, $this->previousNumber),
            fn () => $this->release(5),
        );
    }
}
