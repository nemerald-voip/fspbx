<?php

namespace Tests\Unit;

use App\Services\Cdr\CdrDiagnostics;
use App\Services\Cdr\CdrDocument;
use PHPUnit\Framework\TestCase;

class CdrDiagnosticsTest extends TestCase
{
    private const LEG = '73ceb3ef-5a74-4e6e-a2c6-6ba9783de5f2';
    private const PEER = '9b169b38-fd05-429e-b531-636b69db807b';

    private function encode(string $vars = '', string $rest = ''): string
    {
        $xml = '<cdr switchname="lab-1" core-uuid="'.self::PEER.'"><variables><uuid>'.self::LEG.'</uuid>'
            .'<start_uepoch>1700000000000000</start_uepoch>'.$vars.'</variables>'.$rest.'</cdr>';
        return CdrDiagnostics::encode(new CdrDocument($xml));
    }

    public function test_all_58_candidate_fields_round_trip_with_native_types(): void
    {
        $facts = [
            'last_bridge_hangup_cause' => 'RECOVERY_ON_TIMER_EXPIRE', 'last_bridge_proto_specific_hangup_cause' => 'sip:408',
            'proto_specific_hangup_cause' => 'sip:200', 'sip_term_status' => 200, 'sip_term_cause' => 16,
            'rtp_audio_in_packet_count' => 0, 'rtp_audio_out_packet_count' => 5000000000,
            'rtp_audio_in_skip_packet_count' => 1, 'rtp_audio_out_skip_packet_count' => 0,
            'rtp_audio_in_jitter_packet_count' => 0, 'rtp_audio_in_jitter_min_variance' => 0.5,
            'rtp_audio_in_jitter_max_variance' => 12.25, 'rtp_audio_in_jitter_loss_rate' => 0.01,
            'rtp_audio_in_jitter_burst_rate' => 0.05, 'media_timeout' => 1800000, 'media_hold_timeout' => 3600000,
            'media_timeout_audio' => 0, 'media_hold_timeout_audio' => 7200000, 'sip_invite_failure_status' => 486,
            'sofia_profile_name' => 'internal', 'sip_gateway_name' => self::PEER, 'sip_via_protocol' => 'tls',
            'sip_nat_detected' => true, 'sip_network_port' => 5061, 'call_uuid' => self::PEER,
            'originate_disposition' => 'SUCCESS', 'originate_failed_cause' => 'USER_BUSY',
            'endpoint_disposition' => 'CODEC NEGOTIATION ERROR', 'bridge_hangup_cause' => 'NORMAL_CLEARING',
            'transfer_disposition' => 'recv_replace', 'call_completed_elsewhere' => false,
            'remote_audio_ip' => '2001:db8::1', 'remote_audio_ip_reported' => '192.0.2.10',
            'remote_audio_port' => 32000, 'remote_audio_port_reported' => 32002, 'remote_media_port' => 32004,
            'local_media_port' => 65535, 'rtp_auto_adjust_audio' => true, 'audio_media_flow' => 'sendrecv',
            'remote_audio_media_flow' => 'recvonly', 'rtp_audio_in_media_packet_count' => 0,
            'rtp_audio_out_media_packet_count' => 30, 'rtp_audio_in_flaw_total' => 3,
            'rtp_secure_audio_confirmed' => true, 'rtp_secure_media_negotiated' => 'AES_CM_128_HMAC_SHA1_80',
            'dtmf_type' => 'rfc2833', 'rtp_audio_in_dtmf_packet_count' => 3, 'rtp_audio_out_dtmf_packet_count' => 0,
            'read_result' => 'timeout', 'record_completion_cause' => 'empty-file', 'record_ms' => 0, 'record_file_size' => 0,
        ];
        $vars = '';
        foreach ($facts as $name => $value) {
            $vars .= '<'.$name.'>'.rawurlencode(is_bool($value) ? (string) (int) $value : (string) $value).'</'.$name.'>';
        }
        $vars .= '<DIALSTATUS>ANSWER</DIALSTATUS><RECORD_DISCARDED>true</RECORD_DISCARDED>'
            .'<sip_reason>Q.850%3Bcause%3D17%3Btext%3Dprivate</sip_reason>';
        $facts += ['dialstatus' => 'ANSWER', 'record_discarded' => true, 'switchname' => 'lab-1',
            'core_uuid' => self::PEER, 'reason_protocol' => 'Q.850', 'reason_cause' => 17];
        $this->assertCount(58, $facts);
        $stored = $this->encode($vars);
        $this->assertStringNotContainsString('private', $stored);
        $this->assertLessThan(1024, strlen($stored));
        $expanded = CdrDiagnostics::expand($stored);
        foreach ($facts as $name => $value) {
            $this->assertSame($value, $expanded[$name] ?? null, $name);
        }
    }

    public function test_a_persisted_v1_record_remains_readable_independently_of_the_encoder(): void
    {
        $data = CdrDiagnostics::expand('{"v":1,"sip":[200,16,486],"bridge":[-1,-6,"sip:408"],'
            .'"in":[2,0,0,2,1],"out":[45,43],"record":[0,0,"empty-file",true],'
            .'"events":{"apps":[[-20,0],[-21,700]],"attempts":[["'.self::PEER.'",-3]]}}');
        $this->assertSame(486, $data['sip_invite_failure_status']);
        $this->assertSame('NORMAL_CLEARING', $data['bridge_hangup_cause']);
        $this->assertSame('RECOVERY_ON_TIMER_EXPIRE', $data['last_bridge_hangup_cause']);
        $this->assertSame(0, $data['rtp_audio_in_media_packet_count']);
        $this->assertSame(43, $data['rtp_audio_out_media_packet_count']);
        $this->assertTrue($data['record_discarded']);
        $this->assertSame(['bridge', 'transfer'], array_column($data['events']['apps'], 'application'));
        $this->assertSame('USER_BUSY', $data['events']['attempts'][0]['cause']);
    }

    public function test_malformed_or_absent_is_unknown_and_nested_fallback_is_directional(): void
    {
        $data = CdrDiagnostics::expand($this->encode('<rtp_audio_in_packet_count>NaN</rtp_audio_in_packet_count>'
            .'<rtp_audio_out_media_packet_count>0</rtp_audio_out_media_packet_count>'
            .'<rtp_audio_in_flaw_total>9223372036854775808</rtp_audio_in_flaw_total>'
            .'<media_timeout>-1</media_timeout><media_hold_timeout/><remote_media_port>65536</remote_media_port>'
            .'<rtp_audio_in_jitter_loss_rate>1e999</rtp_audio_in_jitter_loss_rate>'
            .'<sip_term_status>404</sip_term_status><sip_term_status>200</sip_term_status>'
            .'<sip_reason>Unrecognized%20private</sip_reason><call_uuid>'.self::LEG.'</call_uuid>',
            '<call-stats><audio><inbound><packet_count>0</packet_count></inbound>'
            .'<outbound><packet_count>900</packet_count><media_packet_count>55</media_packet_count></outbound></audio></call-stats>'));
        $this->assertSame(0, $data['rtp_audio_in_packet_count']);
        $this->assertSame(900, $data['rtp_audio_out_packet_count']);
        $this->assertSame(0, $data['rtp_audio_out_media_packet_count']);
        $this->assertSame(['rtp_audio_out_media_packet_count'], $data['rtp_conflicts']);
        $this->assertSame(6, $data['invalid_values']);
        $this->assertTrue($data['reason_unparsed']);
        foreach (['media_timeout', 'media_hold_timeout', 'rtp_audio_in_flaw_total', 'remote_media_port',
            'rtp_audio_in_jitter_loss_rate', 'sip_term_status', 'reason_cause', 'call_uuid'] as $field) {
            $this->assertArrayNotHasKey($field, $data);
        }
    }

    public function test_preserves_ordered_retries_holds_quality_and_feature_outcomes_without_sensitive_payloads(): void
    {
        $peer = self::PEER;
        $leg = self::LEG;
        $stored = $this->encode(<<<XML
            <originate_causes>$peer%3BNONE</originate_causes><originate_causes>$peer%3BUSER_BUSY</originate_causes>
            <transfer_history>1700000001:$leg:att_xfer:private@customer</transfer_history>
            <sip_h_identity>private</sip_h_identity><sip_Privacy>private</sip_Privacy><sip_h_Diversion>private</sip_h_Diversion>
            <cc_exit_key>private</cc_exit_key><cc_last_agent_tier_level>0</cc_last_agent_tier_level>
            <cc_callback_phase>review_1</cc_callback_phase><cc_callback_cdr_bridged>0</cc_callback_cdr_bridged>
            <fax_success>0</fax_success><fax_t38_status>refused</fax_t38_status><fax_bad_rows>2</fax_bad_rows>
            <outbound_fax_attempt_uuid>$peer</outbound_fax_attempt_uuid><dynamic_route_uuid>$peer</dynamic_route_uuid>
            <conference_moderator>false</conference_moderator><ivr_menu_status>success</ivr_menu_status>
            <sip_auth_password>private</sip_auth_password><sip_h_X-Trace>private</sip_h_X-Trace>
            <digits_dialed>private</digits_dialed><rtp_secure_media_negotiated>private</rtp_secure_media_negotiated>
            <rtp_local_sdp_str>private</rtp_local_sdp_str><record_path>private</record_path>
            XML, <<<XML
            <app_log>
                <application app_name="playback" app_data="private" app_stamp="1700000000000000"/>
                <application app_name="bridge" app_data="private" app_stamp="1700000000123000"/>
                <application app_name="respond" app_data="486%20private" app_stamp="1700000001123000"/>
                <application app_name="rxfax" app_data="private" app_stamp="1700000002123000"/>
                <application app_name="private" app_data="private"/>
            </app_log>
            <hold-record><hold on="1700000000100000" off="1700000000300000" bridged-to="$peer"/></hold-record>
            <call-stats><audio><error-log>
              <error-period><start>1700000000200000</start><duration-msec>0</duration-msec></error-period>
              <error-period><start>1700000000100000</start><duration-msec>15</duration-msec></error-period>
            </error-log></audio></call-stats>
            XML);
        $this->assertStringNotContainsString('private', $stored);
        $data = CdrDiagnostics::expand($stored);
        $this->assertFalse($data['fax_success']);
        $this->assertSame(2, $data['fax_bad_rows']);
        $this->assertSame('refused', $data['fax_t38_status']);
        $this->assertSame('success', $data['ivr_menu_status']);
        $this->assertTrue($data['cc_exit_key']);
        $this->assertTrue($data['sip_h_Identity']);
        $this->assertSame(0, $data['cc_last_agent_tier_level']);
        $this->assertFalse($data['cc_callback_cdr_bridged']);
        $this->assertFalse($data['conference_moderator']);
        $this->assertSame($peer, $data['dynamic_route_uuid']);
        $events = $data['events'];
        $this->assertSame([$peer, $peer], array_column($events['attempts'], 'peer_uuid'));
        $this->assertSame([null, 'USER_BUSY'], array_column($events['attempts'], 'cause'));
        $this->assertSame('att_xfer', $events['transfers'][0]['type']);
        $this->assertSame(['bridge', 'respond', 'rxfax'], array_column($events['apps'], 'application'));
        $this->assertSame(123, $events['apps'][0]['offset_ms']);
        $this->assertSame(486, $events['apps'][1]['response_code']);
        $this->assertSame(0, $events['first_playback_ms']);
        $this->assertSame(['on_ms' => 100, 'off_ms' => 300, 'peer_uuid' => $peer], $events['holds'][0]);
        $this->assertSame(['count' => 2, 'longest_ms' => 15, 'last_start_ms' => 200], $events['rtp_errors']);
    }

    public function test_retains_switch_specific_modes_and_never_substitutes_dial_timers_for_media_timers(): void
    {
        $facts = CdrDiagnostics::expand($this->encode(
            '<endpoint_disposition>EARLY%20MEDIA</endpoint_disposition><audio_media_flow>disabled</audio_media_flow>'
            .'<cc_callback_cdr_bridged>'.self::PEER.'</cc_callback_cdr_bridged><fax_document_total_pages>-1</fax_document_total_pages>'
            .'<originate_timeout>45</originate_timeout><leg_timeout>0</leg_timeout><rtp_use_codec_ptime>20</rtp_use_codec_ptime>',
            '<call-stats><audio><inbound><mean_interval>22.3</mean_interval><quality_percentage>99.7</quality_percentage></inbound>'
            .'<outbound><rtcp_packet_count>0</rtcp_packet_count></outbound></audio></call-stats>'
        ));
        $this->assertSame('EARLY MEDIA', $facts['endpoint_disposition']);
        $this->assertSame('disabled', $facts['audio_media_flow']);
        $this->assertSame(self::PEER, $facts['cc_callback_cdr_bridged']);
        $this->assertArrayNotHasKey('fax_document_total_pages', $facts);
        $this->assertArrayNotHasKey('media_timeout', $facts);
        $this->assertSame(45, $facts['originate_timeout']);
        $this->assertSame(0, $facts['leg_timeout']);
        $this->assertSame(0, $facts['rtp_audio_rtcp_packet_count']);
        $this->assertSame(20, $facts['rtp_use_codec_ptime']);
        $this->assertSame(22.3, $facts['rtp_audio_in_mean_interval']);
        $this->assertSame(99.7, $facts['rtp_audio_in_quality_percentage']);
        $this->assertArrayNotHasKey('invalid_values', $facts);
    }

    public function test_long_histories_are_bounded_and_explicitly_truncated(): void
    {
        $actions = '';
        for ($i = 0; $i < 100; $i++) {
            $actions .= '<application app_name="bridge" app_stamp="'.(1700000000000000 + $i * 1000).'"/>';
        }
        $rest = '<app_log>'.$actions.'</app_log>';
        $events = CdrDiagnostics::expand($this->encode('', $rest))['events'];
        $this->assertSame([...range(0, 7), ...range(92, 99)], array_column($events['apps'], 'offset_ms'));
        $this->assertTrue($events['truncated']);
        $this->assertSame(100, $events['totals']['apps']);

        $vars = str_repeat('<originate_causes>'.self::PEER.';'.str_repeat('A', 63).'</originate_causes>'
            .'<transfer_history>1700000000:'.self::PEER.':uuid_br:'.self::LEG.'</transfer_history>', 300);
        $rest .= '<hold-record>'.str_repeat('<hold on="1700000000000000" off="0" bridged-to="'.self::LEG.'"/>', 300).'</hold-record>';
        $stored = $this->encode($vars, $rest);
        $this->assertLessThanOrEqual(4096, strlen($stored));
        $events = CdrDiagnostics::expand($stored)['events'];
        $this->assertSame(300, $events['totals']['attempts']);
        $this->assertLessThan(16, count($events['attempts']));
        $this->assertSame(300, $events['totals']['transfers']);
        $this->assertNull($events['holds'][0]['off_ms']);
        $this->assertTrue(CdrDiagnostics::expand($this->encode())['events']['app_log_missing']);
        $ignored = CdrDiagnostics::expand($this->encode('', '<app_log><application app_name="set"/></app_log>'));
        $this->assertSame([], $ignored['events']);
    }
}
