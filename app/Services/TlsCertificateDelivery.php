<?php

namespace App\Services;

use App\Jobs\RetryTlsCertificateSync;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;
use Throwable;

/**
 * One delivery of one installed certificate. Only safe metadata and per-peer
 * outcomes travel with the delayed job. A null staging flag means daily sync.
 */
final class TlsCertificateDelivery
{
    public const ERROR_PREFIX = 'FreeSWITCH TLS certificate sync failed';

    private const RETRY_MINUTES = [1 => 5, 2 => 15];

    public readonly string $id;
    public readonly int $startedAt;
    public int $attempt = 0;
    private ?string $rootHash = null;
    private bool $alerted = false;

    /** @var array<string, array{attempts: int, error: string, retryable: bool}> */
    private array $unresolved = [];

    public function __construct(
        public readonly array $domains,
        public readonly array $peers,
        public readonly ?string $fingerprint,
        private readonly ?string $validTo,
        private string $previousErrorHash,
        private readonly ?bool $renewedStaging,
    ) {
        $this->id = (string) Str::uuid();
        $this->startedAt = now()->timestamp;
    }

    public function start(LetsEncryptService $service, TlsCertificateNotifications $mail, ?string $root): void
    {
        $this->rootHash = $root ? hash('sha256', $root) : null;
        $this->deliver($service, $mail, $this->peers, $root);
    }

    public function retry(LetsEncryptService $service, TlsCertificateNotifications $mail): void
    {
        $hosts = $this->retryableHosts();
        if (! $hosts) {
            return;
        }

        $root = $this->rootHash ? $service->polycomCaCert($this->rootHash) : null;
        if ($this->rootHash && ! $root) {
            $this->report($service, $mail, 'The original Polycom CA is no longer available.');

            return;
        }

        $this->deliver($service, $mail, $hosts, $root);
    }

    private function deliver(LetsEncryptService $service, TlsCertificateNotifications $mail, array $hosts, ?string $root): void
    {
        $results = $service->pushToPeers($root, $hosts, $this->fingerprint);
        if (! $hosts || array_column($results, 'host') !== $hosts) {
            // Certificate replaced or incomplete evidence. Never infer success.
            return;
        }

        ++$this->attempt;
        $permanent = false;
        foreach ($results as $result) {
            $host = $result['host'];
            if ($result['ok']) {
                unset($this->unresolved[$host]);

                continue;
            }

            $this->unresolved[$host] = [
                'attempts' => $this->attempt,
                'error' => $result['error'],
                'retryable' => $result['retryable'],
            ];
            $permanent = $permanent || ! $result['retryable'];
            logger("TLS certificate sync attempt {$this->attempt} failed for {$host}: ".$result['error']);
        }

        if (! $this->unresolved) {
            $service->updateDeliveryError($this->previousErrorHash, $this->peers, '');
            if ($this->renewedStaging !== null) {
                $mail->notifySuccess($service, [
                    'primary' => $this->domains[0], 'domains' => $this->domains,
                    'valid_to' => $this->validTo, 'staging' => $this->renewedStaging, 'peers' => $this->peers,
                ]);
            }

            return;
        }

        $minutes = self::RETRY_MINUTES[$this->attempt] ?? null;
        if ($permanent || $this->alerted || ! $minutes) {
            $this->report($service, $mail);
        }

        if ($minutes && $this->retryableHosts()) {
            try {
                $due = now()->setTimestamp($this->startedAt)->addMinutes($minutes);
                $queued = Bus::dispatch((new RetryTlsCertificateSync($this))->delay($due));
            } catch (Throwable) {
                $queued = false;
            }
            if ($queued === false) {
                $this->report($service, $mail, 'Unable to queue another delivery attempt.');
            }
        }
    }

    private function retryableHosts(): array
    {
        return array_keys(array_filter($this->unresolved, fn ($result) => $result['retryable']));
    }

    private function report(LetsEncryptService $service, TlsCertificateNotifications $mail, string $reason = ''): void
    {
        $lines = [self::ERROR_PREFIX.'.'];
        foreach ($this->unresolved as $host => $failure) {
            $tries = $failure['attempts'] === 1 ? '1 attempt' : $failure['attempts'].' attempts';
            $lines[] = "{$host} ({$tries}): ".$failure['error'];
        }
        if ($reason !== '') {
            $lines[] = $reason;
        }
        $summary = implode("\n", $lines);
        $message = $summary."\nSync ID: ".$this->id;
        $this->previousErrorHash = $service->updateDeliveryError($this->previousErrorHash, $this->peers, $message)
            ?? $this->previousErrorHash;
        logger($summary);

        if (! $this->alerted) {
            $this->alerted = true;
            $mail->syncFailed($service, $summary, array_keys($this->unresolved), $this->validTo, $this->renewedStaging !== null);
        }
    }
}
