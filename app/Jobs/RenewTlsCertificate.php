<?php

namespace App\Jobs;

use App\Services\LetsEncryptService;
use App\Services\ScheduledAnnouncements\AuthoritativeDnsActiveNodeGuard;
use App\Services\TlsCertificateDelivery;
use App\Services\TlsCertificateNotifications;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;
use Throwable;

/**
 * Renews the FreeSWITCH Let's Encrypt certificate when close to expiry, hot-
 * reloads it via `reloadcert`, and (in a cluster) replicates it to peer nodes.
 * Scheduled daily from the console Kernel and gated by the
 * `renew_tls_certificates` scheduled-jobs setting.
 *
 * Multi-node behaviour:
 *  - Runs on every node, but only the node the failover DNS currently points to
 *    (AuthoritativeDnsActiveNodeGuard) actually proceeds.
 *  - When the cert is healthy but peers may be behind (a previous push failed),
 *    it re-pushes the existing cert instead of re-issuing, so a transient peer
 *    outage doesn't burn Let's Encrypt rate limits.
 */
class RenewTlsCertificate implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 1;

    public $timeout = 300;

    /** Renew when fewer than this many days remain on the current cert. */
    protected int $renewBeforeDays = 30;

    public function __construct(protected bool $force = false) {}

    public function handle(LetsEncryptService $service, AuthoritativeDnsActiveNodeGuard $guard): void
    {
        if (! $this->force && ! $service->scheduledRenewalEnabled()) {
            return;
        }

        $status = $service->status();
        $config = $status['config'];
        $cert = $status['certificate'];
        $domain = $config['domain'] ?: $service->defaultDomain();
        $domains = $service->parseDomains($domain);
        if (! $domains) {
            return;
        }

        $peers = $service->peerHosts($domains);
        if ($peers) {
            $active = $guard->canExecute(null, $domains[0], $service->localIps());
            if (! ($active['active'] ?? false)) {
                logger('RenewTlsCertificate: skipping, DNS ownership '.($active['status'] ?? 'unknown').'.');

                return;
            }
        }

        $needsRenewal = $this->force
            || ! $cert['installed']
            || ! $cert['is_lets_encrypt']
            || $cert['days_remaining'] === null
            || $cert['days_remaining'] <= $this->renewBeforeDays;

        $notifications = app(TlsCertificateNotifications::class);
        $renewal = null;
        if ($needsRenewal) {
            try {
                $renewal = $service->issueLocally($domain, $config['account_email'] ?: null);
            } catch (Throwable $e) {
                // ACME library errors can include the PEM passed to OpenSSL.
                if (str_contains($e->getMessage(), '-----BEGIN')
                    || (! empty($config['push_secret']) && str_contains($e->getMessage(), $config['push_secret']))) {
                    $e = new RuntimeException('Certificate renewal failed. Sensitive error details were withheld.');
                }
                $service->recordError($e, scheduledRenewal: true);
                logger('RenewTlsCertificate: renewal failed for '.$domain.': '.$e->getMessage());
                $notifications->notifyFailure($service, $domain, $e);

                throw $e;
            }

            logger('RenewTlsCertificate: renewed '.$domain.' locally.');
            $config['last_error'] = $service->clearRenewalError((string) $config['last_error']);
            $peers = $renewal['peer_hosts'];
            if (! $peers) {
                $notifications->notifySuccess($service, $renewal);

                return;
            }
        }

        if ($peers) {
            $delivery = new TlsCertificateDelivery(
                domains: $domains,
                peers: $peers,
                fingerprint: $renewal['fingerprint'] ?? $cert['fingerprint'],
                validTo: $renewal['valid_to'] ?? $cert['valid_to'],
                previousErrorHash: hash('sha256', (string) $config['last_error']),
                renewedStaging: $renewal['staging'] ?? null,
            );
            $delivery->start($service, $notifications, $renewal['polycom_root'] ?? null);
        }
    }
}
