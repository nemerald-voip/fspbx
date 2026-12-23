<?php

namespace App\Services\MobileApps;

use App\Models\DefaultSettings;
use App\Models\Domain;
use App\Models\DomainSettings;
use App\Models\MobileAppUsers;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Validation\ValidationException;

/** Account status for the Mobile App Settings page: which app new users get and which apps are set up. */
class MobileAppAccounts
{
    public function __construct(private MobileAppProviderRegistry $providers) {}

    /** Enabled accounts the current user may see. */
    public function query(): Builder
    {
        $query = Domain::query()->where('domain_enabled', 'true');
        if (! userCheckPermission('domain_all')) {
            $query->where('domain_uuid', session('domain_uuid'));
        }

        return $query;
    }

    public function filter(Builder $query, array $filters): void
    {
        $app = $filters['app'] ?? null;
        if (is_string($app) && array_key_exists($app, $this->providers->labels())) {
            $this->whereUses($query, $app);
        }

        match ($filters['status'] ?? null) {
            'needs_setup' => $this->whereNeedsSetup($query),
            'override' => $query->whereExists($this->overrideRows()),
            'has_users' => $query->whereExists(fn (QueryBuilder $users) => $users->selectRaw('1')
                ->from('mobile_app_users')->whereColumn('mobile_app_users.domain_uuid', 'v_domains.domain_uuid')),
            default => null,
        };
    }

    /** Accounts where the app is set up, or that still have users of it. */
    public function whereUses(Builder $query, string $app): void
    {
        $query->where(fn (Builder $accounts) => $accounts->whereExists($this->setupRows($app))
            ->orWhereExists(fn (QueryBuilder $users) => $users->selectRaw('1')->from('mobile_app_users')
                ->whereColumn('mobile_app_users.domain_uuid', 'v_domains.domain_uuid')
                ->whereRaw("COALESCE(NULLIF(mobile_app_users.provider, ''), 'ringotel') = ?", [$app])));
    }

    /** Accounts whose new app users get this provider, including accounts that follow the system default. */
    public function whereNewUsersGet(Builder $query, string $provider): void
    {
        if ($provider === $this->providers->globalDefault()) {
            $query->where(fn (Builder $accounts) => $accounts->whereNotExists($this->overrideRows())
                ->orWhereExists($this->overrideRows($provider)));
        } else {
            $query->whereExists($this->overrideRows($provider));
        }
    }

    /** Accounts that cannot add app users because their app for new users is not set up. */
    public function whereNeedsSetup(Builder $query): void
    {
        foreach (array_keys($this->providers->labels()) as $provider) {
            $query->whereNot(function (Builder $ready) use ($provider) {
                $this->whereNewUsersGet($ready, $provider);
                $ready->whereExists($this->setupRows($provider));
            });
        }
    }

    /** Adds provider, override, setup and user counts to a page of accounts. */
    public function decorate(iterable $accounts): void
    {
        $accounts = collect($accounts);
        $ids = $accounts->pluck('domain_uuid')->all();
        $global = $this->providers->globalDefault();
        $overrides = $this->providers->overrides($ids);
        $setup = $this->setupMap($ids);
        $users = $this->userCounts($ids);
        foreach ($accounts as $account) {
            $id = $account->domain_uuid;
            $account->provider_override = $overrides[$id] ?? null;
            $account->provider = $account->provider_override ?? $global;
            $account->needs_setup = empty($setup[$id][$account->provider]);
            $apps = [];
            foreach (array_keys($this->providers->labels()) as $key) {
                $apps[$key] = ['set_up' => ! empty($setup[$id][$key]), 'users' => $users[$id][$key] ?? 0];
            }
            $account->apps = $apps;
        }
    }

    public function summary(): array
    {
        $global = $this->providers->globalDefault();
        $users = $this->userTotals($this->query()->select('domain_uuid'));
        $apps = [];
        foreach ($this->providers->labels() as $key => $label) {
            $apps[] = [
                'key' => $key,
                'label' => $label,
                'configured' => $this->providers->driver($key)->configured(),
                'is_default' => $key === $global,
                'accounts' => $this->query()->whereExists($this->setupRows($key))->count(),
                'users' => $users[$key] ?? 0,
            ];
        }

        return ['apps' => $apps];
    }

    public function account(string $domain): array
    {
        $account = $this->query()->whereKey($domain)->firstOrFail(['domain_uuid', 'domain_name', 'domain_description']);
        $setup = $this->setupMap([$domain])[$domain] ?? [];
        $users = $this->userCounts([$domain])[$domain] ?? [];
        $apps = [];
        foreach ($this->providers->labels() as $key => $label) {
            $driver = $this->providers->driver($key);
            $apps[] = [
                'key' => $key,
                'label' => $label,
                'configured' => $driver->configured(),
                'set_up' => ! empty($setup[$key]),
                'users' => $users[$key] ?? 0,
                'details' => empty($setup[$key]) ? [] : $driver->accountDetails($domain),
            ];
        }
        $limit = $this->limitRow($domain)->where('domain_setting_enabled', true)->value('domain_setting_value');

        return [
            'account' => $account->only(['domain_uuid', 'domain_name', 'domain_description']),
            'provider_override' => $this->providers->overrides([$domain])[$domain] ?? null,
            'default_provider' => $this->providers->globalDefault(),
            'user_limit' => is_numeric($limit) ? (int) $limit : null,
            'default_user_limit' => $this->defaultLimit(),
            'active_users' => MobileAppUsers::where('domain_uuid', $domain)->where('status', 1)->count(),
            'apps' => $apps,
        ];
    }

    public function save(string $domain, ?string $provider, ?int $limit): void
    {
        $this->query()->whereKey($domain)->firstOrFail();
        if ($provider !== null) {
            $this->assertSetUp($domain, $provider);
        }
        $this->providers->saveDefault($domain, $provider);

        if ($limit === null) {
            $this->limitRow($domain)->delete();
        } else {
            DomainSettings::updateOrCreate([
                'domain_uuid' => $domain,
                'domain_setting_category' => 'limit',
                'domain_setting_subcategory' => 'mobile_app_users',
            ], [
                'domain_setting_name' => 'numeric',
                'domain_setting_value' => (string) $limit,
                'domain_setting_enabled' => true,
            ]);
        }
    }

    /** Applies one choice to many accounts and returns how many were skipped because the app is not set up. */
    public function saveProvider(array $domains, ?string $provider): array
    {
        $domains = $this->query()->whereIn('domain_uuid', $domains)->pluck('domain_uuid')->all();
        $ready = $provider === null ? $domains : array_keys(array_filter(
            $this->setupMap($domains), fn ($apps) => ! empty($apps[$provider])
        ));
        if ($provider !== null) {
            $this->providers->driver($provider);
        }
        foreach ($ready as $domain) {
            $this->providers->saveDefault($domain, $provider);
        }

        return ['updated' => count($ready), 'skipped' => count($domains) - count($ready)];
    }

    public function assertSetUp(string $domain, string $provider): void
    {
        $label = $this->providers->labels()[$provider] ?? null;
        $this->providers->driver($provider);
        if (empty($this->setupMap([$domain])[$domain][$provider])) {
            throw ValidationException::withMessages(['provider' => __('Set up :app for this account first.', ['app' => $label])]);
        }
    }

    /** [domain_uuid => [provider => true]] for accounts that have each app set up. */
    public function setupMap(array $domains): array
    {
        $map = [];
        foreach (array_keys($this->providers->labels()) as $provider) {
            DomainSettings::whereIn('domain_uuid', $domains)
                ->where('domain_setting_category', 'app shell')
                ->where('domain_setting_subcategory', $this->providers->driver($provider)->accountSetting())
                ->where('domain_setting_enabled', true)
                ->pluck('domain_setting_value', 'domain_uuid')
                ->filter(fn ($value) => trim((string) $value) !== '')
                ->each(function ($value, $domain) use (&$map, $provider) {
                    $map[$domain][$provider] = true;
                });
        }

        return $map;
    }

    /** [domain_uuid => [provider => count]] of app users, including deactivated ones. */
    public function userCounts(array $domains): array
    {
        $counts = [];
        $this->userRows()->whereIn('domain_uuid', $domains)->groupBy('domain_uuid')
            ->get()->each(function ($row) use (&$counts) {
                $counts[$row->domain_uuid][$row->app] = (int) $row->total;
            });

        return $counts;
    }

    private function userTotals($domains): array
    {
        return $this->userRows(false)->whereIn('domain_uuid', $domains)->get()
            ->mapWithKeys(fn ($row) => [$row->app => (int) $row->total])->all();
    }

    private function userRows(bool $perAccount = true)
    {
        // Assignments created before multiple apps were supported have no provider and belong to Ringotel.
        $app = "COALESCE(NULLIF(provider, ''), 'ringotel')";

        return MobileAppUsers::query()->toBase()
            ->selectRaw(($perAccount ? 'domain_uuid, ' : '')."$app AS app, COUNT(*) AS total")
            ->groupByRaw($app);
    }

    private function defaultLimit(): ?int
    {
        $limit = DefaultSettings::where('default_setting_category', 'limit')
            ->where('default_setting_subcategory', 'mobile_app_users')
            ->where('default_setting_enabled', true)->value('default_setting_value');

        return is_numeric($limit) ? (int) $limit : null;
    }

    private function limitRow(string $domain)
    {
        return DomainSettings::where('domain_uuid', $domain)
            ->where('domain_setting_category', 'limit')
            ->where('domain_setting_subcategory', 'mobile_app_users');
    }

    private function overrideRows(?string $provider = null): Closure
    {
        return function (QueryBuilder $query) use ($provider) {
            $query->selectRaw('1')->from('v_domain_settings as app_override')
                ->whereColumn('app_override.domain_uuid', 'v_domains.domain_uuid')
                ->where('app_override.domain_setting_category', 'mobile_apps')
                ->where('app_override.domain_setting_subcategory', MobileAppProviderRegistry::SETTING)
                ->where('app_override.domain_setting_name', 'text')
                ->where('app_override.domain_setting_enabled', true)
                ->whereRaw("TRIM(COALESCE(app_override.domain_setting_value, '')) <> ''");
            if ($provider !== null) {
                $query->whereRaw('LOWER(TRIM(app_override.domain_setting_value)) = ?', [$provider]);
            }
        };
    }

    private function setupRows(string $provider): Closure
    {
        $setting = $this->providers->driver($provider)->accountSetting();

        return fn (QueryBuilder $query) => $query->selectRaw('1')->from('v_domain_settings as app_setup')
            ->whereColumn('app_setup.domain_uuid', 'v_domains.domain_uuid')
            ->where('app_setup.domain_setting_category', 'app shell')
            ->where('app_setup.domain_setting_subcategory', $setting)
            ->where('app_setup.domain_setting_enabled', true)
            ->whereRaw("TRIM(COALESCE(app_setup.domain_setting_value, '')) <> ''");
    }
}
