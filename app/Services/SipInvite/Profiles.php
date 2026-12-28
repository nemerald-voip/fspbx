<?php

namespace App\Services\SipInvite;

use App\Services\FreeswitchEslService;
use App\Services\SipFirewallTrust;
use RuntimeException;
use SimpleXMLElement;

final class Profiles
{
    public const NAME = '[A-Za-z0-9_.-]{1,100}';

    /** @return array{array, array, bool} Verified listeners, local addresses, incomplete profile lookup. */
    public static function discover(FreeswitchEslService $switch): array
    {
        $status = $switch->executeCommand('sofia xmlstatus', false);
        if (!$status instanceof SimpleXMLElement) {
            throw new RuntimeException('Sofia profile discovery failed.');
        }

        $names = [];
        foreach ($status->profile as $row) {
            $name = (string) $row->name;
            if ((string) $row->type === 'profile' && preg_match('/^RUNNING\b/', (string) $row->state)
                && preg_match('/^'.self::NAME.'$/D', $name)) {
                $names[$name] = true;
            }
        }
        $profiles = [];
        $incomplete = false;
        $local = self::localAddresses();
        foreach (array_keys($names) as $name) {
            $response = $switch->executeCommand("sofia xmlstatus profile '$name'", false);
            if (!$response instanceof SimpleXMLElement || !isset($response->{'profile-info'}->name)
                || (string) $response->{'profile-info'}->name !== (string) $name) {
                $incomplete = true;
                continue;
            }
            $info = $response->{'profile-info'};
            foreach (['sip-ip', 'ext-sip-ip'] as $field) {
                if ($ip = SipFirewallTrust::ipv4((string) $info->{$field})) {
                    $local[$ip] = true;
                }
            }
            foreach (['bind-url', 'tls-bind-url', 'ws-bind-url', 'wss-bind-url'] as $field) {
                $url = (string) $info->{$field};
                if (!preg_match('~^sips?:[^@]+@([\d.]+):(\d+)(?:;|$)~', $url, $match)
                    || !preg_match('/;transport=([a-z,]+)(?:;|$)/i', $url, $transport)) {
                    continue;
                }
                $host = preg_match('/;maddr=([^;]+)/', $url, $bind) ? $bind[1] : $match[1];
                $port = (int) $match[2];
                if (!SipFirewallTrust::ipv4($host) || $port < 1 || $port > 65535) {
                    continue;
                }
                $local[$host] = true;
                foreach (explode(',', strtolower($transport[1])) as $protocol) {
                    if (in_array($protocol, ['udp', 'tcp', 'tls', 'ws', 'wss'], true)) {
                        $profiles[$name][] = compact('host', 'port', 'protocol');
                    }
                }
            }
        }
        if (!$profiles) {
            throw new RuntimeException('No verified IPv4 SIP listeners found.');
        }

        return [$profiles, $local, $incomplete];
    }

    public static function localAddresses(): array
    {
        $interfaces = net_get_interfaces();
        if (!$interfaces) {
            throw new RuntimeException('Cannot determine local interface addresses.');
        }
        $local = [];
        foreach ($interfaces as $interface) {
            foreach ($interface['unicast'] ?? [] as $entry) {
                if ($ip = SipFirewallTrust::ipv4($entry['address'] ?? '')) {
                    $local[$ip] = true;
                }
            }
        }
        if (!$local) {
            throw new RuntimeException('Missing local IPv4 addresses.');
        }

        return $local;
    }
}
