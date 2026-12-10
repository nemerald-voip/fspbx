<?php

namespace App\Jobs;

use App\Models\CallTranscription;
use App\Services\CallTranscription\CallTranscriptionService;
use Illuminate\Queue\Middleware\WithoutOverlapping;

class AutoTranscribeCdrJob extends TranscribeCdrJob
{
    public function middleware(): array
    {
        return [(new WithoutOverlapping($this->xmlCdrUuid))->releaseAfter(30)->expireAfter($this->timeout + 30)];
    }

    public static function alreadySubmitted(string $cdrUuid): bool
    {
        return CallTranscription::where('xml_cdr_uuid', $cdrUuid)->whereNotNull('external_id')->exists();
    }

    public function handle(CallTranscriptionService $service): void
    {
        // A worker interrupted after enqueueing can retry the same recording handoff.
        if (! self::alreadySubmitted($this->xmlCdrUuid)) {
            parent::handle($service);
        }
    }
}
