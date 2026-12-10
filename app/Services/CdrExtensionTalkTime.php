<?php

namespace App\Services;

final class CdrExtensionTalkTime
{
    /** Fetch just the bridge times and endpoint identities from the saved FreeSWITCH profiles. */
    public static function channelSql(string $row, bool $withProfiles = true): string
    {
        $profiles = $withProfiles ? <<<SQL
                (SELECT jsonb_agg(jsonb_build_object(
                    'start', p #>> '{times,profile_created_time}', 'end', p #>> '{times,profile_end_time}',
                    'bridge', p #>> '{times,bridged_time}', 'caller', p #>> '{caller_profile,caller_id_number}',
                    'callee', p #>> '{caller_profile,callee_id_number}', 'destination', p #>> '{caller_profile,destination_number}',
                    'channel', p #>> '{caller_profile,chan_name}'
                )) FROM jsonb_path_query($row.call_flow, '$[*]') p)
            SQL : 'NULL';

        return <<<SQL
            jsonb_build_object('caller', $row.caller_id_number, 'destination', $row.destination_number,
                'answer', $row.answer_epoch, 'end', $row.end_epoch, 'billsec', $row.billsec, 'status', $row.status,
                'profiles', $profiles)
            SQL;
    }

    /** Merge both sides of each bridge per extension before adding up the connected seconds. */
    public static function secondsByExtension(array $timing, array $numberToUuid, array $rootMatches): array
    {
        $intervals = [];
        foreach ($timing['channels'] as $index => $channel) {
            $hasProfileTimes = false;
            foreach ($channel['profiles'] ?? [] as $profile) {
                $start = (int) $profile['start'];
                $end = (int) $profile['end'];
                $bridge = (int) $profile['bridge'];
                if ($start <= 0 || $end < $start || !is_numeric($profile['bridge'])) {
                    continue;
                }
                $hasProfileTimes = true;
                if ($bridge < $start || $bridge > $end) {
                    continue;
                }

                // The device channel survives a park or transfer even when the caller ID changes.
                preg_match('~^sofia/[^/]+/([^/@]+)@~', (string) $profile['channel'], $phone);
                $callee = $profile['callee'];
                if ($callee === null || $callee === '' || $callee === '[]') {
                    $callee = $profile['destination'];
                }
                $numbers = [$phone[1] ?? '', $profile['caller'], $callee];
                foreach (array_unique($numbers) as $number) {
                    if (isset($numberToUuid[$number])) {
                        $intervals[$numberToUuid[$number]][] = [intdiv($bridge, 1000000), intdiv($end, 1000000)];
                    }
                }
            }

            // Older CDRs can have native billed seconds without any saved profile times.
            if ($hasProfileTimes || !in_array($channel['status'], [null, '', 'answered'], true)) {
                continue;
            }
            $end = (int) $channel['end'];
            $seconds = (int) $channel['billsec'];
            if ($seconds <= 0 || $end <= 0) {
                continue;
            }
            $matches = $index === 0 ? $rootMatches : [];
            foreach ([$channel['caller'], $channel['destination']] as $number) {
                if (isset($numberToUuid[$number])) {
                    $matches[$numberToUuid[$number]] = true;
                }
            }
            foreach ($matches as $uuid => $_) {
                $intervals[$uuid][] = [max((int) $channel['answer'], $end - $seconds), $end];
            }
        }

        $totals = [];
        foreach ($intervals as $uuid => $spans) {
            sort($spans);
            $until = 0;
            $totals[$uuid] = 0;
            foreach ($spans as [$from, $to]) {
                $totals[$uuid] += max(0, $to - max($until, $from));
                $until = max($until, $to);
            }
        }
        return $totals;
    }
}
