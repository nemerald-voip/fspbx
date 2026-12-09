<?php

namespace App\Services;

use App\Models\DefaultSettings;
use App\Models\DialplanDetails;
use App\Models\Dialplans;
use App\Models\Domain;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use SimpleXMLElement;

class DialplanProvisioningService
{
    /**
     * Bootstrap stock dialplans for a newly-created domain.
     *
     */
    public function bootstrapForDomain(Domain $domain): void
    {
        $templates = app(DialplanTemplateCatalog::class)->effective();
        $existing = Dialplans::where('domain_uuid', $domain->domain_uuid)->whereNotNull('app_uuid')->pluck('app_uuid')->all();
        $plans = $details = [];
        foreach ($templates as $template) {
            $this->buildFromTemplate($template->getAttributes(), $domain, $existing, $plans, $details);
        }
        $this->insertRoutes($plans, $details);
    }

    public function installShared(Domain $domain): void
    {
        foreach (app(DialplanTemplateCatalog::class)->shipped()->where('shared', true)->keys() as $filename) {
            $this->applySharedTemplate($domain, $filename);
        }
    }

    /** Release steps pass the previous shipped XML to update an existing stock route. */
    public function applySharedTemplate(Domain $domain, string $filename, ?string $previousXml = null): void
    {
        $catalog = app(DialplanTemplateCatalog::class);
        $template = $catalog->describeFile($filename, File::get(resource_path('dialplans/templates/'.$filename)));
        if (! $template['shared']) {
            throw new \InvalidArgumentException("Expected a shared dialplan in {$filename}.");
        }
        DB::transaction(function () use ($domain, $filename, $catalog, $template, $previousXml) {
            $routes = DB::table('v_dialplans')->whereNull('domain_uuid')->where('app_uuid', $template['template_key'])
                ->lockForUpdate()->get();
            $plans = $details = [];
            $this->buildFromTemplate($template, $domain, [], $plans, $details);
            $new = $plans[0];
            if ($previousXml === null && $routes->isEmpty()) {
                $new['template_signature'] = $this->signature($new, $details);
                $this->insertRoutes([$new], $details);
            } elseif ($previousXml !== null && $routes->count() === 1) {
                $live = (array) $routes->first();
                $oldPlans = $oldDetails = [];
                $this->buildFromTemplate($catalog->describeFile($filename, $previousXml), $domain, [], $oldPlans, $oldDetails);
                $liveDetails = $this->routeDetails($live['dialplan_uuid']);
                if ($this->signature($live, $liveDetails) !== $this->signature($oldPlans[0], $oldDetails)) {
                    return;
                }
                $uuid = $live['dialplan_uuid'];
                $new['dialplan_xml'] = $this->normalizeDialplanXml($new['dialplan_xml'], $uuid, $new['dialplan_name']);
                $new['dialplan_uuid'] = $uuid;
                $new['template_signature'] = $this->signature($new, $details);
                DB::table('v_dialplans')->where('dialplan_uuid', $uuid)->update($new);
                DB::table('v_dialplan_details')->where('dialplan_uuid', $uuid)->delete();
                foreach ($details as &$detail) {
                    $detail['dialplan_uuid'] = $uuid;
                }
                unset($detail);
                $this->insertRoutes([], $details);
            } else {
                return;
            }
            DB::afterCommit(fn () => app(DialplanService::class)->clearDialplanCache($new['dialplan_context']));
        });
    }

    public function deduplicateShared(): int
    {
        $groups = DB::table('v_dialplans')->select('app_uuid', 'template_signature')->whereNull('domain_uuid')
            ->whereNotNull('template_signature')->groupBy('app_uuid', 'template_signature')->havingRaw('COUNT(*) > 1')->get();
        $removed = 0;
        foreach ($groups as $group) {
            $removed += DB::transaction(function () use ($group) {
                $routes = DB::table('v_dialplans')->whereNull('domain_uuid')->where('app_uuid', $group->app_uuid)
                    ->where('template_signature', $group->template_signature)->orderBy('dialplan_uuid')->lockForUpdate()->get();
                $stock = $routes->filter(fn ($route) => $this->signature((array) $route, $this->routeDetails($route->dialplan_uuid)) === $group->template_signature);
                $duplicates = $stock->skip(1)->pluck('dialplan_uuid');
                if ($duplicates->isEmpty()) {
                    return 0;
                }
                DB::table('v_dialplan_details')->whereIn('dialplan_uuid', $duplicates)->delete();
                $count = DB::table('v_dialplans')->whereIn('dialplan_uuid', $duplicates)->delete();
                DB::afterCommit(fn () => app(DialplanService::class)->clearDialplanCache($stock->first()->dialplan_context));
                return $count;
            });
        }
        return $removed;
    }

    private function routeDetails(string $uuid): array
    {
        return DB::table('v_dialplan_details')->where('dialplan_uuid', $uuid)
            ->orderBy('dialplan_detail_group')->orderBy('dialplan_detail_order')->lockForUpdate()->get()
            ->map(fn ($row) => (array) $row)->all();
    }

    private function signature(array $plan, array $details): string
    {
        $values = [];
        foreach (['app_uuid', 'hostname', 'dialplan_context', 'dialplan_name', 'dialplan_number', 'dialplan_destination',
            'dialplan_continue', 'dialplan_order', 'dialplan_enabled', 'dialplan_description'] as $field) {
            $values[] = (string) ($plan[$field] ?? '');
        }
        // Ignore only the generated route UUID. Administrator XML edits remain significant.
        $values[] = preg_replace('/\buuid="'.preg_quote($plan['dialplan_uuid'], '/').'"/', 'uuid=""', (string) $plan['dialplan_xml'], 1);
        foreach ($details as $detail) {
            foreach (['tag', 'type', 'data', 'break', 'inline', 'group', 'order', 'enabled'] as $field) {
                $value = $detail['dialplan_detail_'.$field] ?? '';
                $values[] = $field === 'enabled' ? filter_var($value, FILTER_VALIDATE_BOOLEAN) : (string) $value;
            }
        }
        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
    }

    public function importTemplates(Domain $domain, array $xmlFiles): void
    {
        $existing = Dialplans::where(fn ($query) => $query->where('domain_uuid', $domain->domain_uuid)->orWhereNull('domain_uuid'))
            ->whereNotNull('app_uuid')->pluck('app_uuid')->all();
        $plans = $details = [];
        $catalog = app(DialplanTemplateCatalog::class);
        foreach ($xmlFiles as $file) {
            $this->buildFromTemplate($catalog->describeFile(basename($file), File::get($file)), $domain, $existing, $plans, $details);
        }
        $this->insertRoutes($plans, $details);
    }

    private function insertRoutes(array $plans, array $details): void
    {
        DB::transaction(function () use ($plans, $details) {
            Dialplans::insert($plans);
            foreach (array_chunk($details, 500) as $chunk) {
                DialplanDetails::insert($chunk);
            }
        });
    }

    /**
     * Build a dialplan + its details from a single XML template.
     * Mutates $insertDialplans and $insertDetails arrays.
     */
    protected function buildFromTemplate(
        array $template,
        Domain $domain,
        array $existingAppUuids,
        array &$insertDialplans,
        array &$insertDetails,
    ): void {
        $xmlString = $template['content'];
        if (!$xmlString) {
            throw new \UnexpectedValueException("Empty dialplan template: {$template['name']}");
        }

        $xmlString = str_replace('{v_context}', $domain->domain_name, $xmlString);
        if (str_contains($xmlString, '{v_pin_number}')) {
            $xmlString = str_replace('{v_pin_number}', $this->generateNumericPin(), $xmlString);
        }

        /** @var SimpleXMLElement|false $xml */
        $xml = simplexml_load_string($xmlString);
        if ($xml === false || $xml->getName() !== 'extension') {
            throw new \UnexpectedValueException("Invalid dialplan extension: {$template['name']}");
        }

        $dialplan = json_decode(json_encode($xml), true);

        $attrs = $dialplan['@attributes'] ?? [];
        $appUuid = $template['template_key'];

        // Same behavior as Fusion: skip if this app_uuid already exists for domain/global
        if ($appUuid && in_array($appUuid, $existingAppUuids, true)) {
            return;
        }

        // Global dialplans don't belong to a specific domain_uuid
        $dialplanGlobal  = !empty($attrs['global']) && $attrs['global'] === 'true';
        $dialplanContext = $attrs['context'] ?? 'default';
        $dialplanContext = str_replace('${domain_name}', $domain->domain_name, $dialplanContext);

        $domainUuid   = $dialplanGlobal ? null : $domain->domain_uuid;
        $dialplanUuid = (string) Str::uuid();

        // Build dialplan row (IMPORTANT: dialplan_xml must be FusionPBX-style)
        $insertDialplans[] = [
            'dialplan_uuid'        => $dialplanUuid,
            'domain_uuid'          => $domainUuid,
            'app_uuid'             => $appUuid,
            'dialplan_name'        => trim($attrs['name'] ?? '') !== '' ? $attrs['name'] : $template['name'],
            'dialplan_number'      => $attrs['number'] ?? null,
            'dialplan_context'     => $dialplanContext,
            'dialplan_destination' => $attrs['destination'] ?? null,
            'dialplan_continue'    => $attrs['continue'] ?? null,
            'dialplan_order'       => $template['dialplan_order'],
            'dialplan_enabled'     => $attrs['enabled'] ?? 'true',
            'dialplan_description' => $attrs['description'] ?? null,
            'dialplan_xml'         => $this->normalizeDialplanXml($xmlString, $dialplanUuid, $template['name']),
        ];

        // Ensure the condition array is uniform
        if (!empty($dialplan['condition']) && empty($dialplan['condition'][0])) {
            $tmp = $dialplan['condition'];
            unset($dialplan['condition']);
            $dialplan['condition'][0] = $tmp;
        }

        // Build details rows
        $group = 0;
        $order = 5;

        if (isset($dialplan['condition']) && is_array($dialplan['condition'])) {
            foreach ($dialplan['condition'] as $cond) {
                $condAttrs = $cond['@attributes'] ?? [];

                $insertDetails[] = [
                    'dialplan_detail_uuid'    => (string) Str::uuid(),
                    'domain_uuid'             => $domainUuid,
                    'dialplan_uuid'           => $dialplanUuid,
                    'dialplan_detail_tag'     => 'condition',
                    'dialplan_detail_order'   => $order,
                    'dialplan_detail_type'    => $condAttrs['field'] ?? null,
                    'dialplan_detail_data'    => $condAttrs['expression'] ?? null,
                    'dialplan_detail_break'   => $condAttrs['break'] ?? null,
                    'dialplan_detail_inline'  => null,
                    'dialplan_detail_group'   => $group,
                    'dialplan_detail_enabled' => $condAttrs['enabled'] ?? 'true',
                ];

                $order += 5;

                // Normalize action/anti-action arrays
                if (!empty($cond['action']) && empty($cond['action'][0])) {
                    $tmp = $cond['action'];
                    unset($cond['action']);
                    $cond['action'][0] = $tmp;
                }
                if (!empty($cond['anti-action']) && empty($cond['anti-action'][0])) {
                    $tmp = $cond['anti-action'];
                    unset($cond['anti-action']);
                    $cond['anti-action'][0] = $tmp;
                }

                // Actions
                if (!empty($cond['action']) && is_array($cond['action'])) {
                    foreach ($cond['action'] as $act) {
                        $actAttrs = $act['@attributes'] ?? [];

                        $insertDetails[] = [
                            'dialplan_detail_uuid'    => (string) Str::uuid(),
                            'domain_uuid'             => $domainUuid,
                            'dialplan_uuid'           => $dialplanUuid,
                            'dialplan_detail_tag'     => 'action',
                            'dialplan_detail_order'   => $order,
                            'dialplan_detail_type'    => $actAttrs['application'] ?? null,
                            'dialplan_detail_data'    => $actAttrs['data'] ?? null,
                            'dialplan_detail_break'   => null,
                            'dialplan_detail_inline'  => $actAttrs['inline'] ?? null,
                            'dialplan_detail_group'   => $group,
                            'dialplan_detail_enabled' => $actAttrs['enabled'] ?? 'true',
                        ];

                        $order += 5;
                    }
                }

                // Anti-actions
                if (!empty($cond['anti-action']) && is_array($cond['anti-action'])) {
                    foreach ($cond['anti-action'] as $act) {
                        $actAttrs = $act['@attributes'] ?? [];

                        $insertDetails[] = [
                            'dialplan_detail_uuid'    => (string) Str::uuid(),
                            'domain_uuid'             => $domainUuid,
                            'dialplan_uuid'           => $dialplanUuid,
                            'dialplan_detail_tag'     => 'anti-action',
                            'dialplan_detail_order'   => $order,
                            'dialplan_detail_type'    => $actAttrs['application'] ?? null,
                            'dialplan_detail_data'    => $actAttrs['data'] ?? null,
                            'dialplan_detail_break'   => null,
                            'dialplan_detail_inline'  => $actAttrs['inline'] ?? null,
                            'dialplan_detail_group'   => $group,
                            'dialplan_detail_enabled' => $actAttrs['enabled'] ?? 'true',
                        ];

                        $order += 5;
                    }
                }

                // Increment group if there were any actions
                if (!empty($cond['action']) || !empty($cond['anti-action'])) {
                    $group++;
                }

                // Step order for next condition
                $order += 5;
            }
        }
    }

    /**
     * Very simple numeric PIN generator to mirror generate_password() for digits.
     */
    protected function generateNumericPin(int $length = 8): string
    {
        $digits = '';
        for ($i = 0; $i < $length; $i++) {
            $digits .= random_int(0, 9);
        }
        return $digits;
    }

    /**
     * Normalize template XML into dialplan_xml:
     */
    protected function normalizeDialplanXml(string $xmlString, string $dialplanUuid, string $fallbackName): string
    {
        $xmlString = preg_replace('/^<\?xml[^>]*\?>\s*/', '', $xmlString);
        $xmlString = trim($xmlString);

        if ($xmlString === '') {
            return '';
        }

        $dom = new \DOMDocument('1.0', 'UTF-8');
        $dom->preserveWhiteSpace = false;
        $dom->formatOutput = true;

        // Suppress warnings for slightly imperfect templates
        if (!@$dom->loadXML($xmlString)) {
            return $xmlString; // fallback (better than breaking inserts)
        }

        $xpath = new \DOMXPath($dom);

        // Remove any node with enabled="false" (actions, conditions, etc.)
        foreach ($xpath->query('//*[@enabled="false" and parent::*]') as $node) {
            $node->parentNode?->removeChild($node);
        }

        // Strip enabled="true" attributes (optional but matches FusionPBX dialplan_xml style)
        foreach ($xpath->query('//*[@enabled="true"]') as $node) {
            if ($node instanceof \DOMElement) {
                $node->removeAttribute('enabled');
            }
        }

        // Find the <extension> root element
        $extension = $xpath->query('/extension')->item(0);

        if ($extension instanceof \DOMElement) {
            if (trim($extension->getAttribute('name')) === '') {
                $extension->setAttribute('name', $fallbackName);
            }
            // Force uuid
            $extension->setAttribute('uuid', $dialplanUuid);

            // Remove template/meta attrs Fusion doesn't store on <extension>
            foreach (['number', 'context', 'app_uuid', 'order', 'destination', 'global', 'enabled'] as $attr) {
                if ($extension->hasAttribute($attr)) {
                    $extension->removeAttribute($attr);
                }
            }

            // Keep only name/continue/uuid on extension
            $allowed = ['name', 'continue', 'uuid'];
            $toRemove = [];
            foreach ($extension->attributes as $attrNode) {
                if (!in_array($attrNode->nodeName, $allowed, true)) {
                    $toRemove[] = $attrNode->nodeName;
                }
            }
            foreach ($toRemove as $attrName) {
                $extension->removeAttribute($attrName);
            }
        }

        // Ensure every <action> and <anti-action> has data="" attribute (Fusion-style)
        foreach ($xpath->query('//action | //anti-action') as $node) {
            if ($node instanceof \DOMElement) {
                if (!$node->hasAttribute('data')) {
                    $node->setAttribute('data', '');
                }
            }
        }

        // Return without XML declaration
        $out = $dom->saveXML($dom->documentElement);
        return trim($out ?: '');
    }

    public function ensureSwitchDirectories(string $domainName): void
    {
        // recordings base dir
        $recordingsDir = DefaultSettings::where('default_setting_category', 'switch')
            ->where('default_setting_subcategory', 'recordings')
            ->where('default_setting_name', 'dir')
            ->pluck('default_setting_value')
            ->first();

        if ($recordingsDir) {
            $path = rtrim($recordingsDir, '/') . '/' . $domainName;
            if (!File::exists($path)) {
                File::makeDirectory($path, 0770, true);
            }
        }

        // voicemail base dir (…/voicemail/default/{domain})
        $voicemailDir = DefaultSettings::where('default_setting_category', 'switch')
            ->where('default_setting_subcategory', 'voicemail')
            ->where('default_setting_name', 'dir')
            ->pluck('default_setting_value')
            ->first();

        if ($voicemailDir) {
            $path = rtrim($voicemailDir, '/') . '/default/' . $domainName;
            if (!File::exists($path)) {
                File::makeDirectory($path, 0770, true);
            }
        }
    }
}
