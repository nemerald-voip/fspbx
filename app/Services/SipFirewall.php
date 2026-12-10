<?php

namespace App\Services;

use App\Models\AccessControlNode;
use App\Models\UserLog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\IpUtils;

class SipFirewall
{
    public const EVENTS = 'CUSTOM sofia::register sofia::register_failure';

    private const WINDOW = 300;
    private const THRESHOLD = 5;
    private const TRUST_SECONDS = 86400;

    public function __construct(
        private FreeswitchEslService $switch,
        private SipFirewallRules $rules,
        private AccessControlService $acl,
    ) {}

    public function initialize(): void
    {
        // Seed trust for phones already online when the listener starts or reconnects.
        foreach ($this->registeredAddresses() as $ip) {
            $this->rememberRegistration($ip);
        }
        $this->rules->prepare();
    }

    public function handle($event): void
    {
        // FreeSWITCH percent-encodes header values in a plain ESL subscription.
        $header = static fn (string $name): string => rawurldecode((string) $event->getHeader($name));
        $ip = $this->ipv4($header('network-ip'));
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
        if (Cache::has("sip-firewall:registered:$ip")) {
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

        if ($this->allowedByAcl($ip) || UserLog::where('remote_address', $ip)->where('result', 'success')
            ->where('timestamp', '>', now()->subDays(8))->exists()) {
            Cache::forget($key);
            return;
        }

        // Query every extension on the local switch, regardless of SIP domain or profile.
        // A failed/incomplete lookup throws before any firewall change.
        if (in_array($ip, $this->registeredAddresses(), true)) {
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

    private function allowedByAcl(string $ip): bool
    {
        // Access Controls can contain both bare addresses and CIDRs, in any named list.
        foreach (AccessControlNode::where('node_type', 'allow')->whereNotNull('node_cidr')->pluck('node_cidr') as $entry) {
            foreach ($this->acl->normalizeCidrs($entry) as $cidr) {
                if (IpUtils::checkIp($ip, $cidr)) {
                    return true;
                }
            }
        }
        return false;
    }

    private function rememberRegistration(string $ip): void
    {
        Cache::put("sip-firewall:registered:$ip", true, self::TRUST_SECONDS);
        Cache::forget("sip-firewall:failures:$ip");
    }

    private function registeredAddresses(): array
    {
        $reply = $this->switch->connection()->api('show', 'registrations as json');
        $result = json_decode($reply ? (string) $reply->getBody() : '', true, flags: JSON_THROW_ON_ERROR);
        $rows = $result['rows'] ?? [];
        if (!isset($result['row_count']) || !ctype_digit((string) $result['row_count'])
            || !is_array($rows) || count($rows) !== (int) $result['row_count']) {
            throw new RuntimeException('FreeSWITCH returned an incomplete registration list.');
        }

        $ips = [];
        foreach ($rows as $row) {
            $address = $row['network_ip'] ?? '';
            if (!filter_var($address, FILTER_VALIDATE_IP)) {
                throw new RuntimeException('FreeSWITCH returned a registration without a valid network IP.');
            }
            if (($ip = $this->ipv4($address)) !== null) {
                $ips[$ip] = $ip;
            }
        }
        return array_values($ips);
    }

    private function ipv4(string $address): ?string
    {
        // The native Firewall page manages IPv4 iptables rules. Normalize mapped IPv4 peers too.
        $packed = @inet_pton($address);
        if ($packed !== false && strlen($packed) === 16 && substr($packed, 0, 12) === str_repeat("\0", 10)."\xff\xff") {
            $address = inet_ntop(substr($packed, -4));
        }
        return filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ?: null;
    }
}
