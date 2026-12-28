<?php

namespace App\Services\SipInvite;

use DateTimeImmutable;
use DateTimeZone;

/** One instance per local log. Only confirmed Call-ID digests survive a checkpoint. */
final class Detector
{
    private const LIMIT = 8192;
    private const PREFIX = '~^([a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}) (\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)\.\d+ [\d.]+% (.+)$~D';
    private const INVITE = '~^\[INFO\] sofia\.c:\d+ sofia/([^/\s]+)/\S+ receiving invite from ([\d.]+):\d+ version: [^\r\n]+? call-id: (\S{1,512})$~D';

    private array $pending = [];
    private array $strikes = [];
    private array $blocked = [];
    private int $nextPurge = 0;
    private string $stamp = '';
    private int $timestamp;
    public int $skipped = 0;
    public bool $dirty = false;

    public function __construct(private DateTimeZone $timezone, private array $profiles, private array $local) {}

    public static function eligible(string $ip, array $local): bool
    {
        return !isset($local[$ip]) && (int) $ip < 224
            && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE);
    }

    public function restore(array $strikes, int $now): void
    {
        $this->strikes = array_slice($strikes, 0, self::LIMIT, true);
        $this->purge($now);
    }

    public function checkpoint(): array
    {
        return $this->strikes;
    }

    public function setBlocked(array $ips): void
    {
        $this->blocked = array_fill_keys($ips, true);
        foreach ($this->strikes as $key => $calls) {
            if (isset($this->blocked[explode('/', $key, 2)[1]])) {
                unset($this->strikes[$key]);
                $this->dirty = true;
            }
        }
    }

    public function purge(int $now): void
    {
        if ($now < $this->nextPurge) {
            return;
        }
        $this->nextPurge = $now + 5;
        foreach ($this->pending as $uuid => $call) {
            if ($call['at'] < $now - 60) {
                unset($this->pending[$uuid]);
            }
        }
        foreach ($this->strikes as $key => $calls) {
            if (max($calls) <= $now - 600 || max($calls) > $now + 2) {
                unset($this->strikes[$key]);
                $this->dirty = true;
            }
        }
    }

    /** @return array{ip:string,profile:string,time:int}|null */
    public function read(string $line, int $now): ?array
    {
        $incoming = str_contains($line, ' receiving invite from ');
        if (!$incoming && !str_contains($line, ' Abandoned') && !str_contains($line, ' Hangup sofia/')
            && !str_contains($line, 'Running State Change CS_ROUTING') && !str_contains($line, ' -> ACTIVE')) {
            return null;
        }
        if (strlen($line) > 8192 || !preg_match(self::PREFIX, rtrim($line, "\r\n"), $fields)) {
            $this->skipped++;
            return null;
        }
        [, $uuid, $stamp, $msg] = $fields;
        if ($this->stamp !== $stamp) {
            $time = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $stamp, $this->timezone);
            if (!$time || $time->format('Y-m-d H:i:s') !== $stamp) {
                $this->skipped++;
                return null;
            }
            $this->stamp = $stamp;
            $this->timestamp = $time->getTimestamp();
        }
        $at = $this->timestamp;
        if ($at < $now - 30 || $at > $now + 2) {
            $this->skipped++;
            unset($this->pending[$uuid]);
            return null;
        }

        if ($incoming) {
            if (!preg_match(self::INVITE, $msg, $match) || !isset($this->profiles[$match[1]])) {
                $this->skipped++;
                unset($this->pending[$uuid]);
                return null;
            }
            [, $profile, $ip, $id] = $match;
            if (isset($this->blocked[$ip]) || !self::eligible($ip, $this->local)) {
                unset($this->pending[$uuid]);
                return null;
            }
            $digest = hash('sha256', $id);
            if (isset($this->pending[$uuid])) {
                $old = $this->pending[$uuid];
                if ($ip !== $old['ip'] || $profile !== $old['profile'] || $digest !== $old['digest']) {
                    unset($this->pending[$uuid]);
                }
                return null;
            }
            if (count($this->pending) >= self::LIMIT) {
                $this->skipped++;
                return null;
            }
            $this->pending[$uuid] = compact('profile', 'ip', 'digest', 'at') + ['warning' => null];
            return null;
        }

        $call = $this->pending[$uuid] ?? null;
        if (!$call) {
            return null;
        }
        if (str_contains($msg, 'Running State Change CS_ROUTING') || str_contains($msg, ' -> ACTIVE')
            || $at - $call['at'] < 8 || $at - $call['at'] > 20) {
            unset($this->pending[$uuid]);
            return null;
        }
        $profile = $call['profile'];
        $channel = 'sofia/'.preg_quote($profile, '~').'/\S+';
        if (preg_match('~^\[WARNING\] switch_core_state_machine\.c:\d+ '.$uuid.' '.$channel.' Abandoned$~D', $msg)) {
            $this->pending[$uuid]['warning'] = $at;
            return null;
        }

        unset($this->pending[$uuid]);
        if ($call['warning'] === null || $at < $call['warning']
            || !preg_match('~^\[NOTICE\] switch_core_state_machine\.c:\d+ Hangup '.$channel.' \[CS_NEW\] \[WRONG_CALL_STATE\]$~D', $msg)) {
            return null;
        }

        $ip = $call['ip'];
        if (isset($this->blocked[$ip])) {
            return null;
        }
        $key = "$profile/$ip";
        if (!isset($this->strikes[$key]) && count($this->strikes) >= self::LIMIT) {
            $this->skipped++;
            return null;
        }
        $calls = array_filter($this->strikes[$key] ?? [], fn ($t) => $t > $at - 600 && $t <= $at);
        if (isset($calls[$call['digest']])) {
            return null;
        }
        $calls[$call['digest']] = $at;
        $this->dirty = true;
        if (count($calls) < 3) {
            $this->strikes[$key] = $calls;
            return null;
        }
        unset($this->strikes[$key]);

        return ['ip' => $ip, 'profile' => $profile, 'time' => $at];
    }
}
