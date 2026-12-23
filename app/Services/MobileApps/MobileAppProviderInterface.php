<?php

namespace App\Services\MobileApps;

use App\Models\Extensions;
use App\Models\MobileAppUsers;

interface MobileAppProviderInterface
{
    public function capabilities(): array;

    /** Whether the system-wide API credentials for this app are saved. */
    public function configured(): bool;

    /** The `app shell` domain setting that holds an account's organization or customer ID. */
    public function accountSetting(): string;

    /** Settings sections for this app's Mobile App Settings screen, built with SettingField. */
    public function settingsSections(): array;

    /** Current values of fields whose storage is "custom". Secrets may be returned; they are never sent to the browser. */
    public function customSettings(): array;

    /** Saves validated values of "custom" fields, inside the settings transaction. */
    public function saveCustomSettings(array $values): void;

    /** Local label/value pairs that describe this app's setup for an account. Must not call the vendor API. */
    public function accountDetails(string $domain): array;

    /** Account and connection choices for new users in this domain. */
    public function options(string $domain): array;

    /** Current login name and, when determined locally, the sign-in domain. */
    public function login(MobileAppUsers $user, string $number): array;

    /** Return the external identity, status and any newly issued app credentials. */
    public function create(Extensions $extension, ?string $connection, bool $active): array;

    public function update(MobileAppUsers $user, Extensions $extension, string $action, string $previousNumber): void;

    public function setActive(MobileAppUsers $user, Extensions $extension, bool $active): array;

    public function reset(MobileAppUsers $user, string $number): array;

    public function delete(MobileAppUsers $user, string $number): void;
}
