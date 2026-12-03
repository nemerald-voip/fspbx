<?php

namespace App\Console\Commands\Updates;

use App\Models\SwitchVariable;
use App\Services\DialplanService;
use App\Services\SofiaProfileRuntimeService;
use App\Services\SwitchVariableService;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use RuntimeException;
use Throwable;

class Update233
{
    public function apply(): bool
    {
        try {
            $this->removeLegacyW80Link();
        } catch (Throwable $exception) {
            echo 'WARNING: Legacy W80 link cleanup failed. Continuing the update. '.$exception->getMessage()."\n";
        }

        try {
            $this->removeLegacySwitchMailer();
        } catch (Throwable $exception) {
            echo 'WARNING: Check mailer-app in FreeSWITCH switch.conf.xml. Continuing the update. '.$exception->getMessage()."\n";
        }

        try {
            $this->updateInboundFaxDialplans();
        } catch (Throwable $exception) {
            echo 'WARNING: Inbound fax cleanup setup failed. Re-save affected fax extensions to apply it. '.$exception->getMessage()."\n";
        }

        try {
            $this->installMediaTimeoutDefaults();
        } catch (Throwable $exception) {
            echo 'WARNING: FreeSWITCH media timeout setup failed. Continuing the update. '.$exception->getMessage()."\n";
            echo "In Variables, check media_timeout=1800000 and media_hold_timeout=3600000, then click Sync.\n";
            echo "Once Sync succeeds, remove any old media timeout settings from SIP Profiles.\n";
            return true;
        }

        try {
            DB::table('v_sip_profile_settings')->whereIn('sip_profile_setting_name', [
                'media_timeout', 'media_hold_timeout', 'rtp-timeout-sec', 'rtp-hold-timeout-sec',
            ])->delete();
            // Refresh the local Sofia XML without restarting any running profile.
            if (! app(SofiaProfileRuntimeService::class)->synchronize(collect(), collect())) {
                throw new RuntimeException('Unable to refresh the local Sofia configuration cache.');
            }
        } catch (Throwable $exception) {
            echo 'WARNING: SIP profile media timeout cleanup failed. Continuing the update. '.$exception->getMessage()."\n";
        }

        return true;
    }

    private function removeLegacyW80Link(): void
    {
        // Older installs linked the W80 Smarty templates into the public catalog.
        $link = public_path('resources/templates/provision/yealink/w80');
        if (! is_link($link)) {
            return;
        }

        $target = readlink($link);
        if ($target === false) {
            throw new RuntimeException("Unable to read symlink $link.");
        }
        if ($target === resource_path('provisioning/yealink/w80') && ! unlink($link)) {
            throw new RuntimeException("Unable to remove symlink $link.");
        }
    }

    private function removeLegacySwitchMailer(): void
    {
        $directory = DB::table('v_default_settings')->where([
            'default_setting_category' => 'switch',
            'default_setting_subcategory' => 'conf',
            'default_setting_name' => 'dir',
            'default_setting_enabled' => 'true',
        ])->value('default_setting_value');
        $path = rtrim($directory ?: '/etc/freeswitch', '/').'/autoload_configs/switch.conf.xml';
        if (! is_file($path)) {
            return;
        }

        $document = Update212::xml(Update212::read($path));
        $xpath = new DOMXPath($document);
        $changed = false;
        foreach ($xpath->query('/configuration/settings/param[@name="mailer-app"]') as $param) {
            $command = trim($param->getAttribute('value'));
            if (preg_match('~^(?:/\S*/)?php(?:\d+(?:\.\d+)*)?\s+(.+)$~D', $command, $match)
                && in_array($match[1], ['/var/www/fusionpbx/secure/v_mailto.php', public_path('secure/v_mailto.php')], true)) {
                $settings = $param->parentNode;
                $settings->removeChild($param);
                if (! $xpath->evaluate('boolean(param[@name="mailer-app"])', $settings)) {
                    foreach ($xpath->query('param[@name="mailer-app-args" and @value="-t"]', $settings) as $args) {
                        $settings->removeChild($args);
                    }
                }
                $changed = true;
            }
        }
        if ($changed) {
            $file = stat($path);
            Update212::atomicWrite(realpath($path), $document->saveXML(), $file['mode'] & 07777, [$file['uid'], $file['gid']]);
        }
    }

    private function updateInboundFaxDialplans(): void
    {
        $contexts = DB::transaction(function () {
            $contexts = [];
            $plans = DB::table('v_dialplans')->whereExists(function ($query) {
                $query->selectRaw('1')->from('v_fax')
                    ->whereColumn('v_fax.dialplan_uuid', 'v_dialplans.dialplan_uuid')
                    ->whereColumn('v_fax.domain_uuid', 'v_dialplans.domain_uuid');
            })->where('dialplan_xml', 'like', '%rxfax%')->lockForUpdate()
                ->lazyById(100, 'dialplan_uuid');

            foreach ($plans as $plan) {
                $document = new DOMDocument();
                if (! @$document->loadXML($plan->dialplan_xml, LIBXML_NONET)) {
                    echo "WARNING: Invalid fax dialplan XML for {$plan->dialplan_uuid}. Review this fax extension.\n";
                    continue;
                }

                $xpath = new DOMXPath($document);
                $receivers = $xpath->query('//condition/*[self::action or self::anti-action][@application="rxfax"]');
                $changed = false;
                foreach ($receivers as $receiver) {
                    $tag = $receiver->tagName;
                    if ($xpath->evaluate("boolean(preceding-sibling::{$tag}[@application='set' and starts-with(@data, 'api_on_fax_failure_fspbx=')])", $receiver)) {
                        continue;
                    }
                    $hook = $document->createElement($tag);
                    $hook->setAttribute('application', 'set');
                    $hook->setAttribute('data', 'api_on_fax_failure_fspbx=lua fax_failure.lua ${uuid}');
                    $indent = $receiver->previousSibling;
                    $receiver->parentNode->insertBefore($hook, $receiver);
                    if ($indent instanceof \DOMText && $indent->isWhitespaceInElementContent()) {
                        $receiver->parentNode->insertBefore($indent->cloneNode(), $receiver);
                    }
                    $changed = true;
                }
                if ($changed) {
                    $xml = $document->saveXML();
                    if (! str_starts_with(ltrim($plan->dialplan_xml), '<?xml ')) {
                        $xml = preg_replace('/^<\?xml [^?]*\?>\n/', '', $xml);
                    }
                    DB::table('v_dialplans')->where('dialplan_uuid', $plan->dialplan_uuid)
                        ->update(['dialplan_xml' => $xml, 'update_date' => now()]);
                }
                // A peer may already have replicated this edit while this node still has cached XML.
                if ($receivers->length > 0) {
                    $contexts[$plan->dialplan_context] = true;
                }
            }
            return array_keys($contexts);
        });

        foreach ($contexts as $context) {
            app(DialplanService::class)->clearDialplanCache($context);
        }
    }

    private function installMediaTimeoutDefaults(): void
    {
        $variables = app(SwitchVariableService::class);
        DB::transaction(fn () => $this->addMissingMediaTimeoutVariables($variables));
        $variables->syncAndReloadXml();
    }

    private function addMissingMediaTimeoutVariables(SwitchVariableService $variables): void
    {
        foreach ([
            'media_timeout' => ['1800000', 'bdfe4a57-fde4-452e-a4b2-96aab65a440e'],
            'media_hold_timeout' => ['3600000', '00c4091f-126c-4818-a057-727b31551557'],
        ] as $name => [$value, $uuid]) {
            $rows = SwitchVariable::where('var_name', $name)
                ->where(fn ($query) => $query->whereNull('var_category')->orWhere('var_category', '!=', 'Provision'));
            $hosts = $rows->pluck('var_hostname');
            if ($hosts->contains(fn ($host) => blank($host))) {
                continue;
            }

            // If this variable is managed per server, add a default only for this server.
            $hostname = $hosts->isEmpty() ? null : $variables->currentHostname();
            $rows->firstOrCreate(['var_name' => $name, 'var_hostname' => $hostname], [
                'var_uuid' => $hostname === null ? $uuid : Uuid::uuid5($uuid, $hostname)->toString(),
                'var_category' => 'Defaults', 'var_command' => 'set',
                'var_value' => $value, 'var_enabled' => 'true',
            ]);
        }
    }
}
