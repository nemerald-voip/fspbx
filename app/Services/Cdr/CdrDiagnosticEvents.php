<?php

namespace App\Services\Cdr;

use Illuminate\Support\Str;

/** Keep source order, including repeated peers. Never copy application arguments or transfer destinations. */
final class CdrDiagnosticEvents
{
    private const ACTIONS = [
        'bridge', 'transfer', 'att_xfer', 'valet_park', 'park', 'intercept', 'callcenter',
        'record_session', 'stop_record_session', 'conference', 'ivr', 'play_and_get_digits',
        'read', 'voicemail', 'hangup', 'fifo', 'deflect', 'rxfax', 'txfax', 'respond',
        'sched_hangup', 'callcenter_track',
    ];

    private const COLUMNS = [
        'apps' => ['application', 'offset_ms', 'response_code'],
        'attempts' => ['peer_uuid', 'cause'],
        'holds' => ['on_ms', 'off_ms', 'peer_uuid'],
        'transfers' => ['epoch', 'type', 'source_uuid', 'peer_uuid'],
    ];

    public static function collect(CdrDocument $doc, int &$invalid): array
    {
        $details = $doc->details;
        $vars = $details['variables'];
        $start = CdrDiagnostics::parse($vars['start_uepoch'] ?? null, 'count', $invalid);
        $events = [];
        $log = self::entries($details['app_log']['application'] ?? []);
        if (!$log) {
            $events['app_log_missing'] = true;
        }
        foreach ($log as $entry) {
            $attrs = $entry['@attributes'] ?? [];
            $name = $attrs['app_name'] ?? null;
            if ($name === 'record' || $name === 'record_session') {
                $events['recorders'] = ($events['recorders'] ?? 0) + 1;
            }
            if ($name === 'playback') {
                $events['playbacks'] = ($events['playbacks'] ?? 0) + 1;
                $events['first_playback_ms'] ??= self::offset($attrs['app_stamp'] ?? null, $start, $invalid);
            }
            if ($name === 'eavesdrop') {
                $events['monitoring'] = true;
            }
            if (!in_array($name, self::ACTIONS, true)) {
                continue;
            }
            $item = [$name, self::offset($attrs['app_stamp'] ?? null, $start, $invalid)];
            if ($name === 'respond' && preg_match('/^([1-6][0-9]{2})(?:\s|$)/', CdrDiagnostics::text($attrs['app_data'] ?? null), $m)) {
                $item[] = (int) $m[1];
            }
            self::append($events, 'apps', $item);
        }

        foreach (self::entries($vars['originate_causes'] ?? []) as $entry) {
            $parts = explode(';', CdrDiagnostics::text($entry), 2);
            $peer = strtolower($parts[0]);
            if (!Str::isUuid($peer) || !isset($parts[1])) {
                $invalid++;
                continue;
            }
            $cause = $parts[1] === 'NONE' ? null : CdrDiagnostics::parse($parts[1], 'code', $invalid);
            self::append($events, 'attempts', [$peer, $cause]);
        }

        foreach (self::entries($details['hold-record']['hold'] ?? []) as $entry) {
            $attrs = $entry['@attributes'] ?? [];
            $on = self::offset($attrs['on'] ?? null, $start, $invalid);
            $off = self::offset($attrs['off'] ?? null, $start, $invalid);
            if ($off !== null && $on !== null && $off < $on) {
                $off = null;
                $invalid++;
            }
            $peer = CdrDiagnostics::parse($attrs['bridged-to'] ?? null, 'uuid', $invalid);
            self::append($events, 'holds', [$on, $off, $peer]);
        }

        foreach (self::entries($vars['transfer_history'] ?? []) as $entry) {
            $parts = explode(':', CdrDiagnostics::text($entry), 4);
            if (count($parts) !== 4 || !in_array($parts[2], ['bl_xfer', 'att_xfer', 'uuid_br'], true)) {
                $invalid++;
                continue;
            }
            $time = CdrDiagnostics::parse($parts[0], 'count', $invalid);
            $source = CdrDiagnostics::parse($parts[1], 'uuid', $invalid);
            $item = [$time, $parts[2], $source === $doc->uuid ? null : $source];
            if ($parts[2] === 'uuid_br') {
                $item[] = CdrDiagnostics::parse($parts[3], 'uuid', $invalid);
            }
            self::append($events, 'transfers', $item);
        }

        $errors = self::entries($details['call-stats']['audio']['error-log']['error-period'] ?? []);
        if ($errors) {
            $longest = $last = null;
            foreach ($errors as $period) {
                $duration = CdrDiagnostics::parse($period['duration-msec'] ?? null, 'count', $invalid);
                $at = self::offset($period['start'] ?? null, $start, $invalid);
                if ($duration !== null && ($longest === null || $duration > $longest)) {
                    $longest = $duration;
                }
                if ($at !== null && ($last === null || $at > $last)) {
                    $last = $at;
                }
            }
            $events['rtp_errors'] = ['count' => count($errors), 'longest_ms' => $longest, 'last_start_ms' => $last];
        }

        return $events;
    }

    private static function entries(mixed $value): array
    {
        return is_array($value) && array_is_list($value) ? $value : [$value];
    }

    private static function offset(mixed $stamp, ?int $start, int &$invalid): ?int
    {
        $time = CdrDiagnostics::parse($stamp, 'count', $invalid);
        return $start && $time >= $start ? intdiv($time - $start, 1000) : null;
    }

    private static function append(array &$events, string $key, array $item): void
    {
        $events[$key][] = $item;
        if (count($events[$key]) > 16) {
            array_splice($events[$key], 8, 1);
            $events['totals'][$key] = ($events['totals'][$key] ?? 16) + 1;
        }
    }

    public static function limit(array $events, int $limit): array
    {
        foreach (self::COLUMNS as $key => $_) {
            $items = $events[$key] ?? [];
            if (count($items) > $limit) {
                $events['totals'][$key] ??= count($items);
                $half = intdiv($limit, 2);
                $events[$key] = $half ? [...array_slice($items, 0, $half), ...array_slice($items, -$half)] : [];
            }
        }
        if (isset($events['totals'])) {
            $events['truncated'] = true;
        }
        return $events;
    }

    public static function expand(array $events): array
    {
        foreach (self::COLUMNS as $key => $columns) {
            foreach ($events[$key] ?? [] as $i => $item) {
                $events[$key][$i] = array_combine($columns, array_pad($item, count($columns), null));
            }
        }
        return $events;
    }
}

