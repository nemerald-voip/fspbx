<?php
/*
    FusionPBX
    Version: MPL 1.1

    The contents of this file are subject to the Mozilla Public License Version
    1.1 (the "License"); you may not use this file except in compliance with
    the License. You may obtain a copy of the License at
    http://www.mozilla.org/MPL/

    Software distributed under the License is distributed on an "AS IS" basis,
    WITHOUT WARRANTY OF ANY KIND, either express or implied. See the License
    for the specific language governing rights and limitations under the
    License.

    The Original Code is FusionPBX

    The Initial Developer of the Original Code is
    Mark J Crane <markjcrane@fusionpbx.com>
    Copyright (C) 2014-2018
    All Rights Reserved.

    Contributor(s):
    Mark J Crane <markjcrane@fusionpbx.com>
    Luis Daniel Lucio Quiroz <dlucio@okay.com.mx>
*/

namespace App\Services\Provisioning\Legacy;

use App\Models\Devices;
use Illuminate\Support\Facades\DB;

/** Build the indexed and flat aliases used by the deployed Smarty templates. */
class LineVariables
{
    private const CATEGORIES = ['line', 'memory', 'expansion', 'programmable'];

    public function build(Devices $device, array $settings): array
    {
        $vendor = strtolower((string) $device->device_vendor);
        $lines = DB::table('v_device_lines')->where('device_uuid', $device->device_uuid)
            ->where(fn ($q) => $q->where('domain_uuid', $device->domain_uuid)->orWhereNull('domain_uuid'))
            ->where(fn ($q) => $q->whereIn('enabled', ['true', ''])->orWhereNull('enabled'))
            ->get()->keyBy('line_number')->map(fn ($row) => (array) $row)->all();
        $lines = fspbx_resolve_line_display_names($lines, $device->domain_uuid, $settings['line_display_name_format'] ?? null);

        $keys = [];
        $format = $settings['blf_label_format'] ?? null;
        $user = $lines[1]['user_id'] ?? null;
        if ($device->device_profile_uuid) {
            $this->profileKeys($device, $vendor, $user, $format, $keys, $lines);
        }

        // Keep the same helpers as standalone installations, including template
        // overrides, blank slots, vendor codes and per-device precedence.
        fspbx_reapply_legacy_device_keys_override($keys, $device->device_uuid, $vendor, $device->domain_uuid, $lines, $format);
        if ($vendor === 'polycom') {
            foreach ($keys['line'] ?? [] as $key) {
                if ($key['device_key_type'] === 'line' && isset($lines[$key['device_key_line']])) {
                    $lines[$key['device_key_line']]['line_keys'] = $key['device_key_value'];
                }
            }
        }
        $newKeys = DB::table('device_keys')->where('device_uuid', $device->device_uuid)
            ->whereRaw('(key_value != ? or key_value is null)', [$user])
            ->orderBy('key_index')->get()->map(fn ($row) => (array) $row)->all();
        fspbx_apply_new_keys_override($keys, $newKeys, $device->device_uuid, $vendor, $lines, $device->domain_uuid, $format);

        $vars = [];
        $fields = ['server_address', 'outbound_proxy', 'outbound_proxy_primary', 'outbound_proxy_secondary',
            'display_name', 'auth_id', 'user_id', 'user_password', 'sip_transport', 'sip_port', 'register_expires', 'shared_line'];
        foreach ($lines as $number => $row) {
            if (! isset($row['line_number'])) {
                unset($lines[$number]);
                continue;
            }
            $line = $row;
            $expires = $row['register_expires'] ?: '120';
            $line['register_expires'] = $vendor === 'grandstream' ? round($expires / 60) : $expires;
            $line['sip_transport'] = strtolower($row['sip_transport'] ?: 'tcp');
            $line['sip_port'] = $row['sip_port'] ?: ($number == 1 || $number === '' ? '5060' : '506'.($number + 1));
            $line['outbound_proxy'] = $row['outbound_proxy_primary'];
            $line['server'][1]['address'] = $row['server_address_primary'];
            $line['server'][2]['address'] = $row['server_address_secondary'];
            $line['user_password'] = $row['password'];
            $lines[$number] = $line;
            foreach ($fields as $field) {
                $vars[$field.'_'.$number] = $line[$field] ?? null;
                if ($number == 1 && ! in_array($field, ['user_password', 'user_id'], true)) {
                    $vars[$field] = $line[$field] ?? null;
                }
            }
        }
        $vars['lines'] = $vars['account'] = $vars['user'] = $lines;
        $replace = ['${domain_name}' => $device->domain_name];
        foreach (['user_id', 'auth_id', 'extension', 'register_expires', 'sip_transport', 'sip_port', 'server_address',
            'outbound_proxy', 'outbound_proxy_primary', 'outbound_proxy_secondary', 'display_name'] as $field) {
            $replace['${'.$field.'}'] = (string) ($lines[1][$field] ?? '');
        }

        // Removing a self-referencing BLF leaves gaps. Old templates expect
        // each category to start at 1, plus a flat numeric index for old models.
        $keys = array_filter($keys, fn ($key) => ! is_numeric($key), ARRAY_FILTER_USE_KEY);
        foreach (self::CATEGORIES as $category) {
            if (empty($keys[$category])) {
                continue;
            }
            ksort($keys[$category]);
            $sorted = $keys[$category];
            $keys[$category] = [];
            $id = 0;
            foreach ($sorted as $row) {
                $row['device_key_id'] = ++$id;
                foreach (['value', 'extension', 'label', 'icon'] as $field) {
                    $key = 'device_key_'.$field;
                    if (isset($row[$key])) {
                        $row[$key] = strtr($row[$key], $replace);
                    }
                }
                $keys[$category][$id] = $keys[$id] = $row;
                if ($vendor === 'grandstream') {
                    $row['device_key_type'] = $this->grandstreamType($category, (string) $row['device_key_type']);
                }
                foreach (['id', 'type', 'line', 'value', 'extension', 'label', 'icon'] as $field) {
                    $vars[$category.'_key_'.$field.'_'.$id] = $row['device_key_'.$field] ?? '';
                }
            }
        }
        if ($keys) {
            $vars['keys'] = $keys;
        }

        return $vars;
    }

    private function profileKeys(Devices $device, string $vendor, ?string $user, ?string $format, array &$keys, array &$lines): void
    {
        $fields = ['id', 'category', 'vendor', 'type', 'subtype', 'line', 'value', 'extension', 'protected', 'label', 'icon'];
        $vendors = $vendor === 'escene' ? ['escene', 'escene programmable'] : [$vendor];
        $rows = DB::table('v_device_profile_keys')
            ->where('device_profile_uuid', $device->device_profile_uuid)
            ->where(fn ($q) => $q->where('domain_uuid', $device->domain_uuid)->orWhereNull('domain_uuid'))
            ->whereRaw('(profile_key_value != ? or profile_key_value is null)', [$user])
            ->where(fn ($q) => $q->whereIn(DB::raw('lower(profile_key_vendor)'), $vendors)->orWhereNull('profile_key_vendor'))
            ->orderBy('profile_key_vendor')->orderBy('profile_key_id')
            ->get(array_map(fn ($field) => "profile_key_{$field} as device_key_{$field}", $fields))
            ->map(fn ($row) => (array) $row)->all();

        $labels = fspbx_prefetch_blf_labels($device->domain_uuid, $rows, $format);
        foreach ($rows as $row) {
            $line = $row['device_key_line'];
            if (empty($row['device_key_label']) && isset($labels[$row['device_key_value']])) {
                $row['device_key_label'] = $labels[$row['device_key_value']];
            }
            $keys[$row['device_key_category']][$row['device_key_id']] = $row;
            $lines[$line]['device_key_owner'] = 'profile';
            if ($row['device_key_vendor'] === 'polycom' && $row['device_key_type'] === 'line') {
                $lines[$line]['line_keys'] = $row['device_key_value'];
            }
        }
    }

    private function grandstreamType(string $category, string $type): string
    {
        $codes = match ($category) {
            'line' => ['line' => 0, 'shared line' => 1, 'speed dial' => 10, 'blf' => 11, 'presence watcher' => 12,
                'eventlist blf' => 13, 'speed dial active' => 14, 'dial dtmf' => 15, 'voicemail' => 16, 'call return' => 17,
                'transfer' => 18, 'call park' => 19, 'monitored call park' => 26, 'intercom' => 20, 'ldap search' => 21, 'phonebook' => 30],
            'memory', 'expansion' => ['speed dial' => 0, 'blf' => 1, 'presence watcher' => 2, 'eventlist blf' => 3,
                'speed dial active' => 4, 'dial dtmf' => 5, 'voicemail' => 6, 'call return' => 7, 'transfer' => 8,
                'call park' => 9, 'monitored call park' => 16, 'intercom' => 10, 'ldap search' => 11],
            default => [],
        };

        return (string) ($codes[$type] ?? $type);
    }
}
