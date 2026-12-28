<?php

namespace App\Services;

use App\Models\AccessControlNode;
use App\Models\UserLog;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Symfony\Component\HttpFoundation\IpUtils;

class SipFirewallTrust
{
    public function __construct(private FreeswitchEslService $switch, private AccessControlService $acl) {}

    public static function ipv4(string $address): ?string
    {
        $packed = @inet_pton($address);
        if ($packed !== false && strlen($packed) === 16 && substr($packed, 0, 12) === str_repeat("\0", 10)."\xff\xff") {
            $address = inet_ntop(substr($packed, -4));
        }

        return filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ?: null;
    }

    public static function registrationKey(string $ip): string
    {
        return "sip-firewall:registered:$ip";
    }

    public function registeredAddresses(): array
    {
        $ips = [];
        foreach ($this->rows('registrations', 'registration') as $row) {
            $address = $row['network_ip'] ?? '';
            if (!is_string($address) || !filter_var($address, FILTER_VALIDATE_IP)) {
                throw new RuntimeException('FreeSWITCH returned a registration without a valid network IP.');
            }
            if (($ip = self::ipv4($address)) !== null) {
                $ips[$ip] = $ip;
            }
        }

        return array_values($ips);
    }

    private function rows(string $table, string $label): array
    {
        $reply = $this->switch->connection()->api('show', "$table as json");
        $result = json_decode($reply ? (string) $reply->getBody() : '', true, flags: JSON_THROW_ON_ERROR);
        $rows = is_array($result) && array_key_exists('rows', $result) ? $result['rows'] : [];
        $count = $result['row_count'] ?? null;
        if ((!is_int($count) && !is_string($count)) || !ctype_digit((string) $count)
            || !is_array($rows) || !array_is_list($rows) || count($rows) !== (int) $count) {
            throw new RuntimeException("FreeSWITCH returned an incomplete $label list.");
        }

        return $rows;
    }

    /** The authentication listener retains its existing treatment of legacy ACL entries. */
    public function allowedNetworks(bool $strict = false): array
    {
        $query = AccessControlNode::where('node_type', 'allow');
        $networks = [];
        foreach ($query->pluck('node_cidr') as $entry) {
            $normalized = $this->acl->normalizeCidrs($entry);
            if ($strict) {
                if (!is_string($entry) || $normalized->isEmpty()) {
                    throw new RuntimeException('Incomplete SIP allow list.');
                }
                foreach (preg_split('/[,\r\n]+/', $entry) as $part) {
                    if (trim($part) !== '' && (!$this->acl->normalizeCidr($part)
                        || !preg_match('~^[^/\\\\]+(?:[/\\\\][0-9]{1,3})?$~D', trim($part)))) {
                        throw new RuntimeException('Invalid SIP allow list entry.');
                    }
                }
            }
            foreach ($normalized as $cidr) {
                $networks[$cidr] = true;
            }
        }

        return array_keys($networks);
    }

    public function recentLogins(array $ips): array
    {
        return UserLog::whereIn('remote_address', $ips)->where('result', 'success')
            ->where('timestamp', '>', now()->subDays(8))->distinct()->pluck('remote_address')->all();
    }

    /** Check every account and profile together. A failed lookup must abort a block. */
    public function trustedPeers(array $ips, bool $includeCalls): array
    {
        if (!$ips) {
            return [];
        }

        $networks = $this->allowedNetworks(strict: true);
        $trusted = [];
        $addresses = [];
        $keys = [];
        foreach ($ips as $ip) {
            $mapped = '::ffff:'.$ip;
            if (IpUtils::checkIp($ip, $networks) || IpUtils::checkIp($mapped, $networks)) {
                $trusted[$ip] = true;
            }
            $addresses[] = $ip;
            $addresses[] = $mapped;
            $keys[$ip] = self::registrationKey($ip);
        }
        foreach ($this->recentLogins($addresses) as $address) {
            $trusted[self::ipv4($address)] = true;
        }

        // A batch of known phones or gateways needs no FreeSWITCH snapshots.
        $trusted += $this->cachedRegistrations($keys);
        if (!$includeCalls || !array_diff_key($keys, $trusted)) {
            return $trusted;
        }
        foreach ($this->registeredAddresses() as $ip) {
            if (isset($keys[$ip])) {
                $trusted[$ip] = true;
            }
        }
        if (!array_diff_key($keys, $trusted)) {
            return $trusted;
        }
        foreach ($this->rows('channels', 'channel') as $row) {
            if (!is_string($row['name'] ?? null) || $row['name'] === '') {
                throw new RuntimeException('Incomplete FreeSWITCH channel data.');
            }
            if (!str_starts_with($row['name'], 'sofia/') || ($row['state'] ?? '') === 'CS_NEW') {
                continue;
            }
            $valid = false;
            foreach (['ip_addr', 'initial_ip_addr'] as $field) {
                $value = $row[$field] ?? '';
                if ($value === '') {
                    continue;
                }
                if (!is_string($value) || !filter_var($value, FILTER_VALIDATE_IP)) {
                    throw new RuntimeException('Invalid FreeSWITCH channel IP.');
                }
                $valid = true;
                $ip = self::ipv4($value);
                if ($ip !== null && isset($keys[$ip])) {
                    $trusted[$ip] = true;
                }
            }
            if (!$valid) {
                throw new RuntimeException('Missing FreeSWITCH channel IP.');
            }
        }

        // A registration may have arrived while FreeSWITCH was assembling the snapshots.
        return $trusted + $this->cachedRegistrations($keys);
    }

    private function cachedRegistrations(array $keys): array
    {
        $trusted = [];
        $cached = Cache::many(array_values($keys));
        foreach ($keys as $ip => $key) {
            if (!array_key_exists($key, $cached)) {
                throw new RuntimeException('Incomplete registration cache response.');
            }
            if ($cached[$key] !== null) {
                $trusted[$ip] = true;
            }
        }

        return $trusted;
    }
}
