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
use App\Services\LegacyProvisionTemplateService;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class SmartyProvisioner
{
    private const DEFAULT_FILES = ['{$address}', '{$address}.xml', '{$mac}', '{$mac}.xml', '{$mac}.cfg'];

    public function __construct(
        private LegacyProvisionTemplateService $templates,
        private LineVariables $lines,
        private ContactVariables $contacts,
    ) {}

    /** @return array{string, string}|null Selected filename and rendered bytes. */
    public function render(Devices $device, array $settings, ProvisioningTarget $target): ?array
    {
        $template = (string) $device->device_template;
        if ($template === '' || str_contains($template, '..') || str_starts_with($template, '/')) {
            return null;
        }

        $domain = $device->domain_uuid;
        $name = $device->domain_name;
        if ($device->device_uuid_alternate) {
            $alternate = Devices::query()->where('domain_uuid', $domain)->where('device_enabled', 'true')
                ->find($device->device_uuid_alternate);
            if (! $alternate) {
                return null;
            }
            $alternate->domain_name = $name;
            $alternate->device_vendor = $device->device_vendor;
            $alternate->device_location = strtolower((string) $alternate->device_location);
            $device = $alternate;
        }

        $vars = $this->settings($device, $settings, $target->mac);
        $root = realpath(($vars['template_dir'] ?? '') ?: $this->templates->root());
        if (! $root) {
            return null;
        }
        if (is_dir($root.'/'.$name)) {
            $template = $name.'/'.$template;
        }
        $directory = realpath($root.'/'.$template);
        if (! $directory) {
            return null;
        }
        if (! str_starts_with($directory, $root.'/')) {
            // provisioning:link-templates links selected vendor/model folders into the catalog.
            $shipped = realpath(resource_path('provisioning'));
            if (! $shipped || $directory !== $shipped.'/'.$template) {
                return null;
            }
        }

        $file = null;
        foreach ($target->file === '' ? self::DEFAULT_FILES : [$target->file] as $candidate) {
            if (str_ends_with(strtolower($candidate), '.php')) {
                continue;
            }
            $path = realpath($directory.'/'.$candidate);
            if ($path && is_file($path) && str_starts_with($path, $directory.'/')) {
                $file = $candidate;
                break;
            }
        }
        if ($file === null) {
            return null;
        }

        $other = $this->relatedSettings($domain);
        $this->timeSettings($vars, $other['domain.time_zone'] ?? null);
        $vars += $this->lines->build($device, $vars);
        $contacts = $this->contacts->build($device, $settings, ($other['contact.permissions'] ?? '') === 'true');
        if ($contacts) {
            $vars['contacts'] = $contacts;
        }

        $upper = in_array(strtolower((string) $device->device_vendor), ['algo', 'aastra', 'cisco', 'mitel', 'gigaset'], true);
        $address = $upper ? strtoupper($target->mac) : $target->mac;
        $vars += [
            'device_address' => $address, 'address' => $address, 'mac' => $address,
            'time' => date(($settings['version_format'] ?? '') ?: 'dmyHi'),
            'label' => $device->device_label, 'device_label' => $device->device_label,
            'firmware_version' => $device->device_firmware_version, 'domain_name' => $name,
            'project_path' => '', 'server1_address' => '', 'proxy1_address' => '',
            'user_id' => '', 'password' => '', 'template' => $template, 'location' => $device->device_location,
            'device_location' => $device->device_location, 'microtime' => microtime(true),
        ];
        if ($device->device_user_uuid) {
            $contact = DB::table('v_users')->where('domain_uuid', $domain)
                ->where('user_uuid', $device->device_user_uuid)->value('contact_uuid');
            $vars['ldap_username'] = 'uid='.$contact.','.($settings['grandstream_ldap_user_base'] ?? '');
            $vars['ldap_password'] = md5($device->device_user_uuid);
        }

        $cache = storage_path('framework/provision');
        File::ensureDirectoryExists($cache, 0750);
        $smarty = new \Smarty();
        $smarty->setTemplateDir($directory.'/');
        $smarty->setCompileDir($cache);
        $smarty->setCacheDir($cache);
        // Preserve both modifiers supplied by the old public Smarty package.
        $smarty->registerPlugin('modifier', 'in_array', 'in_array');
        $smarty->registerPlugin('modifier', 'md5', 'md5');
        if (in_array($device->device_template, ['panasonic/utg200b', 'panasonic/utg300b'], true)) {
            // Shipped UTG files leave the phone's User-Agent placeholders
            // unescaped. Older copies must work without editing the template.
            $smarty->registerFilter('pre', static fn (string $source) => str_replace(
                '>Panasonic_{MODEL}/{fwver} ({mac})</HTTP_USER_AGENT>',
                '>{literal}Panasonic_{MODEL}/{fwver} ({mac}){/literal}</HTTP_USER_AGENT>',
                $source
            ));
        }
        // Legacy models reference optional settings and unpopulated line slots.
        $smarty->setErrorReporting(E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED);
        $smarty->assign($vars);

        return [$file, $smarty->fetch($file)];
    }

    private function settings(Devices $device, array $settings, string $mac): array
    {
        $replace = ['${domain_name}' => $device->domain_name, '${mac_address}' => $mac, '${device_address}' => $mac];
        foreach ($settings as $key => $value) {
            $settings[$key] = str_replace(array_keys($replace), array_values($replace), $value ?? '');
        }
        if (is_array($settings['http_auth_password'] ?? null)) {
            $settings['http_auth_password'] = $settings['http_auth_password'][0] ?? '';
        }

        if ($device->device_profile_uuid) {
            $profile = DB::table('v_device_profile_settings')
                ->where('device_profile_uuid', $device->device_profile_uuid)
                ->where(fn ($q) => $q->where('domain_uuid', $device->domain_uuid)->orWhereNull('domain_uuid'))
                ->where('profile_setting_enabled', 'true')->pluck('profile_setting_value', 'profile_setting_name');
            $settings = array_replace($settings, $profile->all());
        }
        $local = DB::table('v_device_settings')->where('device_uuid', $device->device_uuid)
            ->where(fn ($q) => $q->where('domain_uuid', $device->domain_uuid)->orWhereNull('domain_uuid'))
            ->where('device_setting_enabled', 'true')->pluck('device_setting_value', 'device_setting_subcategory');

        return array_replace($settings, $local->all());
    }

    private function relatedSettings(string $domain): array
    {
        $settings = [];
        foreach (['default_setting', 'domain_setting'] as $prefix) {
            $rows = DB::table('v_'.$prefix.'s')->where($prefix.'_enabled', 'true')
                ->when($prefix === 'domain_setting', fn ($q) => $q->where('domain_uuid', $domain))
                ->whereIn($prefix.'_category', ['domain', 'contact'])
                ->whereIn($prefix.'_subcategory', ['time_zone', 'permissions'])
                ->orderBy($prefix.'_order')
                ->get([$prefix.'_category as category', $prefix.'_subcategory as subcategory', $prefix.'_value as value']);
            foreach ($rows as $row) {
                $settings[$row->category.'.'.$row->subcategory] = $row->value;
            }
        }

        return $settings;
    }

    private function timeSettings(array &$vars, ?string $zone): void
    {
        if ($zone && ! isset($vars['time_zone_offset'])) {
            $offset = (new DateTimeZone($zone))->getOffset(now()) / 3600;
            $hours = floor($offset);
            $vars['time_zone_offset'] = sprintf('%s%02d:%02d', $offset > 0 ? '+' : '-', abs($hours), ($offset - $hours) * 60);
        }
        foreach (['start' => 'start', 'end' => 'stop'] as $to => $from) {
            $vars['yealink_time_zone_'.$to.'_time'] ??= implode('/', array_map(
                fn ($field) => $vars['daylight_savings_'.$from.'_'.$field] ?? '', ['month', 'day', 'time']
            ));
        }
    }
}
