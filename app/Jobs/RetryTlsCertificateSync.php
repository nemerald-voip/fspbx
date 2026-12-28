<?php

namespace App\Jobs;

use App\Services\LetsEncryptService;
use App\Services\ScheduledAnnouncements\AuthoritativeDnsActiveNodeGuard;
use App\Services\TlsCertificateDelivery;
use App\Services\TlsCertificateNotifications;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Cache;

final class RetryTlsCertificateSync implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 300;

    public function __construct(private readonly TlsCertificateDelivery $delivery)
    {
        $this->onConnection('scheduled-jobs');
        $this->onQueue('scheduled-jobs');
    }

    public function handle(LetsEncryptService $service, AuthoritativeDnsActiveNodeGuard $guard, TlsCertificateNotifications $mail): void
    {
        $delivery = clone $this->delivery;
        if (now()->timestamp >= $delivery->startedAt + 86400 || ! $service->scheduledRenewalEnabled()) {
            return;
        }

        $status = $service->status();
        $current = $status['certificate']['fingerprint'];
        if ($current && $current !== $delivery->fingerprint) {
            return;
        }

        $domains = $service->parseDomains((string) $status['config']['domain']);
        if ($domains !== $delivery->domains || ! $delivery->peers || $service->peerHosts($domains) !== $delivery->peers) {
            return;
        }

        $active = $guard->canExecute(null, $domains[0], $service->localIps());
        if (! ($active['active'] ?? false)) {
            return;
        }

        // A duplicated queue delivery must not push, enqueue or notify twice.
        if (Cache::add("tls:sync:{$delivery->id}:{$delivery->attempt}", true, 86400)) {
            $delivery->retry($service, $mail);
        }
    }
}
