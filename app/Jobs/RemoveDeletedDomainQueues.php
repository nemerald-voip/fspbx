<?php

namespace App\Jobs;

use App\Models\CallCenterAgents;
use App\Models\CallCenterQueues;
use App\Models\DefaultSettings;
use App\Models\FusionCache;
use App\Services\BasicQueueService;
use App\Services\FreeswitchEslService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use RuntimeException;

class RemoveDeletedDomainQueues implements ShouldQueue
{
    use Queueable;

    public int $tries = 10;
    public int $backoff = 30;

    public function __construct(
        private string $domainName,
        private array $extensions,
        private array $agentIds,
        private bool $ha,
    ) {}

    public function handle(BasicQueueService $queues, FreeswitchEslService $esl): void
    {
        // An account name or extension can be reused before a failed cleanup is retried.
        $currentExtensions = $this->extensions ? CallCenterQueues::query()
            ->whereHas('domain', fn ($query) => $query->where('domain_name', $this->domainName))
            ->whereIn('queue_extension', $this->extensions)->pluck('queue_extension')->all() : [];
        $queueNames = array_map(fn ($ext) => $ext.'@'.$this->domainName, array_diff($this->extensions, $currentExtensions));
        $currentAgents = $this->agentIds ? CallCenterAgents::whereKey($this->agentIds)->pluck('call_center_agent_uuid')->all() : [];
        $agentIds = array_diff($this->agentIds, $currentAgents);

        try {
            $confDir = DefaultSettings::where('default_setting_category', 'switch')
                ->where('default_setting_subcategory', 'conf')->where('default_setting_name', 'dir')
                ->value('default_setting_value') ?: $this->response($esl, 'global_getvar conf_dir');
            if (! is_string($confDir) || ! str_starts_with($confDir, '/')) {
                throw new RuntimeException('Unable to locate the FreeSWITCH configuration directory.');
            }
            $queues->removeFromCallCenterXml($confDir, $queueNames, $agentIds);
            FusionCache::clearPattern('configuration:callcenter.conf*');
            $this->command($esl, 'reloadxml');

            // HA journals the model deletions and reconciles the runtime on each participating node.
            if ($this->ha) {
                return;
            }

            // Dynamic logins can create live tiers that have no configuration row.
            if ($queueNames) {
                $tiers = $this->response($esl, 'callcenter_config tier list');
                if (! is_array($tiers) && $tiers !== '+OK') {
                    throw new RuntimeException('Unexpected FreeSWITCH tier list response.');
                }
                foreach (is_array($tiers) ? $tiers : [] as $tier) {
                    if (in_array($tier['queue'], $queueNames, true)) {
                        $this->command($esl, 'callcenter_config tier del '.$this->argument($tier['queue']).' '.$this->argument($tier['agent']));
                    }
                }
            }
            foreach ($queueNames as $queueName) {
                $this->command($esl, 'callcenter_config queue unload '.$this->argument($queueName));
            }
            foreach ($agentIds as $agentId) {
                $this->command($esl, 'callcenter_config agent del '.$this->argument($agentId));
            }
        } finally {
            $esl->disconnect();
        }
    }

    private function command(FreeswitchEslService $esl, string $command): void
    {
        $result = $this->response($esl, $command);
        if (! is_string($result) || ! preg_match('/^\+?OK\b/i', $result)) {
            throw new RuntimeException("FreeSWITCH did not confirm {$command} for {$this->domainName}.");
        }
    }

    private function response(FreeswitchEslService $esl, string $command): mixed
    {
        $result = $esl->executeCommand($command, false);
        if ($result === null || (is_string($result) && str_starts_with($result, '-ERR'))) {
            throw new RuntimeException("Domain queue cleanup failed for {$this->domainName} ({$command}): ".($result ?? 'no response'));
        }
        return $result;
    }

    private function argument(string $value): string
    {
        if ($value === '' || preg_match('/[\x00-\x1f\x7f]/', $value)) {
            throw new RuntimeException('Invalid FreeSWITCH call center identifier.');
        }
        return "'".addcslashes($value, "\\'")."'";
    }
}
