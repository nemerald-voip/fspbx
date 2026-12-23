<?php

namespace App\Services;

use App\Models\Bridge;
use App\Models\DialplanDetails;
use App\Models\Dialplans;
use App\Models\Domain;
use App\Models\Extensions;
use App\Models\Gateways;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OutboundRouteCopyService
{
    private const AUDIT_FIELDS = ['insert_user', 'insert_date', 'update_user', 'update_date'];

    public function __construct(private DialplanService $dialplans) {}

    public function destinations(): Builder
    {
        return Domain::query()
            ->where('domain_enabled', 'true')
            ->where('domain_uuid', '<>', session('domain_uuid'))
            ->whereNotIn('domain_name', ['', 'public', 'global', '${domain_name}'])
            ->when(! userCheckPermission('domain_all'), fn ($query) => $query
                ->whereIn('domain_uuid', collect(session('domains', []))->pluck('domain_uuid')));
    }

    public function copy(array $ids, string $targetUuid): array
    {
        return DB::transaction(function () use ($ids, $targetUuid) {
            // Serialize repeated submissions for this destination before checking for duplicates.
            $target = $this->destinations()->whereKey($targetUuid)->lockForUpdate()->first();
            abort_unless($target, 403, __('Domain access denied.'));

            $routes = Dialplans::query()
                ->where('app_uuid', OutboundRouteService::APP_UUID)
                ->whereRaw("trim(dialplan_enabled) <> ''")
                ->where(function ($query) {
                    $query->where('domain_uuid', session('domain_uuid'));
                    if (userCheckPermission('dialplan_domain')) {
                        $query->orWhereNull('domain_uuid');
                    }
                })
                ->whereKey($ids)
                ->with('dialplan_details')
                ->sharedLock()
                ->get();
            abort_unless($routes->count() === count($ids), 404, __('Selected outbound routes were not found.'));

            $existing = Dialplans::query()
                ->where('app_uuid', OutboundRouteService::APP_UUID)
                ->where('domain_uuid', $target->domain_uuid)
                ->where('dialplan_context', $target->domain_name)
                ->with('dialplan_details')
                ->get();
            $seen = [];
            foreach ($existing as $route) {
                $seen[$this->signature($route)] = true;
            }

            $copies = [];
            foreach ($routes as $route) {
                [$copy, $actions] = $this->prepareCopy($route, $target);
                $signature = $this->signature($copy);
                if (! isset($seen[$signature])) {
                    $copies[] = [$copy, $actions];
                    $seen[$signature] = true;
                }
            }

            $this->validateDependencies($copies, $target);
            foreach ($copies as [$copy]) {
                $copy->save();
                $copy->dialplan_details()->saveMany($copy->dialplan_details);
            }
            if ($copies) {
                DB::afterCommit(fn () => $this->dialplans->clearDialplanCache($target->domain_name));
            }

            return [
                'count' => count($copies),
                'skipped' => count($ids) - count($copies),
                'domain' => $target->domain_description ?: $target->domain_name,
            ];
        });
    }

    /** @return array{Dialplans, string[]} */
    private function prepareCopy(Dialplans $route, Domain $target): array
    {
        $copy = $route->replicate([...self::AUDIT_FIELDS, 'template_signature'])->unsetRelations();
        $copy->dialplan_uuid = (string) Str::uuid();
        $copy->domain_uuid = $target->domain_uuid;
        $copy->dialplan_context = $target->domain_name;
        $copy->insert_date = now();
        $copy->insert_user = session('user_uuid');

        // XML-mode saves leave the builder rows untouched. Copy both representations independently.
        $xml = (string) $route->dialplan_xml;
        if (stripos($xml, '<!DOCTYPE') !== false || $this->dialplans->validateXml($xml)) {
            $this->reject($route, __('Check the dialplan XML before copying.'));
        }
        $document = new DOMDocument();
        $document->loadXML(trim($xml), LIBXML_NONET);
        $document->documentElement->setAttribute('uuid', $copy->dialplan_uuid);
        $actions = [];
        foreach ((new DOMXPath($document))->query('//action | //anti-action | //condition | //regex') as $node) {
            $action = $node->hasAttribute('application');
            $key = $action ? 'data' : 'expression';
            if ($node->hasAttribute($key)) {
                $type = $node->getAttribute($action ? 'application' : 'field');
                $data = $node->getAttribute($key);
                $mapped = $this->mapContext($route, $target, $type, $data);
                if ($mapped !== $data) {
                    $node->setAttribute($key, $mapped);
                }
                if ($action) {
                    $actions[] = $mapped;
                }
            }
        }
        $copy->dialplan_xml = $document->saveXML($document->documentElement);

        $details = $route->dialplan_details->map(function (DialplanDetails $detail) use ($route, $target, $copy) {
            if ($detail->domain_uuid && $detail->domain_uuid !== $route->domain_uuid) {
                $this->reject($route, __('Check the domain of the dialplan details before copying.'));
            }
            $row = $detail->replicate(self::AUDIT_FIELDS);
            $row->domain_uuid = $target->domain_uuid;
            $row->insert_user = $copy->insert_user;
            $row->insert_date = $copy->insert_date;
            $row->dialplan_detail_data = $this->mapContext($route, $target, $row->dialplan_detail_type, $row->dialplan_detail_data);

            return $row;
        });
        $copy->setRelation('dialplan_details', $details);

        return [$copy, $actions];
    }

    private function mapContext(Dialplans $route, Domain $target, ?string $type, ?string $data): ?string
    {
        if ($data === null || ! $route->domain_uuid) {
            return $data;
        }

        $source = session('domain_name');
        if (in_array($type, ['set', 'export'], true)) {
            if ($data === 'domain_uuid='.$route->domain_uuid) {
                return 'domain_uuid='.$target->domain_uuid;
            }
            if ($data === 'domain_name='.$source) {
                return 'domain_name='.$target->domain_name;
            }
        }
        if ($type === 'transfer' && str_ends_with($data, ' XML '.$source)) {
            return substr($data, 0, -strlen($source)).$target->domain_name;
        }
        if (in_array($type, ['context', '${domain_name}', '${domain_uuid}'], true)) {
            [$from, $to] = $type === '${domain_uuid}'
                ? [$route->domain_uuid, $target->domain_uuid]
                : [$source, $target->domain_name];
            if ($data === $from) {
                return $to;
            }
            if ($data === '^'.$from.'$' || $data === '^'.preg_quote($from).'$') {
                return '^'.preg_quote($to).'$';
            }
        }

        // Do not blindly replace a domain inside custom expressions, dial strings or SIP headers.
        if (stripos($data, $route->domain_uuid) !== false || preg_match('~(?<![\w.-])'.preg_quote($source, '~').'(?![\w.-])~i', $data)) {
            $this->reject($route, __('Review hard-coded references to the source domain before copying.'));
        }

        return $data;
    }

    private function signature(Dialplans $route): string
    {
        $document = new DOMDocument();
        $document->preserveWhiteSpace = false;
        $xml = (string) $route->dialplan_xml;
        if ($xml !== '' && stripos($xml, '<!DOCTYPE') === false && @$document->loadXML($xml, LIBXML_NONET)) {
            $document->documentElement->removeAttribute('uuid');
            $xml = $document->C14N();
        }

        // Exclude generated identities and audit data. Disabled builder rows are part of a route too.
        $settings = $route->only(['hostname', 'dialplan_name', 'dialplan_number', 'dialplan_destination',
            'dialplan_continue', 'dialplan_order', 'dialplan_enabled', 'dialplan_description']);
        $details = $route->dialplan_details->map(fn (DialplanDetails $row) => collect($row->getAttributes())
            ->except([...self::AUDIT_FIELDS, 'domain_uuid', 'dialplan_uuid', 'dialplan_detail_uuid'])
            ->sortKeys()->all())->sort()->values()->all();

        return hash('sha256', serialize([$settings, $xml, $details]));
    }

    private function validateDependencies(array $copies, Domain $target): void
    {
        $gateways = $bridges = $ports = [];
        foreach ($copies as [$copy, $actions]) {
            $details = $copy->dialplan_details->whereIn('dialplan_detail_tag', ['action', 'anti-action']);
            foreach ($details->pluck('dialplan_detail_data')->merge($actions)->filter()->unique() as $data) {
                $ids = GatewayReferenceResolver::extractUuids($data);
                preg_match_all('~sofia/gateway/([^/\s]*)~i', $data, $matches);
                foreach ($matches[1] as $id) {
                    if (! in_array(strtolower($id), $ids, true)) {
                        $this->reject($copy, __('Check the gateway reference before copying.'));
                    }
                    $gateways[strtolower($id)] = $copy;
                }
                if (preg_match('~\bbridge\.lua\s+(\S+)~i', $data, $match)) {
                    if (! Str::isUuid($match[1])) {
                        $this->reject($copy, __('Check the saved Bridge before copying.'));
                    }
                    $bridges[strtolower($match[1])] = $copy;
                }
                preg_match_all('~sofia_contact\(\*/(\d+)@\$\{domain_name\}\)~', $data, $matches);
                foreach ($matches[1] as $port) {
                    $ports[$port] = $copy;
                }
            }
        }

        if ($gateways) {
            $available = Gateways::query()->whereKey(array_keys($gateways))->where('enabled', 'true')
                ->when(! userCheckPermission('outbound_route_any_gateway'), fn ($query) => $query->where('domain_uuid', $target->domain_uuid))
                ->pluck('gateway_uuid')->all();
            if ($missing = array_diff(array_keys($gateways), $available)) {
                $this->reject($gateways[reset($missing)], __('A gateway is missing, disabled or unavailable to you in the target domain.'));
            }
        }
        if ($bridges) {
            $available = userCheckPermission('bridge_view') ? Bridge::query()->whereKey(array_keys($bridges))
                ->where('domain_uuid', $target->domain_uuid)->where('bridge_enabled', 'true')
                ->where('bridge_destination', '<>', '')->pluck('bridge_uuid')->all() : [];
            if ($missing = array_diff(array_keys($bridges), $available)) {
                $this->reject($bridges[reset($missing)], __('A saved Bridge is unavailable in the target domain.'));
            }
        }
        if ($ports) {
            $available = userCheckPermission('extension_view') ? Extensions::query()->where('domain_uuid', $target->domain_uuid)
                ->where('user_context', 'public')->where('enabled', 'true')->whereIn('extension', array_keys($ports))->pluck('extension')->all() : [];
            if ($missing = array_diff(array_keys($ports), $available)) {
                $this->reject($ports[reset($missing)], __('FXO port :port is unavailable in the target domain.', ['port' => reset($missing)]));
            }
        }
    }

    private function reject(Dialplans $route, string $reason): never
    {
        throw ValidationException::withMessages([
            'target_domain_uuid' => __('Cannot copy :route. :reason', ['route' => $route->dialplan_name, 'reason' => $reason]),
        ]);
    }
}
