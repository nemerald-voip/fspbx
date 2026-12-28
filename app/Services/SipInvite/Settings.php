<?php

namespace App\Services\SipInvite;

use App\Models\DefaultSettings;

class Settings
{
    public function enabled(): bool
    {
        // Firewall rules affect every account. Never apply a domain override.
        $setting = DefaultSettings::where('default_setting_category', 'sip_firewall')
            ->where('default_setting_subcategory', 'invite_enabled')
            ->where('default_setting_name', 'boolean')
            ->first(['default_setting_enabled', 'default_setting_value']);

        // On upgrade the listener can start before the default settings are seeded.
        return $setting === null || (
            filter_var($setting->default_setting_enabled, FILTER_VALIDATE_BOOLEAN)
            && filter_var($setting->default_setting_value, FILTER_VALIDATE_BOOLEAN)
        );
    }
}
