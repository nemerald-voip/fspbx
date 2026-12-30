<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\IpUtils;

class SipFirewall
{
    public const EVENTS = 'HEARTBEAT CUSTOM sofia::register sofia::register_failure';

    private const WINDOW = 300;
    private const THRESHOLD = 5;
    private const TRUST_SECONDS = 86400;

    private SipFirewallTrust $trust;

    public function __construct(
        FreeswitchEslService $switch,
        private SipFirewallRules $rules,
        AccessControlService $acl,
    ) {
        $this->trust = new SipFirewallTrust($switch, $acl);
    }

    public function initialize(): void
    {
        // Seed trust for phones already online when the listener starts or reconnects.
        foreach ($this->trust->registeredAddresses() as $ip) {
            $this->rememberRegistration($ip);
        }
        $this->rules->prepare();
    }

    public function handle($event): void
    {
        // FreeSWITCH percent-encodes header values in a plain ESL subscription.
        $header = static fn (string $name): string => rawurldecode((string) $event->getHeader($name));
        $ip = SipFirewallTrust::ipv4($header('network-ip'));
        if ($ip === null || IpUtils::checkIp($ip, '127.0.0.0/8')) {
            return;
        }

        $subclass = $header('Event-Subclass');
        if ($subclass === 'sofia::register' && (int) $header('expires') > 0) {
            $this->rememberRegistration($ip);
            return;
        }
        // Sofia reports rejected call and registration credentials through the same event.
        if ($subclass !== 'sofia::register_failure' || !in_array($header('registration-type'), ['REGISTER', 'INVITE'], true)) {
            return;
        }
        if (Cache::has(SipFirewallTrust::registrationKey($ip))) {
            return;
        }

        $now = now()->timestamp;
        $occurred = intdiv((int) $header('Event-Date-Timestamp'), 1000000);
        if ($occurred <= $now - self::WINDOW || $occurred > $now) {
            return;
        }

        $host = $header('to-host');
        $directToIp = (bool) filter_var(trim($host, '[]'), FILTER_VALIDATE_IP);
        $key = "sip-firewall:failures:$ip";
        if (!$directToIp) {
            // This node's single listener owns the rolling window. Cache survives worker restarts.
            $attempts = array_filter(Cache::get($key, []), fn ($time) => $time > $now - self::WINDOW);
            $attempts[] = $occurred;
            $attempts = array_slice($attempts, -self::THRESHOLD);
            Cache::put($key, $attempts, self::WINDOW);
            if (count($attempts) < self::THRESHOLD) {
                return;
            }
        }

        if (IpUtils::checkIp($ip, $this->trust->allowedNetworks()) || $this->trust->recentLogins([$ip])) {
            Cache::forget($key);
            return;
        }

        // Query every extension on the local switch, regardless of SIP domain or profile.
        // A failed/incomplete lookup throws before any firewall change.
        if (in_array($ip, $this->trust->registeredAddresses(), true)) {
            $this->rememberRegistration($ip);
            return;
        }

        $chain = $directToIp ? 'sip-auth-ip' : 'sip-auth-fail';
        $this->rules->block($ip, $chain, [
            'event_guard_log_uuid' => (string) Str::uuid(),
            'hostname' => gethostname(),
            'log_date' => now(),
            'filter' => $chain,
            'ip_address' => $ip,
            'extension' => $header('to-user').'@'.$host,
            'user_agent' => $header('user-agent'),
            'log_status' => 'blocked',
        ]);
        Cache::forget($key);
    }

    private function rememberRegistration(string $ip): void
    {
        Cache::put(SipFirewallTrust::registrationKey($ip), true, self::TRUST_SECONDS);
        Cache::forget("sip-firewall:failures:$ip");
    }
}
