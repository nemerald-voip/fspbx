<?php

namespace App\Services;

use App\Models\Dialplans;
use App\Models\Domain;
use App\Models\FlagOverride;
use App\Models\FusionCache;
use App\Models\IvrMenuOptions;
use App\Models\IvrMenus;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class VirtualReceptionistService
{
    private const FIELDS = [
        'ivr_menu_name', 'ivr_menu_extension', 'ivr_menu_description', 'ivr_menu_greet_long', 'ivr_menu_digit_len',
        'ivr_menu_pin_number', 'ivr_menu_ringback', 'ivr_menu_invalid_sound', 'ivr_menu_exit_sound', 'ivr_menu_cid_prefix',
    ];

    public function __construct(private FlagDialplanRenderer $renderer, private FlagService $flags) {}

    public function list(string $domainUuid, int $limit, ?string $startingAfter = null): Collection
    {
        return IvrMenus::query()
            ->where('domain_uuid', $domainUuid)
            ->when($startingAfter, fn ($query) => $query->where('ivr_menu_uuid', '>', $startingAfter))
            ->orderBy('ivr_menu_uuid')
            ->limit($limit)
            ->get();
    }

    public function find(string $domainUuid, string $ivrMenuUuid): ?IvrMenus
    {
        return IvrMenus::query()->where('domain_uuid', $domainUuid)->whereKey($ivrMenuUuid)->first();
    }

    /** Create a virtual receptionist from API input, with the web form's defaults for what is left out. */
    public function create(Domain $domain, array $data, ?string $userUuid): IvrMenus
    {
        $setting = fn (string $name, string $default) => get_domain_setting($name, $domain->domain_uuid) ?? $default;

        $data += [
            'ivr_menu_timeout' => $setting('virtual_receptionist_prompt_timeout', '3'),
            'ivr_menu_direct_dial' => $setting('virtual_receptionist_direct_dial', 'false'),
            'ivr_menu_digit_len' => $setting('virtual_receptionist_digit_length', '5'),
            'ivr_menu_ringback' => $setting('virtual_receptionist_ring_back_tone', '${us-ring}'),
            'ivr_menu_invalid_sound' => 'ivr/ivr-that_was_an_invalid_entry.wav',
            'ivr_menu_exit_sound' => 'silence_stream://100',
            'ivr_menu_enabled' => true,
            'repeat_prompt' => 3,
        ];

        $ivr = DB::transaction(function () use ($domain, $data, $userUuid) {
            // Serialize creates in this account so simultaneous requests cannot bypass its limit.
            Domain::query()->whereKey($domain->domain_uuid)->lockForUpdate()->firstOrFail();
            $this->assertWithinLimit($domain->domain_uuid);

            $ivr = new IvrMenus([
                'domain_uuid' => $domain->domain_uuid,
                'dialplan_uuid' => (string) Str::uuid(),
                'ivr_menu_context' => $domain->domain_name,
            ]);
            $this->fill($ivr, $domain, $data);
            $ivr->save();
            $this->saveDialplan($ivr, $domain->domain_name, $userUuid);

            return $ivr;
        });

        $this->clearCache($ivr->ivr_menu_uuid, $domain->domain_name);

        return $ivr->fresh();
    }

    /** Update only the fields that were sent. */
    public function update(IvrMenus $ivr, Domain $domain, array $data, ?string $userUuid): IvrMenus
    {
        $ivr = DB::transaction(function () use ($ivr, $domain, $data, $userUuid) {
            $ivr = $this->locked($ivr);
            $this->fill($ivr, $domain, $data);
            $ivr->save();
            $this->saveDialplan($ivr, $domain->domain_name, $userUuid);

            return $ivr;
        });

        $this->clearCache($ivr->ivr_menu_uuid, $domain->domain_name);

        return $ivr->fresh();
    }

    public function delete(IvrMenus $ivr, Domain $domain): void
    {
        DB::transaction(function () use ($ivr) {
            $ivr = $this->locked($ivr);
            $ivr->options()->where('domain_uuid', $ivr->domain_uuid)->delete();
            Dialplans::query()->where('domain_uuid', $ivr->domain_uuid)->whereKey($ivr->dialplan_uuid)->delete();
            $this->flags->deleteOverrides(FlagOverride::OWNER_IVR_MENU, [$ivr->ivr_menu_uuid], $ivr->domain_uuid);
            $ivr->delete();
        });

        $this->clearCache($ivr->ivr_menu_uuid, $domain->domain_name);
    }

    public function listKeys(IvrMenus $ivr, ?int $limit = null, ?string $startingAfter = null): Collection
    {
        return $this->keys($ivr)
            ->when($startingAfter, fn ($query) => $query->where('ivr_menu_option_uuid', '>', $startingAfter))
            ->orderBy('ivr_menu_option_uuid')
            ->when($limit, fn ($query) => $query->limit($limit))
            ->get();
    }

    public function findKey(IvrMenus $ivr, string $optionUuid): ?IvrMenuOptions
    {
        return $this->keys($ivr)->whereKey($optionUuid)->first();
    }

    public function createKey(IvrMenus $ivr, Domain $domain, array $data): IvrMenuOptions
    {
        return $this->saveKey(new IvrMenuOptions([
            'ivr_menu_uuid' => $ivr->ivr_menu_uuid,
            'domain_uuid' => $ivr->domain_uuid,
            'ivr_menu_option_enabled' => true,
        ]), $ivr, $domain, $data);
    }

    /** Update only the fields that were sent. */
    public function updateKey(IvrMenuOptions $key, IvrMenus $ivr, Domain $domain, array $data): IvrMenuOptions
    {
        return $this->saveKey($key, $ivr, $domain, $data);
    }

    public function deleteKey(IvrMenuOptions $key, IvrMenus $ivr, Domain $domain): void
    {
        $key->delete();
        $this->clearCache($ivr->ivr_menu_uuid, $domain->domain_name);
    }

    /** Render the receptionist's dialplan and store it, creating the dialplan when it is missing. */
    public function saveDialplan(IvrMenus $ivr, string $domainName, ?string $userUuid): void
    {
        $dialplan = Dialplans::query()->where('domain_uuid', $ivr->domain_uuid)->find($ivr->dialplan_uuid);

        if (! $dialplan) {
            $ivr->dialplan_uuid = (string) Str::uuid();
            $dialplan = new Dialplans();
            $dialplan->dialplan_uuid = $ivr->dialplan_uuid;
            $dialplan->app_uuid = 'a5788e9b-58bc-bd1b-df59-fff5d51253ab';
            $dialplan->domain_uuid = $ivr->domain_uuid;
            $dialplan->dialplan_context = $domainName;
            $dialplan->dialplan_continue = 'false';
            $dialplan->dialplan_order = 101;
            $dialplan->insert_date = date('Y-m-d H:i:s');
            $dialplan->insert_user = $userUuid;
        } else {
            $dialplan->update_date = date('Y-m-d H:i:s');
            $dialplan->update_user = $userUuid;
        }

        $dialplan->dialplan_xml = $this->renderer->ivr($ivr);
        $dialplan->dialplan_name = $ivr->ivr_menu_name;
        $dialplan->dialplan_number = $ivr->ivr_menu_extension;
        $dialplan->dialplan_enabled = $ivr->ivr_menu_enabled;
        $dialplan->dialplan_description = $ivr->ivr_menu_description;
        $dialplan->save();

        if ($ivr->isDirty('dialplan_uuid')) {
            $ivr->save();
        }
    }

    /** These are the names the FreeSWITCH scripts store under. The file cache turns ":" into ".". */
    public function clearCache(string $ivrMenuUuid, string $domainName): void
    {
        FusionCache::clear('dialplan:'.$domainName);
        FusionCache::clear('configuration:ivr.conf:'.$ivrMenuUuid);
    }

    private function keys(IvrMenus $ivr)
    {
        return IvrMenuOptions::query()
            ->where('domain_uuid', $ivr->domain_uuid)
            ->where('ivr_menu_uuid', $ivr->ivr_menu_uuid);
    }

    private function locked(IvrMenus $ivr): IvrMenus
    {
        return IvrMenus::query()
            ->where('domain_uuid', $ivr->domain_uuid)
            ->whereKey($ivr->ivr_menu_uuid)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function fill(IvrMenus $ivr, Domain $domain, array $data): void
    {
        $ivr->fill(array_intersect_key($data, array_flip(self::FIELDS)));

        foreach (['ivr_menu_enabled', 'ivr_menu_direct_dial'] as $field) {
            if (array_key_exists($field, $data)) {
                $ivr->$field = filter_var($data[$field], FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false';
            }
        }
        if (array_key_exists('ivr_menu_timeout', $data)) {
            $ivr->ivr_menu_timeout = (int) round((float) $data['ivr_menu_timeout'] * 1000);
        }
        if (array_key_exists('repeat_prompt', $data)) {
            $ivr->ivr_menu_max_failures = $data['repeat_prompt'];
            $ivr->ivr_menu_max_timeouts = $data['repeat_prompt'];
        }
        if (array_key_exists('ivr_menu_exit_action', $data)) {
            $destination = $this->destination($domain, $data['ivr_menu_exit_action'], $data['ivr_menu_exit_target'] ?? null);
            $ivr->ivr_menu_exit_app = $destination['destination_app'] ?? null;
            $ivr->ivr_menu_exit_data = $destination['destination_data'] ?? null;
        }
    }

    private function saveKey(IvrMenuOptions $key, IvrMenus $ivr, Domain $domain, array $data): IvrMenuOptions
    {
        $key->fill(array_intersect_key($data, array_flip(['ivr_menu_option_digits', 'ivr_menu_option_description'])));

        if (array_key_exists('ivr_menu_option_enabled', $data)) {
            $key->ivr_menu_option_enabled = filter_var($data['ivr_menu_option_enabled'], FILTER_VALIDATE_BOOLEAN);
        }
        if (array_key_exists('ivr_menu_option_action', $data)) {
            $destination = $this->destination($domain, $data['ivr_menu_option_action'], $data['ivr_menu_option_target'] ?? null);
            $key->ivr_menu_option_action = 'menu-exec-app';
            $key->ivr_menu_option_param = trim($destination['destination_app'].' '.$destination['destination_data']);
        }

        $key->save();
        $this->clearCache($ivr->ivr_menu_uuid, $domain->domain_name);

        return $key->fresh();
    }

    /** Build the stored destination from the target's own row in this domain, never from request text. */
    private function destination(Domain $domain, ?string $action, mixed $target): ?array
    {
        if ($action === null) {
            return null;
        }

        $routing = new CallRoutingOptionsService($domain->domain_uuid);
        $model = CallRoutingOptionsService::requiresTarget($action)
            ? $routing->findTarget($action, (string) $target, byDestination: true)
            : null;

        return $routing->actionForTarget($action, $model, $domain->domain_name);
    }

    private function assertWithinLimit(string $domainUuid): void
    {
        $limit = get_limit_setting('ivr_menus', $domainUuid);

        if ($limit !== null && IvrMenus::query()->where('domain_uuid', $domainUuid)->count() >= $limit) {
            throw ValidationException::withMessages([
                'ivr_menus' => get_domain_setting('ivr_limit_error', $domainUuid)
                    ?? "You have reached the maximum number of Virtual Receptionists allowed ({$limit}).",
            ]);
        }
    }
}
