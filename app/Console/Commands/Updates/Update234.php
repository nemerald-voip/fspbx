<?php

namespace App\Console\Commands\Updates;

use App\Models\Dialplans;
use App\Models\FusionCache;
use App\Services\DialplanService;
use App\Services\FreeswitchEslService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;
use RuntimeException;
use Throwable;

class Update234
{
    private const APP_UUID = '43539dd3-d555-4498-835a-3245a0b184ca';
    private const TEMPLATE = 'app/dialplans/resources/switch/conf/dialplan/050_user_record.xml';

    public function apply(): bool
    {
        try {
            // Dynamic Routes already have their own entry in routing menus.
            if (Schema::hasTable('dynamic_routes')) {
                DB::table('v_dialplans')->where('dialplan_destination', 'true')
                    ->whereExists(function ($query) {
                        $query->selectRaw('1')->from('dynamic_routes')
                            ->whereColumn('dynamic_routes.dialplan_uuid', 'v_dialplans.dialplan_uuid')
                            ->whereColumn('dynamic_routes.domain_uuid', 'v_dialplans.domain_uuid');
                    })
                    ->update(['dialplan_destination' => 'false']);
            }

            $file = public_path(self::TEMPLATE);
            $response = Http::get('https://raw.githubusercontent.com/nemerald-voip/fusionpbx/master/'.self::TEMPLATE);
            if (! $response->successful()) {
                echo "Error downloading 050_user_record.xml. Status Code: {$response->status()}\n";
                return false;
            }
            File::ensureDirectoryExists(dirname($file));
            if (File::put($file, $response->body()) === false) {
                throw new RuntimeException("Unable to write {$file}.");
            }
            echo "050_user_record.xml file downloaded and replaced successfully.\n";

            $service = app(DialplanService::class);
            $details = $service->normalizedDetails([
                ['dialplan_detail_tag' => 'condition', 'dialplan_detail_order' => 5],
                ['dialplan_detail_tag' => 'action', 'dialplan_detail_type' => 'lua',
                    'dialplan_detail_data' => 'extension_recording.lua prepare', 'dialplan_detail_inline' => 'true', 'dialplan_detail_order' => 10],
            ]);
            $recordingPlans = Dialplans::query()->where('app_uuid', self::APP_UUID);
            (clone $recordingPlans)->select('dialplan_uuid')->chunkById(100, function ($batch) use ($recordingPlans, $service, $details) {
                DB::transaction(function () use ($batch, $recordingPlans, $service, $details) {
                    $plans = (clone $recordingPlans)->whereKey($batch->modelKeys())->orderBy('dialplan_uuid')->lockForUpdate()->get();
                    foreach ($plans as $plan) {
                        $plan->dialplan_name = 'user_record';
                        $plan->dialplan_number = '';
                        $plan->dialplan_destination = null;
                        $plan->dialplan_continue = 'true';
                        $plan->dialplan_order = 50;
                        $plan->dialplan_xml = $service->buildXml($plan, $details);
                        $plan->update_date = now();
                        $plan->save();
                        $plan->dialplan_details()->delete();
                        foreach ($details as $row) {
                            // Each rule has one condition and one action. Keep their IDs stable on retries.
                            $row['dialplan_detail_uuid'] = Uuid::uuid5($plan->dialplan_uuid, $row['dialplan_detail_tag'])->toString();
                            $row['domain_uuid'] = $plan->domain_uuid;
                            $plan->dialplan_details()->create($row);
                        }
                        DB::afterCommit(fn () => $this->clearCache("dialplan:{$plan->dialplan_context}",
                            fn () => $service->clearDialplanCache($plan->dialplan_context)));
                    }
                });
            }, 'dialplan_uuid');

            $this->clearCache('configuration:callcenter.conf*', fn () => FusionCache::clearPattern('configuration:callcenter.conf*'));
            $api = app(FreeswitchEslService::class)->connection();
            $command = static function (string $cmd) use ($api): string {
                $body = trim((string) $api->api($cmd)?->getBody());
                if ($body === '' || str_starts_with($body, '-ERR')) {
                    throw new RuntimeException('FreeSWITCH rejected '.strtok($cmd, ' ').'.');
                }
                return $body;
            };
            $command('reloadxml');
            if ($command('module_exists mod_callcenter') === 'true') {
                $this->refreshContacts($command);
            }
            return true;
        } catch (Throwable $error) {
            echo 'Update 2.3.4 failed: '.$error->getMessage()."\n";
            return false;
        }
    }

    private function clearCache(string $key, callable $clear): void
    {
        if (rescue($clear, false) === false) {
            echo "WARNING: Could not clear FreeSWITCH cache {$key}. Continuing the update. Clear this cache manually later.\n";
        }
    }

    private function refreshContacts(callable $command): void
    {
        // Change only the stock hook in the running agent contact. An agent
        // reload can reapply default status and take a logged-in agent offline.
        $lines = explode("\n", $command('callcenter_config agent list'));
        $columns = array_flip(explode('|', array_shift($lines)));
        $suffix = preg_quote('/archive/${strftime(%Y)}/${strftime(%b)}/${strftime(%d)}/${uuid}.${record_ext}', '~');
        foreach ($lines as $line) {
            $fields = explode('|', $line);
            if (count($fields) !== count($columns)) {
                continue;
            }
            $id = $fields[$columns['name'] ?? -1] ?? '';
            $contact = $fields[$columns['contact'] ?? -1] ?? '';
            if (! Str::isUuid($id) || ! preg_match("~,execute_on_pre_bridge='record_session (/[^'\r\n]+{$suffix})'~", $contact, $match)) {
                continue;
            }
            $replacement = ",fspbx_agent_record_file='{$match[1]}',execute_on_pre_bridge_fspbx_agent_recording='lua extension_recording.lua agent'";
            $updated = str_replace($match[0], $replacement, $contact);
            $argument = "'".str_replace(['\\', "'"], ['\\\\', "\\'"], $updated)."'";
            $command("callcenter_config agent set contact {$id} {$argument}");
        }
    }
}
