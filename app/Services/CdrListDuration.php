<?php

namespace App\Services;

use App\Support\CdrPickupHistory;

/** Use the same linked channels for CDR durations and extension statistics. */
final class CdrListDuration
{
    public static function sql(bool $hasCallbacks, int $window, bool $withExtensionTalk = false): string
    {
        $callback = $hasCallbacks
            ? "OR (v_xml_cdr.cc_callback_attempt_uuid IS NOT NULL AND v_xml_cdr.cc_callback_role IN ('agent', 'customer'))"
            : '';
        $scope = "leg.domain_uuid = v_xml_cdr.domain_uuid
            AND leg.xml_cdr_uuid <> v_xml_cdr.xml_cdr_uuid
            AND leg.start_epoch BETWEEN GREATEST(0, v_xml_cdr.start_epoch - $window)
                AND GREATEST(v_xml_cdr.start_epoch, v_xml_cdr.end_epoch) + $window";
        $fields = 'leg.xml_cdr_uuid, leg.start_epoch, leg.end_epoch';
        if ($withExtensionTalk) {
            $fields .= ', leg.caller_id_number, leg.destination_number, leg.answer_epoch, leg.billsec, leg.status, leg.call_flow';
        }
        $legs = "SELECT $fields FROM v_xml_cdr leg WHERE $scope";
        $nativeLegs = "$legs AND leg.originating_leg_uuid = v_xml_cdr.xml_cdr_uuid
            UNION ALL
            $legs AND v_xml_cdr.call_center_queue_uuid IS NOT NULL AND leg.cc_member_session_uuid = v_xml_cdr.xml_cdr_uuid";
        $laterEnd = 'leg.start_epoch > 0 AND leg.end_epoch >= leg.start_epoch
            AND leg.end_epoch > GREATEST(COALESCE(v_xml_cdr.end_epoch, 0),
                v_xml_cdr.start_epoch + COALESCE(v_xml_cdr.duration, 0))';
        $fallback = 'v_xml_cdr.duration';
        $aggregate = "COALESCE(MAX(leg.end_epoch) - v_xml_cdr.start_epoch, $fallback)";
        $filter = "WHERE $laterEnd";
        if ($withExtensionTalk) {
            $root = CdrExtensionTalkTime::channelSql('v_xml_cdr');
            $leg = CdrExtensionTalkTime::channelSql('leg');
            $duration = "COALESCE(MAX(leg.end_epoch) FILTER (WHERE $laterEnd) - v_xml_cdr.start_epoch, v_xml_cdr.duration)";
            $aggregate = "jsonb_build_object('duration', $duration, 'channels',
                jsonb_build_array($root) || COALESCE(jsonb_agg($leg), '[]'::jsonb))";
            // Callbacks report the selected phone's native answered interval.
            $nativePhone = CdrExtensionTalkTime::channelSql('v_xml_cdr', withProfiles: false);
            $fallback = "jsonb_build_object('duration', v_xml_cdr.duration, 'channels', jsonb_build_array($nativePhone))";
            $filter = '';
        }
        $native = "SELECT $aggregate FROM ($nativeLegs) leg $filter";

        // A confirmed pickup can identify a picker whose native parent is a different channel.
        // Walk that history only for saved pickups, with the same frontier limits as Call Details.
        $maxLegs = CdrPickupHistory::MAX_RELATED_CHANNELS;
        $maxDepth = CdrPickupHistory::MAX_FORWARDING_DEPTH;
        $pickupEnd = <<<SQL
            WITH RECURSIVE pickers AS (
                SELECT (e->>'picker_uuid')::uuid AS id
                FROM jsonb_path_query(v_xml_cdr.call_flow, '$[*].pickup_events[*]') e
                WHERE e->>'domain_uuid' = v_xml_cdr.domain_uuid::text
                  AND e->>'target_uuid' = v_xml_cdr.xml_cdr_uuid::text
                  AND e->>'picker_uuid' <> e->>'target_uuid'
                  AND e->>'picker_uuid' ~* '^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$'
                  AND e->>'connected_at' IS NOT NULL
                  AND e->>'code' ~ '^(\*\*[0-9]*|\*97[0-9]+|\*8)$'
                  AND e->>'ringing_extension' ~ '^[0-9]{1,32}$' AND e->>'pickup_extension' ~ '^[0-9]{1,32}$'
                  AND CASE WHEN e->>'at' ~ '^[0-9]+$' THEN (e->>'at')::numeric > 0 ELSE false END
            ), first_legs AS (
                SELECT leg.xml_cdr_uuid, leg.start_epoch FROM ($nativeLegs) leg
                UNION
                SELECT leg.xml_cdr_uuid, leg.start_epoch FROM pickers
                JOIN v_xml_cdr leg ON leg.xml_cdr_uuid = pickers.id WHERE $scope
                ORDER BY start_epoch, xml_cdr_uuid LIMIT $maxLegs
            ), history(seen, frontier, depth) AS (
                SELECT ARRAY[v_xml_cdr.xml_cdr_uuid], ARRAY(SELECT xml_cdr_uuid FROM first_legs), 0
                UNION ALL
                SELECT seen || frontier, children.ids, depth + 1
                FROM history
                CROSS JOIN LATERAL (
                    SELECT ARRAY(
                        SELECT leg.xml_cdr_uuid FROM v_xml_cdr leg
                        WHERE $scope AND leg.originating_leg_uuid = ANY(frontier)
                          AND leg.xml_cdr_uuid <> ALL(seen || frontier)
                        ORDER BY leg.start_epoch, leg.xml_cdr_uuid
                        LIMIT GREATEST(0, $maxLegs - cardinality(seen) - cardinality(frontier))
                    ) AS ids
                ) children
                WHERE depth < $maxDepth AND cardinality(frontier) > 0 AND cardinality(seen) < $maxLegs
            )
            SELECT CASE WHEN EXISTS (SELECT 1 FROM pickers) THEN (
                SELECT $aggregate FROM history
                CROSS JOIN LATERAL unnest(history.frontier) member(id)
                JOIN v_xml_cdr leg ON leg.xml_cdr_uuid = member.id $filter
            ) ELSE ($native) END
            SQL;

        return <<<SQL
            CASE WHEN COALESCE(v_xml_cdr.start_epoch, 0) <= 0 $callback THEN $fallback
                 WHEN jsonb_path_exists(v_xml_cdr.call_flow, '$[*].pickup_events[*]') THEN ($pickupEnd)
                 ELSE ($native) END
            SQL;
    }
}
