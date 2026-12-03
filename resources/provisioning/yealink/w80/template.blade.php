{{-- version: 1.0.1 --}}
@switch($flavor)
@case('mac.cfg')
#!version:1.0.0.1
@php
    // CFG values are plain text. Keep password punctuation and strip line breaks.
    $text = static fn ($value) => str_replace(["\r", "\n", "\0"], '', is_bool($value) ? (string) (int) $value : (string) $value);
    $configured = array_filter($settings, static fn ($value) => $value !== '' && $value !== null);
    $settings['yealink_codec_ilbc_enable'] ??= $settings['yealink_codec_iLBC_enable'] ?? null;
    $settings['yealink_codec_ilbc_priority'] ??= $settings['yealink_codec_iLBC_priority'] ?? null;
@endphp

################################################################
## Account registration and SIP server profiles
################################################################
@php
    // Assign one profile per distinct server configuration, in line-number order.
    $profiles = [];
    ksort($lines, SORT_NUMERIC);
@endphp
@foreach ($lines as $line)
@php
    $n = (int) $line['line_number'];
    $user = ($line['user_id'] ?? '') ?: ($line['auth_id'] ?? '');
@endphp
@continue($n < 1 || $n > 100 || $user === '')
@php
    $domain = ($line['server_address'] ?? '') ?: $domain_name;
    $profile = [
        'primary' => ($line['server_address_primary'] ?? '') ?: $domain,
        'secondary' => $line['server_address_secondary'] ?? '',
        'port' => (string) (($line['sip_port'] ?? '') ?: 5060),
        'transport' => (string) ($line['sip_transport'] ?? '0'),
        'expires' => (string) (($line['register_expires'] ?? '') ?: 3600),
        'proxy1' => $line['outbound_proxy_primary'] ?? '',
        'proxy2' => $line['outbound_proxy_secondary'] ?? '',
    ];
    $profileId = array_search($profile, $profiles, true);
    $newProfile = $profileId === false && count($profiles) < 10;
    if ($newProfile) {
        $profileId = count($profiles) + 1;
        $profiles[$profileId] = $profile;
    }
@endphp
@if ($profileId === false)
# Account {{ $n }} exceeds the W80 limit of ten distinct SIP server profiles.
account.{{ $n }}.enable = 0
@continue
@endif
@if ($newProfile)
template.{{ $profileId }}.name = FS PBX {{ $profileId }}
template.{{ $profileId }}.sip_server.1.address = {!! $text($profile['primary']) !!}
template.{{ $profileId }}.sip_server.1.port = {!! $text($profile['port']) !!}
template.{{ $profileId }}.sip_server.1.transport_type = {!! $text($profile['transport']) !!}
template.{{ $profileId }}.sip_server.1.expires = {!! $text($profile['expires']) !!}
template.{{ $profileId }}.sip_server.1.retry_counts = 3
template.{{ $profileId }}.sip_server.2.address = {!! $text($profile['secondary'] ?: '%NULL%') !!}
@if ($profile['secondary'] !== '')
template.{{ $profileId }}.sip_server.2.port = {!! $text($profile['port']) !!}
template.{{ $profileId }}.sip_server.2.transport_type = {!! $text($profile['transport']) !!}
template.{{ $profileId }}.sip_server.2.expires = {!! $text($profile['expires']) !!}
@endif
template.{{ $profileId }}.outbound.enable = {{ ($profile['proxy1'] !== '' || $profile['proxy2'] !== '') ? 1 : 0 }}
template.{{ $profileId }}.outbound.1.address = {!! $text($profile['proxy1'] ?: '%NULL%') !!}
template.{{ $profileId }}.outbound.2.address = {!! $text($profile['proxy2'] ?: '%NULL%') !!}
@if ($profile['proxy1'] !== '' || $profile['proxy2'] !== '')
template.{{ $profileId }}.outbound.1.port = {!! $text($settings['outbound_proxy_1_port'] ?? $profile['port']) !!}
template.{{ $profileId }}.outbound.2.port = {!! $text($settings['outbound_proxy_2_port'] ?? $profile['port']) !!}
template.{{ $profileId }}.outbound.fallback_interval = {!! $text($settings['yealink_outbound_proxy_fallback_interval'] ?? $settings['outbound_proxy_fallback_interval'] ?? 3600) !!}
@endif
@endif

account.{{ $n }}.enable = 1
account.{{ $n }}.label = {!! $text(($line['display_name'] ?? '') ?: $user) !!}
account.{{ $n }}.display_name = {!! $text(($line['display_name'] ?? '') ?: $user) !!}
account.{{ $n }}.user_name = {!! $text($user . '@' . $domain) !!}
account.{{ $n }}.auth_name = {!! $text(($line['auth_id'] ?? '') ?: $user) !!}
account.{{ $n }}.password = {!! $text($line['password'] ?? '') !!}
account.{{ $n }}.sip_server.template = {{ $profileId }}
account.{{ $n }}.sip_server.1.failback_mode = 0
account.{{ $n }}.sip_server.1.failback_timeout = 3600
account.{{ $n }}.sip_server.1.register_on_enable = 0
account.{{ $n }}.fallback.timeout = 10
account.{{ $n }}.nat.udp_update_enable = 3
account.{{ $n }}.nat.udp_update_time = 30
account.{{ $n }}.ptime = 20
account.{{ $n }}.unregister_on_reboot = 1
account.{{ $n }}.shared_line = {{ !empty($line['shared_line']) ? 1 : 0 }}
@isset($settings['yealink_rport'])
account.{{ $n }}.nat.rport = {!! $text($settings['yealink_rport']) !!}
@endisset
@isset($settings['yealink_dtmf_type'])
account.{{ $n }}.dtmf.type = {!! $text($settings['yealink_dtmf_type']) !!}
@endisset
@isset($settings['yealink_retransmission'])
account.{{ $n }}.100rel_enable = {!! $text($settings['yealink_retransmission']) !!}
@endisset
@isset($settings['yealink_cid_source'])
account.{{ $n }}.cid_source = {!! $text($settings['yealink_cid_source']) !!}
@endisset
@isset($settings['yealink_session_timer'])
account.{{ $n }}.session_timer.enable = {!! $text($settings['yealink_session_timer']) !!}
@endisset
@isset($settings['yealink_srtp_encryption'])
account.{{ $n }}.srtp_encryption = {!! $text($settings['yealink_srtp_encryption']) !!}
@endisset
@isset($settings['yealink_cp_source'])
account.{{ $n }}.cp_source = {!! $text($settings['yealink_cp_source']) !!}
@endisset
@if (isset($settings['nway_conference']))
@php $conference = filter_var($settings['nway_conference'], FILTER_VALIDATE_BOOLEAN); @endphp
account.{{ $n }}.conf_type = {{ $conference ? 2 : 0 }}
@if ($conference)
account.{{ $n }}.conf_uri = nway{!! $text(($line['auth_id'] ?? $user) . '@' . $domain) !!}
@endif
@endif
@if (isset($settings['voicemail_number']))
voice_mail.number.{{ $n }} = {!! $text($settings['voicemail_number']) !!}
@endif
@foreach (['g722', 'g729', 'g726_16', 'g726_24', 'g726_32', 'g726_40', 'ilbc', 'pcmu', 'pcma', 'opus'] as $codec)
@foreach (['enable', 'priority'] as $option)
@isset($settings["yealink_codec_{$codec}_{$option}"])
account.{{ $n }}.codec.{{ $codec }}.{{ $option }} = {!! $text($settings["yealink_codec_{$codec}_{$option}"]) !!}
@endisset
@endforeach
@endforeach

@endforeach

################################################################
## DECT handset identities
################################################################
@for ($n = 1; $n <= 100; $n++)
@if (!empty($settings["yealink_handset_{$n}_ipui"]))
handset.{{ $n }}.ipui = {!! $text($settings["yealink_handset_{$n}_ipui"]) !!}
@if (isset($settings["yealink_handset_{$n}_reg_enable"]))
handset.{{ $n }}.reg.enable = {!! $text($settings["yealink_handset_{$n}_reg_enable"]) !!}
@endif
@endif
@endfor

################################################################
## Network and NAT
################################################################
@isset($configured['dns_server_primary'])
static.network.primary_dns = {!! $text($configured['dns_server_primary']) !!}
@endisset
@isset($configured['dns_server_secondary'])
static.network.secondary_dns = {!! $text($configured['dns_server_secondary']) !!}
@endisset
@isset($configured['yealink_static_nat'])
static.network.static_nat.addr = {!! $text($configured['yealink_static_nat']) !!}
@endisset
@isset($configured['yealink_lldp_enable'])
static.network.lldp.enable = {!! $text($configured['yealink_lldp_enable']) !!}
@endisset
@isset($configured['yealink_lldp_packet_interval'])
static.network.lldp.packet_interval = {!! $text($configured['yealink_lldp_packet_interval']) !!}
@endisset
@isset($configured['yealink_cdp_enable'])
static.network.cdp.enable = {!! $text($configured['yealink_cdp_enable']) !!}
@endisset
@isset($configured['yealink_cdp_packet_interval'])
static.network.cdp.packet_interval = {!! $text($configured['yealink_cdp_packet_interval']) !!}
@endisset
@isset($configured['yealink_vlan_enable'])
static.network.vlan.internet_port_enable = {!! $text($configured['yealink_vlan_enable']) !!}
@endisset
@isset($configured['yealink_vlan_id'])
static.network.vlan.internet_port_vid = {!! $text($configured['yealink_vlan_id']) !!}
@endisset
@isset($configured['yealink_vlan_cos'])
static.network.vlan.internet_port_priority = {!! $text($configured['yealink_vlan_cos']) !!}
@endisset
@isset($configured['yealink_network_vpn_enable'])
static.network.vpn_enable = {!! $text($configured['yealink_network_vpn_enable']) !!}
@endisset
@isset($configured['yealink_openvpn_url'])
static.openvpn.url = {!! $text($configured['yealink_openvpn_url']) !!}
@endisset
static.network.static_dns_enable = {{ (!empty($settings['dns_server_primary']) || !empty($settings['dns_server_secondary'])) ? 1 : 0 }}
static.network.static_nat.enable = {{ !empty($settings['yealink_static_nat']) ? 1 : 0 }}
static.sip.nat_stun.port = {!! $text($settings['stun_port'] ?? 3478) !!}
@if (!empty($settings['stun_server']))
static.sip.nat_stun.enable = 1
static.sip.nat_stun.server = {!! $text($settings['stun_server']) !!}
@endif

################################################################
## Time and date
################################################################
@isset($configured['yealink_dhcp_time'])
local_time.dhcp_time = {!! $text($configured['yealink_dhcp_time']) !!}
@endisset
@isset($configured['yealink_time_zone'])
local_time.time_zone = {!! $text($configured['yealink_time_zone']) !!}
@endisset
@isset($configured['yealink_time_zone_name'])
local_time.time_zone_name = {!! $text($configured['yealink_time_zone_name']) !!}
@endisset
@isset($configured['yealink_summer_time'])
local_time.summer_time = {!! $text($configured['yealink_summer_time']) !!}
@endisset
@isset($configured['yealink_dst_type'])
local_time.dst_time_type = {!! $text($configured['yealink_dst_type']) !!}
@endisset
@isset($configured['yealink_time_zone_start_time'])
local_time.start_time = {!! $text($configured['yealink_time_zone_start_time']) !!}
@endisset
@isset($configured['yealink_time_zone_end_time'])
local_time.end_time = {!! $text($configured['yealink_time_zone_end_time']) !!}
@endisset
@isset($configured['yealink_offset_time'])
local_time.offset_time = {!! $text($configured['yealink_offset_time']) !!}
@endisset
@isset($configured['ntp_server_primary'])
local_time.ntp_server1 = {!! $text($configured['ntp_server_primary']) !!}
@endisset
@isset($configured['ntp_server_secondary'])
local_time.ntp_server2 = {!! $text($configured['ntp_server_secondary']) !!}
@endisset
@isset($configured['yealink_time_update'])
local_time.interval = {!! $text($configured['yealink_time_update']) !!}
@endisset
@isset($configured['yealink_time_format'])
local_time.time_format = {!! $text($configured['yealink_time_format']) !!}
@endisset
@isset($configured['yealink_date_format'])
local_time.date_format = {!! $text($configured['yealink_date_format']) !!}
@endisset
@isset($configured['yealink_auto_dst_url'])
auto_dst.url = {!! $text($configured['yealink_auto_dst_url']) !!}
@endisset

################################################################
## Auto provisioning
################################################################
@isset($configured['http_auth_username'])
static.auto_provision.server.username = {!! $text($configured['http_auth_username']) !!}
@endisset
@isset($configured['http_auth_password'])
static.auto_provision.server.password = {!! $text($configured['http_auth_password']) !!}
@endisset
@isset($configured['yealink_autop_repeat_minutes'])
static.auto_provision.repeat.minutes = {!! $text($configured['yealink_autop_repeat_minutes']) !!}
@endisset
@isset($configured['yealink_autop_weekly_enable'])
static.auto_provision.weekly.enable = {!! $text($configured['yealink_autop_weekly_enable']) !!}
@endisset
@isset($configured['yealink_autop_weekly_interval'])
static.auto_provision.weekly_upgrade_interval = {!! $text($configured['yealink_autop_weekly_interval']) !!}
@endisset
@isset($configured['yealink_autop_weekly_begin_time'])
static.auto_provision.weekly.begin_time = {!! $text($configured['yealink_autop_weekly_begin_time']) !!}
@endisset
@isset($configured['yealink_autop_weekly_end_time'])
static.auto_provision.weekly.end_time = {!! $text($configured['yealink_autop_weekly_end_time']) !!}
@endisset
@isset($configured['yealink_autop_weekly_dayofweek'])
static.auto_provision.weekly.dayofweek = {!! $text($configured['yealink_autop_weekly_dayofweek']) !!}
@endisset
@isset($configured['yealink_auto_provision_flexible_enable'])
static.auto_provision.flexible.enable = {!! $text($configured['yealink_auto_provision_flexible_enable']) !!}
@endisset
@isset($configured['yealink_auto_provision_flexible_interval'])
static.auto_provision.flexible.interval = {!! $text($configured['yealink_auto_provision_flexible_interval']) !!}
@endisset
@isset($configured['yealink_auto_provision_flexible_begin_time'])
static.auto_provision.flexible.begin_time = {!! $text($configured['yealink_auto_provision_flexible_begin_time']) !!}
@endisset
@isset($configured['yealink_auto_provision_flexible_end_time'])
static.auto_provision.flexible.end_time = {!! $text($configured['yealink_auto_provision_flexible_end_time']) !!}
@endisset
@if (!empty($settings['provision_base_url']))
static.auto_provision.server.url = {!! $text($settings['provision_base_url']) !!}
@endif
@if (isset($settings['yealink_auto_provision_power_on']) || isset($settings['yealink_autop_power_on']))
static.auto_provision.power_on = {!! $text($settings['yealink_auto_provision_power_on'] ?? $settings['yealink_autop_power_on']) !!}
@endif
@if (isset($settings['yealink_auto_provision_repeat_enable']) || isset($settings['yealink_autop_repeat_enable']))
static.auto_provision.repeat.enable = {!! $text($settings['yealink_auto_provision_repeat_enable'] ?? $settings['yealink_autop_repeat_enable']) !!}
@endif

################################################################
## LDAP and directory search
################################################################
@isset($configured['ldap_enable'])
ldap.enable = {!! $text($configured['ldap_enable']) !!}
@endisset
@isset($configured['ldap_name_filter'])
ldap.name_filter = {!! $text($configured['ldap_name_filter']) !!}
@endisset
@isset($configured['ldap_number_filter'])
ldap.number_filter = {!! $text($configured['ldap_number_filter']) !!}
@endisset
@isset($configured['ldap_host'])
ldap.host = {!! $text($configured['ldap_host']) !!}
@endisset
@isset($configured['ldap_port'])
ldap.port = {!! $text($configured['ldap_port']) !!}
@endisset
@isset($configured['ldap_base'])
ldap.base = {!! $text($configured['ldap_base']) !!}
@endisset
@isset($configured['ldap_user'])
ldap.user = {!! $text($configured['ldap_user']) !!}
@endisset
@isset($configured['ldap_password'])
ldap.password = {!! $text($configured['ldap_password']) !!}
@endisset
@isset($configured['ldap_max_hits'])
ldap.max_hits = {!! $text($configured['ldap_max_hits']) !!}
@endisset
@isset($configured['ldap_name_attr'])
ldap.name_attr = {!! $text($configured['ldap_name_attr']) !!}
@endisset
@isset($configured['ldap_numb_attr'])
ldap.numb_attr = {!! $text($configured['ldap_numb_attr']) !!}
@endisset
@isset($configured['ldap_display_name'])
ldap.display_name = {!! $text($configured['ldap_display_name']) !!}
@endisset
@isset($configured['ldap_version'])
ldap.version = {!! $text($configured['ldap_version']) !!}
@endisset
@isset($configured['ldap_call_in_lookup'])
ldap.call_in_lookup = {!! $text($configured['ldap_call_in_lookup']) !!}
@endisset
@isset($configured['ldap_dial_lookup'])
ldap.call_out_lookup = {!! $text($configured['ldap_dial_lookup']) !!}
@endisset
@isset($configured['ldap_sort'])
ldap.ldap_sort = {!! $text($configured['ldap_sort']) !!}
@endisset
@isset($configured['yealink_super_search_url'])
super_search.url = {!! $text($configured['yealink_super_search_url']) !!}
@endisset

################################################################
## Audio and tones
################################################################
@isset($configured['yealink_voice_vad'])
voice.vad = {!! $text($configured['yealink_voice_vad']) !!}
@endisset
@isset($configured['yealink_voice_cng'])
voice.cng = {!! $text($configured['yealink_voice_cng']) !!}
@endisset
@isset($configured['yealink_jib_adaptive'])
voice.jib.adaptive = {!! $text($configured['yealink_jib_adaptive']) !!}
@endisset
@isset($configured['yealink_jib_min'])
voice.jib.min = {!! $text($configured['yealink_jib_min']) !!}
@endisset
@isset($configured['yealink_jib_max'])
voice.jib.max = {!! $text($configured['yealink_jib_max']) !!}
@endisset
@isset($configured['yealink_jib_normal'])
voice.jib.normal = {!! $text($configured['yealink_jib_normal']) !!}
@endisset
@isset($configured['yealink_voice_tone_country'])
voice.tone.country = {!! $text($configured['yealink_voice_tone_country']) !!}
@endisset

################################################################
## Security
################################################################
@isset($configured['yealink_security_default_ssl_method'])
static.security.default_ssl_method = {!! $text($configured['yealink_security_default_ssl_method']) !!}
@endisset
@isset($configured['yealink_trust_certificates'])
static.security.trust_certificates = {!! $text($configured['yealink_trust_certificates']) !!}
@endisset
@foreach (['user', 'admin', 'var'] as $role)
@if (!empty($settings[$role . '_name']))
static.security.user_name.{{ $role }} = {!! $text($settings[$role . '_name']) !!}
@if (isset($settings[$role . '_password']))
static.security.user_password = {!! $text($settings[$role . '_name'] . ':' . $settings[$role . '_password']) !!}
@endif
@endif
@endforeach

################################################################
## Handset language
################################################################
@isset($configured['yealink_language_gui'])
lang.gui = {!! $text($configured['yealink_language_gui']) !!}
@endisset
@isset($configured['yealink_language_web'])
lang.wui = {!! $text($configured['yealink_language_web']) !!}
@endisset
@isset($configured['yealink_custom_handset_language'])
custom.handset.language = {!! $text($configured['yealink_custom_handset_language']) !!}
@endisset

################################################################
## Call settings
################################################################
@isset($configured['yealink_call_waiting'])
call_waiting.enable = {!! $text($configured['yealink_call_waiting']) !!}
@endisset
@isset($configured['yealink_call_waiting_tone'])
call_waiting.tone = {!! $text($configured['yealink_call_waiting_tone']) !!}
@endisset
@isset($configured['yealink_rfc2543_hold'])
sip.rfc2543_hold = {!! $text($configured['yealink_rfc2543_hold']) !!}
@endisset
@isset($configured['yealink_dtmf_hide'])
features.dtmf.hide = {!! $text($configured['yealink_dtmf_hide']) !!}
@endisset
@isset($configured['yealink_trust_ctrl'])
sip.trust_ctrl = {!! $text($configured['yealink_trust_ctrl']) !!}
@endisset
@isset($configured['yealink_headset_ringer'])
features.ringer_device.is_use_headset = {!! $text($configured['yealink_headset_ringer']) !!}
@endisset
@isset($configured['yealink_transfer_semi_attended'])
transfer.semi_attend_tran_enable = {!! $text($configured['yealink_transfer_semi_attended']) !!}
@endisset
@isset($configured['yealink_transfer_blind_on_hook'])
transfer.blind_tran_on_hook_enable = {!! $text($configured['yealink_transfer_blind_on_hook']) !!}
@endisset
@isset($configured['yealink_transfer_onhook'])
transfer.on_hook_trans_enable = {!! $text($configured['yealink_transfer_onhook']) !!}
@endisset
@isset($configured['yealink_emergency_number'])
phone_setting.emergency.number = {!! $text($configured['yealink_emergency_number']) !!}
@endisset
@isset($configured['yealink_missed_call_power_led_flash_enable'])
phone_setting.missed_call_power_led_flash.enable = {!! $text($configured['yealink_missed_call_power_led_flash_enable']) !!}
@endisset
@isset($configured['yealink_call_info_display_method'])
phone_setting.call_info_display_method = {!! $text($configured['yealink_call_info_display_method']) !!}
@endisset
@isset($configured['yealink_dialplan_dialnow_rule_1'])
dialplan.dialnow.rule.1 = {!! $text($configured['yealink_dialplan_dialnow_rule_1']) !!}
@endisset
@isset($configured['yealink_dialplan_dialnow_delay'])
phone_setting.dialnow_delay = {!! $text($configured['yealink_dialplan_dialnow_delay']) !!}
@endisset
@isset($configured['yealink_sip_listen_port'])
sip.listen_port = {!! $text($configured['yealink_sip_listen_port']) !!}
@endisset
@isset($configured['yealink_ringing_timeout'])
phone_setting.ringing_timeout = {!! $text($configured['yealink_ringing_timeout']) !!}
@endisset
@isset($configured['yealink_dnd_allow'])
features.dnd.allow = {!! $text($configured['yealink_dnd_allow']) !!}
@endisset
@isset($configured['yealink_fwd_allow'])
features.fwd.allow = {!! $text($configured['yealink_fwd_allow']) !!}
@endisset
@isset($configured['yealink_feature_key_sync'])
features.feature_key_sync.enable = {!! $text($configured['yealink_feature_key_sync']) !!}
@endisset
phone_setting.mail_power_led_flash_enable = 1

################################################################
## Manager and handset firmware
################################################################
@php
    // Legacy firmware settings may contain a filename relative to the configured server.
    $firmwareUrl = static function ($key) use ($settings) {
        $file = trim((string) ($settings[$key] ?? ''));
        if ($file === '' || str_contains($file, '://')) {
            return $file;
        }
        $base = rtrim($settings['yealink_firmware_url'] ?? '', '/');
        return $base === '' ? '' : $base . '/' . ltrim($file, '/');
    };
@endphp
@if ($url = ($settings['yealink_w80_firmware'] ?? '') ?: $firmwareUrl('yealink_firmware_w80'))
static.firmware.url = {!! $text($url) !!}
@endif
@if ($url = $firmwareUrl('yealink_w53h_handset_firmware_url'))
over_the_air.url.w53h = {!! $text($url) !!}
@endif
@if ($url = $firmwareUrl('yealink_w56h_handset_firmware_url'))
over_the_air.url.w56h = {!! $text($url) !!}
@endif
@if ($url = $firmwareUrl('yealink_cp930w_firmware_url'))
over_the_air.url.cp930w = {!! $text($url) !!}
@endif
@if ($url = $firmwareUrl('yealink_cp935w_firmware_url'))
over_the_air.url.cp935w = {!! $text($url) !!}
@endif
@if ($url = $firmwareUrl('yealink_t41s_dd10k_firmware_url'))
over_the_air.url.t41s_dd10k = {!! $text($url) !!}
@endif
@if ($url = $firmwareUrl('yealink_w59r_handset_firmware_url'))
over_the_air.url.w59r = {!! $text($url) !!}
@endif
@if ($url = $firmwareUrl('yealink_w57r_handset_firmware_url'))
over_the_air.url.w57r = {!! $text($url) !!}
@endif
@if ($url = $firmwareUrl('yealink_w73h_handset_firmware_url'))
over_the_air.url.w73h = {!! $text($url) !!}
@endif
@if ($url = $firmwareUrl('yealink_w78h_handset_firmware_url'))
over_the_air.url.w78h = {!! $text($url) !!}
@endif
over_the_air.base_trigger = 1
over_the_air.handset_tip = 1
@if (isset($settings['yealink_over_the_air_mode']))
over_the_air.mode = {!! $text($settings['yealink_over_the_air_mode']) !!}
@endif

################################################################
## Remote phonebook
################################################################
@if (!empty($phonebooks))
features.remote_phonebook.enable = 1
@foreach ($phonebooks as $book)
remote_phonebook.data.{{ (int) $book['slot'] }}.name = {!! $text($book['name']) !!}
remote_phonebook.data.{{ (int) $book['slot'] }}.url = {!! $text($book['url']) !!}
@endforeach
@else
@if (isset($settings['yealink_remote_phonebook_enable']))
features.remote_phonebook.enable = {!! $text($settings['yealink_remote_phonebook_enable']) !!}
@endif
@if (!empty($settings['yealink_remote_phonebook_1_url']))
remote_phonebook.data.1.name = {!! $text($settings['yealink_remote_phonebook_1_name'] ?? '') !!}
remote_phonebook.data.1.url = {!! $text($settings['yealink_remote_phonebook_1_url']) !!}
@endif
@endif
@break
@endswitch
