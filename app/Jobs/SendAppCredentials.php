<?php

namespace App\Jobs;

use App\Models\Domain;
use App\Models\MobileAppUsers;
use App\Services\MobileApps\MobileAppProviderRegistry;
use Illuminate\Bus\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Queue\Middleware\RateLimitedWithRedis;

class SendAppCredentials implements ShouldQueue, ShouldBeEncrypted
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of times the job may be attempted.
     *
     * @var int
     */
    public $tries = 10;

    /**
     * The maximum number of unhandled exceptions to allow before failing.
     *
     * @var int
     */
    public $maxExceptions = 5;

    /**
     * The number of seconds the job can run before timing out.
     *
     * @var int
     */
    public $timeout = 120;

    /**
     * Indicate if the job should be marked as failed on timeout.
     *
     * @var bool
     */
    public $failOnTimeout = true;

    /**
     * The number of seconds to wait before retrying the job.
     *
     * @var int
     */
    public $backoff = 15;

    /**
     * Delete the job if its models no longer exist.
     *
     * @var bool
     */
    public $deleteWhenMissingModels = true;

    public function __construct(public array $attributes) {}

    /**
     * Get the middleware the job should pass through.
     *
     * @return array
     */
    public function middleware()
    {
        return [(new RateLimitedWithRedis('email'))];
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $domainUuid = $this->attributes['domain_uuid'] ?? null;
        if ($domainUuid && ! Domain::whereKey($domainUuid)->exists()) {
            return;
        }
        if (isset($this->attributes['mobile_app_user_uuid'])) {
            $user = MobileAppUsers::where('domain_uuid', $domainUuid)->where('status', 1)
                ->whereKey($this->attributes['mobile_app_user_uuid'])->first();
            if (! $user || $user->provider !== $this->attributes['provider']) {
                return;
            }
            $number = $user->extension()->where('domain_uuid', $domainUuid)->value('extension');
            if ($number === null) {
                return;
            }
            // The extension number may have changed while the email waited.
            $login = app(MobileAppProviderRegistry::class)->driver($user->provider)->login($user, $number);
            $this->attributes = $login + ['extension' => $number] + $this->attributes;
        }
        $this->attributes['logId'] ??= $this->job?->uuid() ?: (string) Str::uuid();

        // Allow only 2 emails every 1 second
        Redis::throttle('emails')->allow(2)->every(1)->then(function () {
            $message = app(MobileAppProviderRegistry::class)->credentialsMail($this->attributes);
            Mail::to($this->attributes['email'])->send($message);
        }, function () {
            // Could not obtain lock; this job will be re-queued
            return $this->release(5);
        });

    }
}
