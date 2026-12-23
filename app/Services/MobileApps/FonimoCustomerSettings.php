<?php

namespace App\Services\MobileApps;

use App\Models\DomainSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FonimoCustomerSettings
{
    // Fonimo has no customer read endpoint. Keep the login details, never the password.
    private const FIELDS = [
        'org_id', 'company_name', 'first_name', 'last_name', 'company_email',
        'username', 'domain',
        'sip_domain', 'port', 'protocol', 'realm', 'outbound_proxy', 'chat_domain',
    ];

    public static function sipHost(string $address): string
    {
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return $address;
        }

        return preg_replace('/:\d+\z/', '', $address);
    }

    // Only the API address needs the port. The app login domain is a separate setting.
    public static function forApi(array $settings): array
    {
        $address = $settings['sip_domain'];
        if ($address === self::sipHost($address)) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
                $address = '['.$address.']';
            }
            $settings['sip_domain'] = $address.':'.$settings['port'];
        }
        $settings['port'] = (string) $settings['port'];

        return $settings;
    }

    private static function query(): Builder
    {
        return DomainSettings::where('domain_setting_category', 'app shell')
            ->where('domain_setting_name', 'text');
    }

    public static function organizationIds(): Builder
    {
        return self::query()->where('domain_setting_subcategory', 'fonimo_org_id')
            ->where('domain_setting_value', '!=', '');
    }

    private static function rows(string $domain): Builder
    {
        return self::query()->where('domain_uuid', $domain)
            ->whereIn('domain_setting_subcategory', array_map(fn ($field) => 'fonimo_'.$field, self::FIELDS));
    }

    private static function checkOwner(string $domain, string $orgId): void
    {
        if (self::organizationIds()->where('domain_setting_value', $orgId)->where('domain_uuid', '!=', $domain)->exists()) {
            throw ValidationException::withMessages(['provider' => __('This Fonimo customer is linked to another account.')]);
        }
    }

    public static function get(string $domain): ?array
    {
        $rows = self::rows($domain)->where('domain_setting_enabled', true)
            ->get(['domain_setting_subcategory', 'domain_setting_value']);
        if ($rows->where('domain_setting_subcategory', 'fonimo_org_id')->count() > 1) {
            throw ValidationException::withMessages(['provider' => __('Multiple Fonimo customers are linked to this account.')]);
        }
        $settings = [];
        foreach ($rows as $row) {
            $settings[substr($row->domain_setting_subcategory, strlen('fonimo_'))] = $row->domain_setting_value;
        }
        if (blank($settings['org_id'] ?? null)) {
            return null;
        }
        self::checkOwner($domain, $settings['org_id']);

        return $settings;
    }

    public static function save(string $domain, string $orgId, array $settings): void
    {
        self::checkOwner($domain, $orgId);
        DB::transaction(function () use ($domain, $orgId, $settings) {
            $settings['org_id'] = $orgId;
            foreach (self::FIELDS as $field) {
                if (! array_key_exists($field, $settings)) {
                    continue;
                }
                $key = [
                    'domain_uuid' => $domain,
                    'domain_setting_category' => 'app shell',
                    'domain_setting_subcategory' => 'fonimo_'.$field,
                    'domain_setting_name' => 'text',
                ];
                if (blank($settings[$field])) {
                    DomainSettings::where($key)->delete();
                } else {
                    DomainSettings::updateOrCreate($key, [
                        'domain_setting_value' => $settings[$field],
                        'domain_setting_enabled' => true,
                    ]);
                }
            }
        });
    }

    public static function delete(string $domain): void
    {
        self::rows($domain)->delete();
    }
}
