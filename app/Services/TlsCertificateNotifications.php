<?php

namespace App\Services;

use Illuminate\Support\Facades\Mail;
use Throwable;

class TlsCertificateNotifications
{
    public function syncFailed(LetsEncryptService $service, string $summary, array $hosts, ?string $validTo, bool $renewed): void
    {
        $to = $service->config()['account_email'] ?? null;
        if (! $to) {
            return;
        }

        $expiry = $validTo ? date('M j, Y H:i T', strtotime($validTo)) : 'unknown';
        $body = 'Server: '.(gethostname() ?: php_uname('n'))."\n"
            .($renewed ? "Certificate renewal completed locally.\n" : '')
            ."Local certificate valid until: {$expiry}\n\n{$summary}\n\n"
            ."The certificate in use on each unresolved peer is unknown.\n"
            ."Check HTTPS on port 443, connectivity, the shared push secret and the peer's FreeSWITCH logs.\n"
            ."The next scheduled run will try again if automatic renewal remains enabled.";

        $names = array_map(fn ($host) => parse_url($host, PHP_URL_HOST), $hosts);
        $this->send($to, 'FreeSWITCH TLS certificate sync failed for '.implode(', ', $names), $body);
    }

    public function notifySuccess(LetsEncryptService $service, array $result): void
    {
        $to = $service->config()['account_email'] ?? null;
        if (! $to) {
            return;
        }

        $domains = implode(', ', $result['domains'] ?? []);
        $validTo = ! empty($result['valid_to']) ? date('M j, Y H:i', strtotime($result['valid_to'])) : 'unknown';
        $env = ($result['staging'] ?? false) ? ' (staging/test)' : '';
        $peers = $result['peers'] ?? [];

        $body = "The FreeSWITCH TLS certificate was renewed successfully{$env}.\n\n"
            ."Hostnames (SANs): {$domains}\n"
            ."Valid until: {$validTo}\n"
            .(! empty($peers) ? 'Replicated to '.count($peers)." peer node(s).\n" : '')
            ."\nServer: ".(gethostname() ?: php_uname('n'));

        $this->send($to, 'TLS certificate renewed: '.($result['primary'] ?? $domains), $body);
    }

    public function notifyFailure(LetsEncryptService $service, string $domain, Throwable $e): void
    {
        $to = $service->config()['account_email'] ?? null;
        if (! $to) {
            return;
        }

        // Re-read remaining life so the alert states the real urgency.
        $daysRemaining = $service->status()['certificate']['days_remaining'] ?? null;

        $expiryNote = is_int($daysRemaining)
            ? ($daysRemaining > 0
                ? "The currently installed certificate is still valid for {$daysRemaining} day(s)."
                : 'The currently installed certificate has EXPIRED.')
            : 'Current certificate validity could not be determined.';

        $body = "The FreeSWITCH TLS certificate renewal FAILED.\n\n"
            ."Hostnames (SANs): {$domain}\n"
            ."Error: ".$e->getMessage()."\n\n"
            ."{$expiryNote}\n"
            ."Days remaining: ".($daysRemaining === null ? 'unknown' : $daysRemaining)."\n"
            ."It will be retried automatically on the next scheduled run (tomorrow).\n\n"
            ."Server: ".(gethostname() ?: php_uname('n'));

        $this->send($to, 'TLS certificate renewal FAILED: '.$domain, $body);
    }

    private function send(string $to, string $subject, string $body): void
    {
        try {
            Mail::raw($body, function ($message) use ($to, $subject) {
                $message->to($to)->subject($subject);
            });
        } catch (Throwable) {
            logger('RenewTlsCertificate: unable to send notification email.');
        }
    }
}
