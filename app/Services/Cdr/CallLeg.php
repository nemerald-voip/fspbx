<?php

namespace App\Services\Cdr;

use App\Support\CdrPickupHistory;
use Illuminate\Support\Str;
use SimpleXMLElement;

final class CallLeg
{
    private const FAILED_CAUSES = [
        'CALL_REJECTED', 'CHAN_NOT_IMPLEMENTED', 'DESTINATION_OUT_OF_ORDER', 'EXCHANGE_ROUTING_ERROR',
        'INCOMPATIBLE_DESTINATION', 'INVALID_NUMBER_FORMAT', 'MANDATORY_IE_MISSING', 'NETWORK_OUT_OF_ORDER',
        'NORMAL_TEMPORARY_FAILURE', 'NORMAL_UNSPECIFIED', 'NO_ROUTE_DESTINATION', 'RECOVERY_ON_TIMER_EXPIRE',
        'REQUESTED_CHAN_UNAVAIL', 'SUBSCRIBER_ABSENT', 'SYSTEM_SHUTDOWN', 'UNALLOCATED_NUMBER',
    ];

    public static function ringGroupMissedCall(SimpleXMLElement $vars): bool
    {
        // A different bridge means a later destination answered the call.
        return (string) $vars->ring_group_missed_call === 'true' && (string) $vars->missed_call === 'true'
            && (string) $vars->bridge_uuid === (string) $vars->ring_group_missed_bridge_uuid;
    }

    public static function status(SimpleXMLElement $vars, string $destination, string $missed): string
    {
        $attempt = (string) $vars->cc_callback_attempt;
        $agent = (string) $vars->cc_side === 'agent';
        $answered = (int) $vars->billsec > 0;
        $cause = (string) $vars->hangup_cause;

        // A confirmed callback request and a real callback endpoint's answer take precedence.
        if ((string) $vars->cc_side === 'member' && $attempt === '' && (string) $vars->cc_callback_role === ''
            && Str::isUuid(rawurldecode((string) $vars->cc_callback_accepted))) {
            return 'callback_requested';
        }
        if (Str::isUuid($attempt) && ((string) $vars->cc_callback_cdr_answered === 'true'
            || (self::isSip($vars) && (int) $vars->answer_epoch > 0))) {
            return 'answered';
        }

        $status = match (true) {
            in_array($cause, self::FAILED_CAUSES, true) => 'failed',
            $cause === 'USER_BUSY' => 'busy',
            $cause === 'ORIGINATOR_CANCEL' => 'cancelled',
            str_starts_with($destination, '*99'), isset($vars->voicemail_answer_stamp) => 'voicemail',
            $missed === 'true' => 'missed',
            $cause === 'NO_ANSWER' => 'no_answer',
            $answered => 'answered',
            in_array((string) $vars->last_bridge_hangup_cause, self::FAILED_CAUSES, true) => 'failed',
            default => null,
        };
        if ($agent && !$answered && !in_array($status, ['busy', 'cancelled', 'failed'], true)) {
            return 'no_answer';
        }
        return $status ?? 'failed';
    }

    public static function callbackFields(SimpleXMLElement $vars): array
    {
        $attempt = (string) $vars->cc_callback_attempt;
        $role = (string) $vars->cc_callback_role;
        return Str::isUuid($attempt) && in_array($role, ['agent', 'customer'], true) && self::isSip($vars)
            ? ['cc_callback_attempt_uuid' => $attempt, 'cc_callback_role' => $role] : [];
    }

    public static function originatingLegUuid(SimpleXMLElement $vars, array $pickup = []): string
    {
        $uuid = rawurldecode((string) $vars->uuid);
        $parent = rawurldecode((string) $vars->originating_leg_uuid) ?: CdrPickupHistory::parent($uuid, $pickup);
        if ($parent !== '' || (string) $vars->loopback_leg !== 'B'
            || !str_starts_with(rawurldecode((string) $vars->channel_name), 'loopback/')) {
            return $parent;
        }
        $loopback = rawurldecode((string) $vars->other_loopback_from_uuid);
        return Str::isUuid($loopback) && strcasecmp($loopback, $uuid) !== 0 ? $loopback : '';
    }

    private static function isSip(SimpleXMLElement $vars): bool
    {
        return str_starts_with(rawurldecode((string) $vars->channel_name), 'sofia/');
    }
}
