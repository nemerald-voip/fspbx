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

class ContactVariables
{
    public function build(Devices $device, array $settings, bool $restricted): array
    {
        $contacts = [];
        $domain = $device->domain_uuid;
        $user = $device->device_user_uuid;
        foreach ($restricted ? ['groups', 'users'] : ['all'] as $scope) {
            if ($restricted && (! $user || ($settings['contact_'.$scope] ?? null) !== 'true')) {
                continue;
            }

            $query = DB::table('v_contacts as c')
                ->join('v_contact_phones as p', 'c.contact_uuid', '=', 'p.contact_uuid')
                ->where('c.domain_uuid', $domain)->where('p.phone_type_voice', '1')
                ->where(fn ($q) => $q->where('p.domain_uuid', $domain)->orWhereNull('p.domain_uuid'));
            if ($scope === 'groups') {
                $query->whereIn('c.contact_uuid', DB::table('v_contact_groups')->select('contact_uuid')
                    ->whereIn('group_uuid', DB::table('v_user_groups')->select('group_uuid')
                        ->where('user_uuid', $user)->where('domain_uuid', $domain)));
            } elseif ($scope === 'users') {
                $query->whereIn('c.contact_uuid', DB::table('v_contact_users')->select('contact_uuid')
                    ->where('user_uuid', $user)->where('domain_uuid', $domain));
            }

            $rows = $query->get(['c.contact_uuid', 'c.contact_type', 'c.contact_category', 'c.contact_organization',
                'c.contact_name_given', 'c.contact_name_family', 'p.phone_label', 'p.phone_number', 'p.phone_extension', 'p.phone_primary']);
            foreach ($rows as $index => $row) {
                $label = strtolower((string) $row->phone_label);
                $contacts[] = [
                    'category' => $scope === 'all' ? 'groups' : $scope,
                    'contact_uuid' => $row->contact_uuid,
                    'contact_type' => $row->contact_type,
                    'contact_category' => $row->contact_category,
                    'contact_organization' => $row->contact_organization,
                    'contact_name_given' => $row->contact_name_given,
                    'contact_name_family' => $row->contact_name_family,
                    'phone_label' => $label,
                    'phone_number' => $row->phone_number,
                    'phone_extension' => $row->phone_extension,
                    'phone_number_'.$label => $row->phone_number,
                    'numbers' => [$index => [
                        'line_number' => null,
                        'phone_label' => $label,
                        'phone_number' => $row->phone_number,
                        'phone_extension' => $row->phone_extension,
                        'phone_primary' => $row->phone_primary,
                    ]],
                ];
            }
        }

        if (($settings['contact_extensions'] ?? null) === 'true') {
            $extensions = DB::table('v_extensions')->where('domain_uuid', $domain)
                ->where('enabled', 'true')->where('directory_visible', 'true')
                ->orderBy('number_alias')->orderBy('extension')
                ->get(['extension_uuid', 'directory_first_name', 'directory_last_name', 'effective_caller_id_name',
                    'number_alias', 'extension', 'call_group']);

            foreach ($extensions as $row) {
                $name = explode(' ', (string) $row->effective_caller_id_name, 2);
                $contacts[$row->extension_uuid] = [
                    'category' => 'extensions',
                    'contact_uuid' => $row->extension_uuid,
                    'contact_category' => 'extensions',
                    'contact_name_given' => $row->directory_first_name ?: $name[0],
                    'contact_name_family' => $row->directory_first_name ? $row->directory_last_name : trim($name[1] ?? ''),
                    'phone_extension' => is_numeric($row->extension) ? $row->extension : $row->number_alias,
                    'call_group' => $row->call_group,
                ];
            }
        }

        return $contacts;
    }
}
