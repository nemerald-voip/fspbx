<?php

namespace App\Services\MobileApps;

use App\Jobs\UpdateAppSettings;
use App\Models\Extensions;
use App\Models\MobileAppPasswordResetLinks;
use App\Models\MobileAppUsers;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class MobileAppService
{
    public function __construct(
        private MobileAppProviderRegistry $providers,
        private MobileAppCredentials $credentials,
    ) {}

    public function options(string $domain, ?MobileAppUsers $user = null): array
    {
        $provider = $user?->provider ?? $this->providers->forDomain($domain);
        $driver = $this->providers->driver($provider);

        return [
            'provider' => $provider,
            'capabilities' => $driver->capabilities(),
        ] + ($user ? ['org_id' => $user->org_id, 'connections' => []] : $driver->options($domain));
    }

    public function assignment(string $domain, string $extensionId): ?MobileAppUsers
    {
        $rows = MobileAppUsers::where('domain_uuid', $domain)->where('extension_uuid', $extensionId)->limit(2)->get();
        if ($rows->count() > 1) {
            throw ValidationException::withMessages(['mobile_app' => __('Multiple app users are linked to this extension. Review the assignments first.')]);
        }

        return $rows->first();
    }

    private function extension(string $domain, string $id): ?Extensions
    {
        return Extensions::where('domain_uuid', $domain)
            ->with(['voicemail' => fn ($query) => $query->where('domain_uuid', $domain)])
            ->whereKey($id)->first();
    }

    public function perform(string $domain, string $extensionId, string $action, ?string $connection = null,
        ?string $expectedUser = null, ?string $expectedProvider = null): ?array
    {
        return Cache::lock("mobile-app:domain:$domain", 120)->block(5, function () use (
            $domain, $extensionId, $action, $connection, $expectedUser, $expectedProvider
        ) {
            $extension = $this->extension($domain, $extensionId);
            abort_unless($extension, 404);
            $user = $this->assignment($domain, $extensionId);
            if ($expectedUser && $user?->getKey() !== $expectedUser) {
                throw ValidationException::withMessages(['mobile_app' => __('The mobile app assignment changed. Refresh and try again.')]);
            }
            $active = (int) $user?->status === 1;
            $creating = ! $user && in_array($action, ['create', 'enable', 'add_contact'], true);
            $activating = $user && ! $active && in_array($action, ['activate', 'enable'], true);
            if (! $creating && ! $activating && ! ($user && $action === 'remove')
                && ! ($active && in_array($action, ['deactivate', 'reset_credentials'], true))) {
                return null;
            }

            $provider = $user?->provider ?? $this->providers->forDomain($domain);
            if ($creating && $expectedProvider && $provider !== $expectedProvider) {
                throw ValidationException::withMessages(['provider' => __('The default provider changed. Refresh and try again.')]);
            }
            $driver = $this->providers->driver($provider);
            $contact = $action === 'add_contact';
            if ($contact && ! in_array('contacts', $driver->capabilities(), true)) {
                throw ValidationException::withMessages(['action' => __('This provider does not support contacts.')]);
            }
            if (($creating || $activating) && ! $contact) {
                if ($extension->suspended) {
                    throw ValidationException::withMessages(['mobile_app' => __('Unsuspend the extension before enabling the mobile app.')]);
                }
                $limit = get_limit_setting('mobile_app_users', $domain);
                if ($limit !== null && MobileAppUsers::where('domain_uuid', $domain)->where('status', 1)->count() >= $limit) {
                    throw ValidationException::withMessages(['mobile_app' => get_domain_setting('mobile_app_users_limit_error', $domain)
                        ?? __('Mobile app user limit reached.')]);
                }
            }

            if ($creating) {
                $issued = $driver->create($extension, $connection, ! $contact);
                $user = new MobileAppUsers();
                $user->domain_uuid = $domain;
                $user->extension_uuid = $extensionId;
                $user->provider = $provider;
                $user->org_id = $issued['org_id'];
                $user->conn_id = $issued['conn_id'] ?? null;
                $user->user_id = $issued['id'];
                $user->status = $issued['status'];
                $user->save();
            } elseif ($action === 'remove') {
                $this->remove($user, $extension->extension);

                return [];
            } elseif ($action === 'reset_credentials') {
                $issued = $driver->reset($user, $extension->extension);
            } else {
                $issued = $this->setActive($user, $extension, $activating);
            }

            $this->invalidate($user);

            return (int) $user->status === 1 ? $this->credentials->issue($user, $extension, $issued) : [];
        });
    }

    private function invalidate(MobileAppUsers $user): void
    {
        MobileAppPasswordResetLinks::where('extension_uuid', $user->extension_uuid)
            ->where(fn ($query) => $query->whereNull('mobile_app_user_uuid')->orWhere('mobile_app_user_uuid', $user->getKey()))
            ->delete();
        if ($user->isRingotel()) {
            Cache::forget("ringotel:extension-status:{$user->domain_uuid}:{$user->org_id}");
        }
    }

    private function setActive(MobileAppUsers $user, Extensions $extension, bool $active): array
    {
        $issued = $this->providers->driver($user->provider)->setActive($user, $extension, $active);
        $user->user_id = $issued['id'] ?? $user->user_id;
        $user->status = $active ? 1 : -1;
        $user->save();

        return $issued;
    }

    private function remove(MobileAppUsers $user, string $number): void
    {
        $this->providers->driver($user->provider)->delete($user, $number);
        $this->invalidate($user);
        $user->delete();
    }

    public static function queue(Extensions $extension, string $action = 'update', ?string $previousNumber = null): void
    {
        $users = MobileAppUsers::where('domain_uuid', $extension->domain_uuid)
            ->where('extension_uuid', $extension->extension_uuid)
            ->where('org_id', '!=', '')->get()
            ->filter(fn ($row) => ! $row->isRingotel() || filled($row->user_id))
            ->unique(fn ($row) => [$row->provider, $row->org_id, $row->user_id]);
        foreach ($users as $user) {
            UpdateAppSettings::dispatch($user->domain_uuid, $user->getKey(), $user->provider, $action, $previousNumber ?? $extension->extension)
                ->onQueue('default')->afterCommit();
        }
    }

    // Reload the assignment and current SIP credentials after commit, never from the queue payload.
    public function synchronize(string $domain, string $id, string $provider, string $action, ?string $previousNumber): void
    {
        Cache::lock("mobile-app:domain:$domain", 120)->block(5, function () use ($domain, $id, $provider, $action, $previousNumber) {
            $user = MobileAppUsers::where('domain_uuid', $domain)->whereKey($id)->first();
            if (! $user || $user->provider !== $provider) {
                return;
            }
            if ($action === 'delete') {
                $this->remove($user, $previousNumber);

                return;
            }

            $extension = $this->extension($domain, $user->extension_uuid);
            if (! $extension) {
                // A later delete job owns removal, even when older updates are still queued.
                return;
            }
            $previousNumber ??= $extension->extension;
            if (in_array($action, ['update', 'suspend'], true) && $extension->suspended && (int) $user->status === 1) {
                $suspended = clone $extension;
                $suspended->extension = $previousNumber;
                $this->setActive($user, $suspended, false);
                $this->invalidate($user);
            }
            if ($action !== 'suspend') {
                $this->providers->driver($provider)->update($user, $extension, $action, $previousNumber);
            }
        });
    }
}
