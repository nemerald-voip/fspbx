<?php

namespace App\Services\Cdr;

use App\Support\CdrPickupHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CdrRecord
{
    public function build(CdrDocument $doc, string $leg, string $recordings, array $extraFields, ?callable $acceptExtra = null): array
    {
        $v = $doc->variable(...);
        $vars = $doc->xml->variables;
        $profile = $doc->xml->callflow[0]->caller_profile ?? null;
        $direction = $v('call_direction');
        $callbacks = CallLeg::callbackFields($vars);
        $destination = rawurldecode((string) ($profile->destination_number ?? $vars->destination_number));
        if (!$callbacks && $v('last_sent_callee_id_number') !== '') {
            $destination = $v('last_sent_callee_id_number');
        }
        $prefix = $v('provider_prefix');
        if ($prefix !== '' && str_starts_with($destination, $prefix)) {
            $destination = substr($destination, strlen($prefix));
        }

        // "0" is a valid dialed number, even when another extension answers.
        foreach (['sip_h_caller_destination', 'caller_destination', 'dialed_user'] as $field) {
            $callerDestination = $v($field);
            if ($callerDestination !== '') {
                break;
            }
        }

        $missed = $this->missed($doc);
        $status = CallLeg::status($vars, $destination, $missed);
        $pickupCaller = CdrPickupHistory::originalCaller($doc->details['variables'], $doc->pickup);
        $name = $pickupCaller['caller_id_name'] ?? rawurldecode((string) ($profile->caller_id_name ?? $vars->caller_id_name));
        $number = $pickupCaller['caller_id_number'] ?? rawurldecode((string) ($profile->caller_id_number ?? $vars->caller_id_number ?? $vars->sip_from_user));
        $name = $v('origination_caller_id_name') ?: ($v('effective_caller_id_name') ?: $name);
        $number = $v('origination_caller_id_number') ?: $number;
        if ($direction === 'outbound') {
            $name = $v('effective_caller_id_name') ?: $name;
            $number = $v('effective_caller_id_number') ?: $number;
        }
        if ($v('last_app') === 'intercept') {
            $name = $v('last_sent_callee_id_name') ?: $name;
            $number = $v('last_sent_callee_id_number') ?: $number;
        }
        if ($v('sip_from_domain') !== '' && $v('sip_from_domain') !== $v('domain_name')) {
            $name = $v('sip_from_display') ?: $name;
            $number = $v('sip_from_user') ?: $number;
        }

        $domain = $v('domain_name') ?: ($v('dialed_domain') ?: ($v('sip_invite_domain') ?: $v('sip_req_host')));
        if ($domain === '' && str_contains($v('presence_id'), '@')) {
            $domain = Str::afterLast($v('presence_id'), '@');
        }
        $context = rawurldecode((string) ($profile->context ?? ''));
        $domainId = $v('domain_uuid');
        if (!Str::isUuid($domainId)) {
            $lookup = $domain ?: $context;
            $domainId = $lookup !== '' && !in_array($lookup, ['public', 'default'], true)
                ? DB::table('v_domains')->where('domain_name', $lookup)->value('domain_uuid') : null;
        }
        $extension = $v('extension_uuid');
        if (!Str::isUuid($extension) && $domainId) {
            $dialed = $v('last_sent_callee_id_number') ?: ($v('referred_by_user') ?: $v('dialed_user'));
            $extension = $dialed === '' ? null : DB::table('v_extensions')->where('domain_uuid', $domainId)
                ->where(fn ($q) => $q->where('extension', $dialed)->orWhere('number_alias', $dialed))->value('extension_uuid');
        }
        $queue = $v('call_center_queue_uuid');
        if (!Str::isUuid($queue) && $domainId && $v('cc_queue') !== '') {
            $queue = DB::table('v_call_center_queues')->where('domain_uuid', $domainId)
                ->where('queue_extension', Str::before($v('cc_queue'), '@'))->value('call_center_queue_uuid');
        }
        $bridge = $v('bridge_uuid');
        if ($bridge === '') {
            foreach ($vars->bridge_uuids as $id) {
                $bridge = rawurldecode((string) $id);
            }
        }
        $parent = $direction === 'outbound' && Str::isUuid($v('outbound_fax_uuid')) ? '' : CallLeg::originatingLegUuid($vars, $doc->pickup);
        $row = [
            'xml_cdr_uuid' => $doc->uuid, 'leg' => $leg, 'domain_name' => $domain, 'domain_uuid' => $domainId,
            'extension_uuid' => Str::isUuid($extension) ? $extension : null,
            'call_center_queue_uuid' => Str::isUuid($queue) ? $queue : null,
            'direction' => $v('cc_side') === 'agent' && ($callbacks['cc_callback_role'] ?? '') !== 'agent' ? 'inbound' : $direction,
            'caller_id_name' => $name, 'caller_id_number' => $number, 'destination_number' => $destination,
            'caller_destination' => $callerDestination,
            'source_number' => $v('effective_caller_id_number'), 'network_addr' => $v('sip_network_ip'),
            'status' => $status, 'missed_call' => in_array($status, ['answered','callback_requested'], true) ? 'false' : $missed,
            'voicemail_message' => $v('voicemail_answer_stamp') !== '' && (int) $v('voicemail_message_seconds') > 0,
            'bridge_uuid' => $bridge, 'originating_leg_uuid' => Str::isUuid($parent) ? $parent : null,
            'pdd_ms' => (int) $v('progress_mediamsec') + (int) $v('progressmsec'),
            'call_flow' => json_encode(CdrDocument::callFlow($doc->details), JSON_THROW_ON_ERROR),
        ] + $callbacks;
        foreach (['sip_call_id','accountcode','default_language','digits_dialed','sip_hangup_disposition','pin_number',
            'read_codec','read_rate','write_codec','write_rate','remote_media_ip','hangup_cause','last_app','last_arg',
            'cc_side','cc_queue','cc_agent','cc_agent_type','cc_agent_bridged','cc_cancel_reason','cc_cause',
            'conference_name','conference_member_id'] as $key) {
            $row[$key] = $v($key);
        }
        foreach (['cc_member_uuid','cc_member_session_uuid','cc_agent_uuid','conference_uuid'] as $key) {
            $row[$key] = Str::isUuid($v($key)) ? $v($key) : null;
        }
        foreach (['duration','mduration','billsec','billmsec','waitsec','rtp_audio_in_mos','hangup_cause_q850',
            'cc_queue_joined_epoch','cc_queue_answered_epoch','cc_queue_terminated_epoch','cc_queue_canceled_epoch'] as $key) {
            $row[$key] = is_numeric($v($key)) ? $v($key) : null;
        }
        foreach (['start','answer','end'] as $key) {
            $epoch = $v($key.'_epoch');
            if (ctype_digit($epoch)) {
                $row[$key.'_epoch'] = $epoch;
                $row[$key.'_stamp'] = date('c', (int) $epoch);
            }
        }
        foreach ($extraFields as $path) {
            $parts = array_map('trim', explode(',', $path));
            $column = end($parts);
            if (array_key_exists($column, $row) || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $column)) {
                continue;
            }
            $node = count($parts) === 1 ? $vars : $doc->xml;
            foreach ($parts as $part) {
                $node = $node->{$part} ?? null;
            }
            $value = rawurldecode((string) $node);
            if ($value !== '' && (!$acceptExtra || $acceptExtra($column, $value))) {
                $row[$column] = $value;
            }
        }
        return array_filter($row + $this->recording($doc, $recordings, $domain, $bridge),
            static fn ($value) => $value !== '' && $value !== null);
    }

    private function recordingArchiveDate(CdrDocument $doc): string
    {
        $start = strtotime($doc->variable('start_stamp'));
        return date('Y/M/d', $start === false ? (int) $doc->variable('start_epoch') : $start);
    }

    private function recording(CdrDocument $doc, string $base, string $domain, string $bridge): array
    {
        $v = $doc->variable(...);
        $file = null;
        $length = $v('record_seconds');
        if ($v('record_path') !== '' && $v('record_name') !== '') {
            $file = $v('record_path').'/'.$v('record_name');
        } elseif ($v('cc_record_filename') !== '') {
            $file = $v('cc_record_filename');
        } elseif ($v('last_app') === 'record_session') {
            $file = $v('last_arg');
        } elseif ($v('sofia_record_file') !== '') {
            $file = $v('sofia_record_file');
        } else {
            $length = $v('duration');
            if (preg_match('/^uuid_record\s+\S+\s+start\s+(.+)$/', trim($v('api_on_answer')), $m)) {
                $file = $m[1];
            } elseif ($v('conference_recording') !== '') {
                $file = $v('conference_recording');
            } elseif (preg_match("~api_on_answer='?uuid_record\\s+\\S+\\s+start\\s+([^'\\],]+)~", $v('current_application_data'), $m)) {
                $file = $m[1];
            }
        }
        if ($file !== null && !str_starts_with($file, '/')) {
            $file = null;
        }
        if ((!$file || ($doc->pickup && !is_file($file))) && $base !== '' && basename($domain) === $domain && $domain !== '..') {
            $dir = $base.'/'.$domain.'/archive/'.$this->recordingArchiveDate($doc);
            foreach (array_filter([$doc->uuid, $bridge], Str::isUuid(...)) as $id) {
                foreach (['wav','mp3'] as $ext) {
                    if (is_file($dir.'/'.$id.'.'.$ext)) {
                        $file = $dir.'/'.$id.'.'.$ext;
                        $length = $v('duration');
                        break 2;
                    }
                }
            }
        }
        if (!$file || !is_file($file)) {
            return [];
        }
        return ['record_name' => basename($file), 'record_path' => dirname($file),
            'record_length' => is_numeric($length) ? $length : $v('duration')];
    }

    private function missed(CdrDocument $doc): string
    {
        $v = $doc->variable(...);
        $missed = $v('missed_call');
        if ($v('call_direction') === 'inbound' && $v('hangup_cause') === 'ORIGINATOR_CANCEL') {
            $missed = 'true';
        }
        if (((int) $v('billsec') > 0 && !CallLeg::ringGroupMissedCall($doc->xml->variables)) || $v('cc_side') === 'agent'
            || isset($doc->xml->variables->fax_success) || $v('hangup_cause') === 'LOSE_RACE'
            || ($v('hangup_cause') === 'NO_ANSWER' && $v('originating_leg_uuid') !== '')) {
            $missed = 'false';
        }
        if (str_starts_with($v('destination_number'), '*99') || $v('voicemail_answer_stamp') !== ''
            || ($v('cc_side') === 'member' && $v('cc_cause') === 'cancel')
            || ($v('originate_disposition') === 'ORIGINATOR_CANCEL' && $v('DIALSTATUS') === 'CANCEL' && $v('missed_call') === 'true')) {
            $missed = 'true';
        }
        return (int) $v('fax_success') > 0 && (int) $v('fax_document_total_pages') > 0 ? 'false' : $missed;
    }
}
