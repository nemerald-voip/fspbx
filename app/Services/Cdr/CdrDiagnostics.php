<?php

namespace App\Services\Cdr;

use Illuminate\Support\Str;
use UnexpectedValueException;

/**
 * Compact, versioned per-leg facts. Group positions are persisted. Append only
 * within v1. A missing group or trailing position means unknown, never zero.
 */
final class CdrDiagnostics
{
    public const MAX_BYTES = 4096;

    // All measured quantities are nonnegative. Reserve negative integers in v1
    // for these frequent strings. Never reorder or reuse an existing ID.
    private const LABELS = [
        -1 => 'NORMAL_CLEARING', -2 => 'ORIGINATOR_CANCEL', -3 => 'USER_BUSY',
        -4 => 'NO_ANSWER', -5 => 'LOSE_RACE', -6 => 'RECOVERY_ON_TIMER_EXPIRE',
        -7 => 'ANSWER', -8 => 'SUCCESS', -9 => 'EARLY MEDIA', -10 => 'DELAYED NEGOTIATION',
        -11 => 'sendrecv', -12 => 'sendonly', -13 => 'recvonly', -14 => 'disabled',
        -15 => 'rfc2833', -16 => 'success-silence', -17 => 'AES_CM_128_HMAC_SHA1_80',
        -18 => 'internal', -19 => 'external', -20 => 'bridge', -21 => 'transfer',
        -22 => 'record_session', -23 => 'callcenter', -24 => 'callcenter_track',
    ];

    private const GROUPS = [
        'node' => ['switchname' => 'name', 'core_uuid' => 'uuid', 'call_uuid' => 'uuid'],
        'sip' => [
            'sip_term_status' => 'status', 'sip_term_cause' => 'uint', 'sip_invite_failure_status' => 'status',
            'proto_specific_hangup_cause' => 'protocol', 'reason_protocol' => 'code', 'reason_cause' => 'uint',
        ],
        'route' => [
            'sofia_profile_name' => 'name', 'sip_network_port' => 'port', 'sip_via_protocol' => 'transport',
            'sip_nat_detected' => 'bool', 'sip_gateway_name' => 'name',
        ],
        'bridge' => [
            'bridge_hangup_cause' => 'code', 'last_bridge_hangup_cause' => 'code',
            'last_bridge_proto_specific_hangup_cause' => 'protocol',
        ],
        'result' => [
            'endpoint_disposition' => 'endpoint', 'originate_disposition' => 'code', 'dialstatus' => 'code',
            'originate_failed_cause' => 'code', 'transfer_disposition' => 'code', 'call_completed_elsewhere' => 'bool',
        ],
        'media' => [
            'local_media_port' => 'port', 'remote_media_port' => 'port', 'audio_media_flow' => 'flow',
            'remote_audio_media_flow' => 'flow', 'rtp_secure_audio_confirmed' => 'bool',
            'rtp_secure_media_negotiated' => 'suite',
        ],
        'adjust' => [
            'rtp_auto_adjust_audio' => 'bool', 'remote_audio_ip' => 'ip', 'remote_audio_port' => 'port',
            'remote_audio_ip_reported' => 'ip', 'remote_audio_port_reported' => 'port',
        ],
        'in' => [
            'rtp_audio_in_packet_count' => 'count', 'rtp_audio_in_media_packet_count' => 'count',
            'rtp_audio_in_skip_packet_count' => 'count', 'rtp_audio_in_dtmf_packet_count' => 'count',
            'rtp_audio_in_flaw_total' => 'count',
        ],
        'out' => [
            'rtp_audio_out_packet_count' => 'count', 'rtp_audio_out_media_packet_count' => 'count',
            'rtp_audio_out_skip_packet_count' => 'count', 'rtp_audio_out_dtmf_packet_count' => 'count',
        ],
        'jitter' => [
            'rtp_audio_in_jitter_packet_count' => 'count', 'rtp_audio_in_jitter_min_variance' => 'metric',
            'rtp_audio_in_jitter_max_variance' => 'metric', 'rtp_audio_in_jitter_loss_rate' => 'metric',
            'rtp_audio_in_jitter_burst_rate' => 'metric',
        ],
        'timers' => [
            'media_timeout' => 'uint', 'media_hold_timeout' => 'uint',
            'media_timeout_audio' => 'uint', 'media_hold_timeout_audio' => 'uint',
            'rtp_timeout_sec' => 'uint', 'rtp_hold_timeout_sec' => 'uint',
        ],
        'dial' => ['originate_timeout' => 'uint', 'call_timeout' => 'uint', 'leg_timeout' => 'uint', 'progress_timeout' => 'uint'],
        'quality' => [
            'rtp_audio_rtcp_packet_count' => 'count', 'rtp_use_codec_ptime' => 'uint',
            'rtp_audio_in_mean_interval' => 'metric', 'rtp_audio_in_quality_percentage' => 'metric',
        ],
        'input' => ['dtmf_type' => 'code', 'read_result' => 'code', 'ivr_menu_status' => 'code'],
        'record' => [
            'record_ms' => 'count', 'record_file_size' => 'count',
            'record_completion_cause' => 'code', 'record_discarded' => 'bool',
        ],
        'fax' => [
            'fax_success' => 'bool', 'fax_result_code' => 'uint', 'fax_t38_status' => 'code',
            'fax_document_transferred_pages' => 'uint', 'fax_document_total_pages' => 'uint',
            'fax_bad_rows' => 'uint', 'fax_transfer_rate' => 'uint', 'fax_ecm_used' => 'bool',
            'outbound_fax_attempt_uuid' => 'uuid',
        ],
        'queue' => [
            'cc_last_agent_tier_level' => 'uint', 'cc_last_agent_tier_position' => 'uint',
            'cc_exit_key' => 'present', 'cc_audio_segment_result' => 'code',
        ],
        'callback' => [
            'cc_callback_phase' => 'code', 'cc_callback_cdr_bridged' => 'bridge',
            'cc_callback_cdr_answered' => 'bool', 'cc_callback_attempt' => 'uuid', 'cc_callback_accepted' => 'uuid',
        ],
        'links' => [
            'dynamic_route_uuid' => 'uuid', 'call_block_uuid' => 'uuid', 'call_flow_uuid' => 'uuid',
            'refer_uuid' => 'uuid', 'other_loopback_leg_uuid' => 'uuid', 'basic_dialer_campaign_attempt_uuid' => 'uuid',
            'vm_notify_attempt_uuid' => 'uuid', 'ai_receptionist_uuid' => 'uuid',
        ],
        'conference' => ['conference_moderator' => 'bool', 'conference_silent_entry' => 'bool', 'conference_ghost' => 'bool'],
        'headers' => ['sip_h_Identity' => 'present', 'sip_h_Diversion' => 'present', 'sip_h_Privacy' => 'present'],
    ];

    public static function encode(CdrDocument $doc): string
    {
        $vars = $doc->details['variables'];
        $root = $doc->details['@attributes'] ?? [];
        $audio = $doc->details['call-stats']['audio'] ?? [];
        $data = ['v' => 1];
        $invalid = 0;
        $vars['switchname'] = $root['switchname'] ?? null;
        $vars['core_uuid'] = $root['core-uuid'] ?? null;
        $vars['dialstatus'] = $vars['DIALSTATUS'] ?? null;
        $vars['record_discarded'] = $vars['RECORD_DISCARDED'] ?? null;
        $vars['sip_h_Identity'] ??= $vars['sip_h_identity'] ?? null;
        $vars['sip_h_Privacy'] ??= $vars['sip_Privacy'] ?? null;
        if (($vars['fax_document_total_pages'] ?? null) === '-1') {
            unset($vars['fax_document_total_pages']);
        }
        unset($vars['reason_protocol'], $vars['reason_cause']);
        if (isset($vars['sip_reason']) && $vars['sip_reason'] !== [] && $vars['sip_reason'] !== '') {
            $reason = self::text($vars['sip_reason']);
            if (preg_match('/(?:^|,)\s*(SIP|Q\.850|FreeSWITCH)\s*;[^,"\r\n]*?\bcause\s*=\s*"?([0-9]{1,6})"?(?=\s*(?:[,;]|$))/i', $reason, $m)) {
                $vars['reason_protocol'] = strtoupper($m[1]);
                $vars['reason_cause'] = $m[2];
            } else {
                $data['reason_unparsed'] = true;
            }
        }

        foreach (self::GROUPS as $key => $fields) {
            $values = [];
            foreach ($fields as $field => $type) {
                $raw = $vars[$field] ?? null;
                $value = self::parse($raw, $type, $invalid);
                if (preg_match('/^rtp_audio_(in|out)_(.+)$/D', $field, $path) || $field === 'rtp_audio_rtcp_packet_count') {
                    $source = $field === 'rtp_audio_rtcp_packet_count'
                        ? ($audio['outbound']['rtcp_packet_count'] ?? null)
                        : ($audio[$path[1].'bound'][$path[2]] ?? null);
                    $nested = self::parse($source, $type, $invalid);
                    if ($nested !== null && $value !== null && $nested !== $value) {
                        $data['rtp_conflicts'][] = $field;
                    }
                    $value ??= $nested;
                }
                $values[] = $field === 'call_uuid' && $value === $doc->uuid ? null : $value;
            }
            while ($values && end($values) === null) {
                array_pop($values);
            }
            if ($values) {
                $data[$key] = $values;
            }
        }

        $events = CdrDiagnosticEvents::collect($doc, $invalid);
        if ($invalid) {
            $data['invalid_values'] = $invalid;
        }
        static $ids;
        $ids ??= array_flip(self::LABELS);
        $pack = static function (&$value) use ($ids): void {
            if (is_string($value) && isset($ids[$value])) {
                $value = $ids[$value];
            }
        };
        array_walk_recursive($data, $pack);
        array_walk_recursive($events, $pack);
        // A pathological leg must not fill the database or prevent importing its CDR.
        foreach ([16, 8, 4, 2, 0] as $limit) {
            $json = json_encode($data + ['events' => CdrDiagnosticEvents::limit($events, $limit)], JSON_THROW_ON_ERROR);
            if (strlen($json) <= self::MAX_BYTES) {
                return $json;
            }
        }

        return json_encode(['v' => 1, 'truncated' => true, 'events' => CdrDiagnosticEvents::limit($events, 0)], JSON_THROW_ON_ERROR);
    }

    /** Expand trusted, locally stored groups for an administrator inspecting one leg. */
    public static function expand(string $json): array
    {
        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        if (($data['v'] ?? null) !== 1) {
            throw new UnexpectedValueException('Unsupported CDR diagnostics version.');
        }
        array_walk_recursive($data, static function (&$value): void {
            if (is_int($value) && $value < 0) {
                $value = self::LABELS[$value] ?? throw new UnexpectedValueException('Invalid diagnostic label.');
            }
        });
        $result = [];
        foreach (self::GROUPS as $key => $fields) {
            foreach (array_keys($fields) as $i => $name) {
                if (isset($data[$key][$i])) {
                    $result[$name] = $data[$key][$i];
                }
            }
            unset($data[$key]);
        }

        $data['events'] = CdrDiagnosticEvents::expand($data['events'] ?? []);
        return $result + $data;
    }

    public static function text(mixed $value): string
    {
        return is_string($value) ? rawurldecode($value) : '';
    }

    public static function parse(mixed $raw, string $type, int &$invalid): mixed
    {
        if ($raw === null || $raw === '' || $raw === []) {
            return null;
        }
        if ($type === 'present') {
            return true;
        }
        $v = self::text($raw);
        if ($type === 'bridge') {
            $type = Str::isUuid($v) ? 'uuid' : 'bool';
        }
        $value = match ($type) {
            'count', 'uint', 'port' => self::number($v, match ($type) {
                'port' => 65535, 'uint' => 4294967295, default => PHP_INT_MAX,
            }),
            'metric' => strlen($v) <= 32 && is_numeric($v) && is_finite((float) $v) && (float) $v >= 0 ? (float) $v : null,
            'bool' => match (strtolower($v)) {
                'true', 'yes', 'on', '1' => true,
                'false', 'no', 'off', '0' => false,
                default => null,
            },
            'uuid' => Str::isUuid($v) ? strtolower($v) : null,
            'ip' => filter_var($v, FILTER_VALIDATE_IP) ?: null,
            'name' => preg_match('/^[a-z0-9_.-]{1,128}$/iD', $v) ? $v : null,
            'code' => preg_match('/^[a-z][a-z0-9_.-]{0,63}$/iD', $v) ? $v : null,
            'endpoint' => preg_match('/^[A-Z0-9][A-Z0-9_.-]{0,63}$/D', $v) || in_array($v, [
                'T.38 NEGOTIATION ERROR', 'PROXY MEDIA', 'DELAYED NEGOTIATION', 'CODEC NEGOTIATION ERROR',
                'NO CODECS', '3PCC DISABLED', 'EARLY MEDIA', 'INBOUND CALL', 'RTP ERROR',
            ], true) ? $v : null,
            'status' => preg_match('/^[1-6][0-9]{2}$/D', $v) ? (int) $v : null,
            'protocol' => preg_match('/^(?:sip|q\.850|freeswitch):[0-9]{1,6}$/iD', $v) ? $v : null,
            'transport' => in_array(strtolower($v), ['udp', 'tcp', 'tls', 'ws', 'wss', 'sctp'], true) ? strtolower($v) : null,
            'flow' => in_array($v, ['sendrecv', 'sendonly', 'recvonly', 'inactive', 'disabled'], true) ? $v : null,
            'suite' => preg_match('/^(?:AEAD_)?AES(?:_CM)?_(?:128|192|256)(?:_CM)?(?:_HMAC_SHA1_(?:32|80)|_GCM(?:_8)?|_NULL_AUTH)$/iD', $v) ? $v : null,
        };
        if ($value === null) {
            $invalid++;
        }

        return $value;
    }

    private static function number(string $v, int $max): ?int
    {
        if (strlen($v) > 19 || !ctype_digit($v)) {
            return null;
        }
        $n = (int) $v;
        return $n <= $max && (string) $n === (ltrim($v, '0') ?: '0') ? $n : null;
    }
}

