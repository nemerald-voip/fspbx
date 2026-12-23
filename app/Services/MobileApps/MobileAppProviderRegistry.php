<?php

namespace App\Services\MobileApps;

use App\Mail\BaseMailable;
use App\Models\DefaultSettings;
use App\Models\DomainSettings;
use Illuminate\Validation\ValidationException;

class MobileAppProviderRegistry
{
    public const SETTING = 'mobile_app_provider';

    public function labels(): array
    {
        return array_map(fn ($entry) => $entry['label'], config('mobile_apps.providers'));
    }

    public function driver(string $provider): MobileAppProviderInterface
    {
        $class = config('mobile_apps.providers')[$provider]['driver'] ?? null;
        if (! $class) {
            throw ValidationException::withMessages(['provider' => __('Unknown mobile app provider. Check Mobile App Settings.')]);
        }

        return app($class);
    }

    public function credentialsMail(array $attributes): BaseMailable
    {
        $provider = $attributes['provider'] ?? 'ringotel';
        $class = config('mobile_apps.providers')[$provider]['credentials_mail'] ?? null;
        if (! $class) {
            throw new \RuntimeException(__('No credentials email is configured for this provider.'));
        }

        return new $class($attributes);
    }

    public function globalDefault(): string
    {
        $value = DefaultSettings::where('default_setting_category', 'mobile_apps')
            ->where('default_setting_subcategory', self::SETTING)
            ->where('default_setting_name', 'text')
            ->where('default_setting_enabled', true)->value('default_setting_value');

        return strtolower(trim((string) $value)) ?: 'ringotel';
    }

    public function overrides(array $domains): array
    {
        return DomainSettings::whereIn('domain_uuid', $domains)
            ->where('domain_setting_category', 'mobile_apps')
            ->where('domain_setting_subcategory', self::SETTING)
            ->where('domain_setting_name', 'text')
            ->where('domain_setting_enabled', true)
            ->pluck('domain_setting_value', 'domain_uuid')
            ->map(fn ($value) => strtolower(trim((string) $value)))->filter()->all();
    }

    public function forDomain(string $domain): string
    {
        return $this->overrides([$domain])[$domain] ?? $this->globalDefault();
    }

    public function saveDefault(?string $domain, ?string $provider): void
    {
        if ($provider !== null) {
            $this->driver($provider);
        }
        if ($domain === null) {
            DefaultSettings::updateOrCreate([
                'default_setting_category' => 'mobile_apps',
                'default_setting_subcategory' => self::SETTING,
                'default_setting_name' => 'text',
            ], ['default_setting_value' => $provider, 'default_setting_enabled' => true]);

            return;
        }

        $key = [
            'domain_uuid' => $domain,
            'domain_setting_category' => 'mobile_apps',
            'domain_setting_subcategory' => self::SETTING,
            'domain_setting_name' => 'text',
        ];
        if ($provider === null) {
            DomainSettings::where($key)->delete();
        } else {
            DomainSettings::updateOrCreate($key, ['domain_setting_value' => $provider, 'domain_setting_enabled' => true]);
        }
    }
}
