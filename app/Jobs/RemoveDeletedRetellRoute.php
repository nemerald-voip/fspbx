<?php

namespace App\Jobs;

use App\Exceptions\AiProviderException;
use App\Models\AiAgent;
use App\Services\RetellApiClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

class RemoveDeletedRetellRoute implements ShouldQueue
{
    use Queueable;

    public int $tries = 8;
    public array $backoff = [15, 60, 300, 3600];

    public function __construct(public string $agentUuid) {}

    public function handle(RetellApiClient $retell): void
    {
        // provision() imports this UUID as the route. A retry must preserve a binding now in use.
        if (AiAgent::where('provider', 'retell')->where(fn ($query) => $query
            ->where('ai_agent_uuid', $this->agentUuid)->orWhere('provider_phone_number', $this->agentUuid))->exists()) {
            return;
        }
        $route = (new AiAgent)->forceFill(['ai_agent_uuid' => $this->agentUuid, 'provider' => 'retell']);
        try {
            $retell->delete($route);
        } catch (AiProviderException $e) {
            if (! $e->isNotFound()) {
                throw $e;
            }
        }
    }
}
