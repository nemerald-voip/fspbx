<?php

namespace App\Services;

use App\Models\CallFlows;
use App\Models\Domain;
use App\Models\FusionCache;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CallFlowService
{
    public function list(string $domainUuid, int $limit, ?string $startingAfter = null): Collection
    {
        return CallFlows::query()
            ->where('domain_uuid', $domainUuid)
            ->when($startingAfter, fn ($query) => $query->where('call_flow_uuid', '>', $startingAfter))
            ->orderBy('call_flow_uuid')
            ->limit($limit)
            ->get();
    }

    public function find(string $domainUuid, string $callFlowUuid): ?CallFlows
    {
        return CallFlows::query()->where('domain_uuid', $domainUuid)->whereKey($callFlowUuid)->first();
    }

    /** Create a call flow from API input. Destinations are looked up again inside the domain. */
    public function create(Domain $domain, array $data): CallFlows
    {
        $callFlow = new CallFlows();
        $callFlow->forceFill([
            'call_flow_uuid' => (string) Str::uuid(),
            'dialplan_uuid' => (string) Str::uuid(),
            'domain_uuid' => $domain->domain_uuid,
            'call_flow_context' => $domain->domain_name,
            'call_flow_status' => 'true',
            'call_flow_enabled' => 'true',
        ]);

        return $this->saveFromApi($callFlow, $domain, $data);
    }

    /** Update only the fields that were sent. */
    public function update(CallFlows $callFlow, Domain $domain, array $data): CallFlows
    {
        return $this->saveFromApi($callFlow, $domain, $data);
    }

    public function delete(CallFlows $callFlow): void
    {
        DB::transaction(function () use ($callFlow) {
            if ($callFlow->dialplan_uuid) {
                foreach (['v_dialplan_details', 'v_dialplans'] as $table) {
                    DB::table($table)
                        ->where('domain_uuid', $callFlow->domain_uuid)
                        ->where('dialplan_uuid', $callFlow->dialplan_uuid)
                        ->delete();
                }
            }

            $callFlow->delete();
        });

        // The observer clears the cache too, but before the commit, when a call could store it again.
        FusionCache::clear('dialplan:'.$callFlow->call_flow_context);
        app(FreeswitchEslService::class)->executeCommand('bgapi reloadxml');
    }

    /**
     * Only one call flow in a group may use its alternate route. Return the others to their
     * default route and give back their extensions, so the caller can update the phone lights.
     *
     * @return array<int, string>
     */
    public function releaseGroup(string $domainUuid, string $callFlowUuid, ?string $group, string $status): array
    {
        if ($status !== 'false' || ! filled($group)) {
            return [];
        }

        $siblings = CallFlows::query()
            ->where('domain_uuid', $domainUuid)
            ->where('call_flow_group', $group)
            ->where('call_flow_uuid', '!=', $callFlowUuid)
            ->where('call_flow_status', 'false')
            ->get(['call_flow_uuid', 'call_flow_extension']);

        if ($siblings->isEmpty()) {
            return [];
        }

        DB::table('v_call_flows')
            ->whereIn('call_flow_uuid', $siblings->pluck('call_flow_uuid'))
            ->update(['call_flow_status' => 'true']);

        return $siblings->pluck('call_flow_extension')->all();
    }

    /** Update the call flow's light on phones that watch it. */
    public function notifyBlf(?string $extension, string $status, string $domainName): void
    {
        if (! filled($extension) || ! filled($domainName)) {
            return;
        }

        app(FreeswitchEslService::class)->executeCommand(sprintf(
            'bgapi luarun lua/flow_notify.lua %s %s %s',
            escapeshellarg((string) $extension),
            escapeshellarg($domainName),
            escapeshellarg($status)
        ));
    }

    private function saveFromApi(CallFlows $callFlow, Domain $domain, array $data): CallFlows
    {
        [$callFlow, $released, $statusChanged] = DB::transaction(function () use ($callFlow, $domain, $data) {
            if ($callFlow->exists) {
                // A phone can switch the call flow at any time, so work from the current row.
                $callFlow = CallFlows::query()->whereKey($callFlow->call_flow_uuid)->lockForUpdate()->firstOrFail();
            }

            foreach (['name', 'extension', 'feature_code', 'pin_number', 'label', 'sound', 'alternate_label', 'alternate_sound', 'group', 'description'] as $field) {
                if (array_key_exists("call_flow_{$field}", $data)) {
                    $callFlow->{"call_flow_{$field}"} = $data["call_flow_{$field}"];
                }
            }
            foreach (['status', 'enabled'] as $field) {
                if (array_key_exists("call_flow_{$field}", $data)) {
                    $callFlow->{"call_flow_{$field}"} = filter_var($data["call_flow_{$field}"], FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false';
                }
            }
            foreach (['call_flow', 'call_flow_alternate'] as $route) {
                if (array_key_exists("{$route}_action", $data)) {
                    [$callFlow->{"{$route}_app"}, $callFlow->{"{$route}_data"}] = $this->routeColumns(
                        $domain,
                        $data["{$route}_action"],
                        $data["{$route}_target"] ?? null
                    );
                }
            }

            $this->assertUsable($callFlow);
            $statusChanged = ! $callFlow->exists || $callFlow->isDirty(['call_flow_status', 'call_flow_extension']);
            $groupChanged = ! $callFlow->exists || $callFlow->isDirty(['call_flow_status', 'call_flow_group']);
            $callFlow->save();

            return [$callFlow, $groupChanged
                ? $this->releaseGroup($domain->domain_uuid, $callFlow->call_flow_uuid, $callFlow->call_flow_group, $callFlow->call_flow_status)
                : [], $statusChanged];
        });

        // The observer clears the cache too, but before the commit, when a call could store it again.
        FusionCache::clear('dialplan:'.$callFlow->call_flow_context);

        foreach ($released as $extension) {
            $this->notifyBlf($extension, 'true', $domain->domain_name);
        }
        if ($statusChanged) {
            $this->notifyBlf($callFlow->call_flow_extension, $callFlow->call_flow_status, $domain->domain_name);
        }

        return $callFlow;
    }

    /** @return array{0:?string, 1:?string} */
    private function routeColumns(Domain $domain, ?string $action, mixed $target): array
    {
        if ($action === null) {
            return [null, null];
        }

        $routing = new CallRoutingOptionsService($domain->domain_uuid);
        $model = CallRoutingOptionsService::requiresTarget($action)
            ? $routing->findTarget($action, (string) $target, byDestination: true)
            : null;
        $destination = $routing->actionForTarget($action, $model, $domain->domain_name);

        return [
            $destination['destination_app'],
            $action === 'hangup' ? 'NORMAL_CLEARING' : $destination['destination_data'],
        ];
    }

    private function assertUsable(CallFlows $callFlow): void
    {
        if ($callFlow->call_flow_status === 'false' && blank($callFlow->call_flow_alternate_app)) {
            throw ValidationException::withMessages([
                'call_flow_alternate_action' => 'Set an alternate destination before switching to the alternate route.',
            ]);
        }

        $featureCode = preg_replace('/^flow\+/', '', (string) $callFlow->call_flow_feature_code);
        if ($featureCode !== '' && $featureCode === (string) $callFlow->call_flow_extension) {
            throw ValidationException::withMessages([
                'call_flow_feature_code' => 'The feature code must be different from the call flow extension.',
            ]);
        }
    }

    public function buildSaveData(array $validated, ?CallFlows $callFlow, string $domainName): array
    {
        $destination = $this->buildDestinationAction(
            $validated['call_flow_action'] ?? null,
            $validated['call_flow_target'] ?? null,
            $validated['call_flow_destination'] ?? null,
            true,
            'call_flow_target',
            $domainName
        );

        if (!$destination) {
            throw ValidationException::withMessages([
                'call_flow_action' => ['Choose a default destination.'],
            ]);
        }

        $alternateDestination = $this->buildDestinationAction(
            $validated['call_flow_alternate_action'] ?? null,
            $validated['call_flow_alternate_target'] ?? null,
            $validated['call_flow_alternate_destination'] ?? null,
            false,
            'call_flow_alternate_target',
            $domainName
        );

        $validated['call_flow_app'] = $destination['app'];
        $validated['call_flow_data'] = $destination['data'];
        $validated['call_flow_alternate_app'] = $alternateDestination['app'] ?? null;
        $validated['call_flow_alternate_data'] = $alternateDestination['data'] ?? null;
        $validated['call_flow_context'] = $callFlow?->call_flow_context ?: $domainName;
        $validated['call_flow_group'] = filled($validated['call_flow_group'] ?? null)
            ? trim($validated['call_flow_group'])
            : null;

        return $validated;
    }

    private function buildDestinationAction(
        ?string $action,
        mixed $target,
        ?string $legacyDestination,
        bool $required,
        string $targetErrorKey,
        string $domainName
    ): ?array {
        if (filled($action)) {
            return $this->buildRoutingDestinationAction($action, $target, $targetErrorKey, $domainName);
        }

        return $this->splitDestination($legacyDestination, $required);
    }

    private function buildRoutingDestinationAction(string $action, mixed $target, string $targetErrorKey, string $domainName): array
    {
        $target = $this->routingTargetValue($target);
        if (CallRoutingOptionsService::requiresTarget($action) && blank($target)) {
            throw ValidationException::withMessages([
                $targetErrorKey => ['Choose a destination.'],
            ]);
        }

        $destination = buildDestinationAction(['type' => $action, 'extension' => $target], $domainName);

        return [
            'app' => $destination['destination_app'],
            'data' => $action === 'hangup' ? 'NORMAL_CLEARING' : $destination['destination_data'],
        ];
    }

    private function splitDestination(?string $destination, bool $requireData): ?array
    {
        if (!filled($destination) || !str_contains($destination, ':')) {
            return $requireData ? null : [];
        }

        [$app, $data] = explode(':', $destination, 2);
        $app = trim($app);
        $data = trim($data);

        if ($app === '' || ($requireData && $data === '')) {
            return null;
        }

        return [
            'app' => $app,
            'data' => $data,
        ];
    }

    private function routingTargetValue(mixed $target): ?string
    {
        if (is_array($target)) {
            $target = $target['extension'] ?? $target['value'] ?? null;
        }

        $target = trim((string) $target);

        return $target !== '' ? $target : null;
    }
}
