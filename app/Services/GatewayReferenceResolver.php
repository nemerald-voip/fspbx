<?php

namespace App\Services;

use App\Models\DialplanDetails;
use App\Models\Gateways;

/**
 * Finds gateways referenced in dialplan data (sofia/gateway/{uuid}/...) and
 * describes them for display. FreeSWITCH registers FS PBX gateways under their
 * UUID, so stored dialplans keep the UUID; this class never rewrites them.
 */
class GatewayReferenceResolver
{
    private const PATTERN = '~sofia/gateway/([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})(?=/)~i';

    /**
     * Gateway UUIDs in the order they first appear, lowercased. Gateways
     * referenced by a non-UUID name or a variable are ignored.
     *
     * @return string[]
     */
    public static function extractUuids(?string $data): array
    {
        if ($data === null || stripos($data, 'sofia/gateway/') === false) {
            return [];
        }

        preg_match_all(self::PATTERN, $data, $matches);

        return array_values(array_unique(array_map('strtolower', $matches[1])));
    }

    /**
     * Display details keyed by lowercase UUID. A UUID with no gateway row is
     * returned with missing = true.
     *
     * @param iterable<string> $uuids
     * @return array<string, array{name: ?string, account: ?string, domain_uuid: ?string, enabled: bool, missing: bool}>
     */
    public function labels(iterable $uuids): array
    {
        $uuids = collect($uuids)
            ->map(fn ($uuid) => strtolower((string) $uuid))
            ->filter()
            ->unique()
            ->values();

        if ($uuids->isEmpty()) {
            return [];
        }

        $gateways = Gateways::query()
            ->with(['domain' => function ($query) {
                $query->select('domain_uuid', 'domain_name', 'domain_description');
            }])
            ->whereIn('gateway_uuid', $uuids->all())
            ->get(['gateway_uuid', 'domain_uuid', 'gateway', 'enabled'])
            ->keyBy(fn (Gateways $gateway) => strtolower($gateway->gateway_uuid));

        return $uuids
            ->mapWithKeys(function (string $uuid) use ($gateways) {
                $gateway = $gateways->get($uuid);

                if (!$gateway) {
                    return [$uuid => ['name' => null, 'account' => null, 'domain_uuid' => null, 'enabled' => false, 'missing' => true]];
                }

                return [$uuid => [
                    'name' => $gateway->gateway,
                    // Null means a global gateway; the UI labels it.
                    'account' => $gateway->domain?->domain_description ?: $gateway->domain?->domain_name,
                    'domain_uuid' => $gateway->domain_uuid ? strtolower($gateway->domain_uuid) : null,
                    'enabled' => $gateway->getRawOriginal('enabled') === 'true',
                    'missing' => false,
                ]];
            })
            ->all();
    }

    /**
     * Gateways used by each dialplan's enabled actions, in dialplan order.
     *
     * @param iterable<string> $dialplanUuids
     * @return array<string, array<int, array{uuid: string, name: ?string, account: ?string, domain_uuid: ?string, enabled: bool, missing: bool}>>
     */
    public function gatewaysForDialplans(iterable $dialplanUuids): array
    {
        $dialplanUuids = collect($dialplanUuids)->filter()->unique()->values();

        if ($dialplanUuids->isEmpty()) {
            return [];
        }

        $details = DialplanDetails::query()
            ->toBase()
            ->whereIn('dialplan_uuid', $dialplanUuids->all())
            ->whereIn('dialplan_detail_tag', ['action', 'anti-action'])
            ->whereRaw('lower(dialplan_detail_data) like ?', ['%sofia/gateway/%'])
            ->where(function ($query) {
                $query->whereNull('dialplan_detail_enabled')
                    ->orWhere('dialplan_detail_enabled', true);
            })
            ->orderBy('dialplan_detail_group')
            ->orderBy('dialplan_detail_order')
            ->get(['dialplan_uuid', 'dialplan_detail_data']);

        $uuidsByDialplan = [];

        foreach ($details as $detail) {
            foreach (self::extractUuids($detail->dialplan_detail_data) as $uuid) {
                $uuidsByDialplan[$detail->dialplan_uuid][$uuid] = true;
            }
        }

        $labels = $this->labels(collect($uuidsByDialplan)->flatMap(fn (array $uuids) => array_keys($uuids)));

        return collect($uuidsByDialplan)
            ->map(fn (array $uuids) => collect(array_keys($uuids))
                ->map(fn (string $uuid) => ['uuid' => $uuid] + $labels[$uuid])
                ->values()
                ->all())
            ->all();
    }
}
