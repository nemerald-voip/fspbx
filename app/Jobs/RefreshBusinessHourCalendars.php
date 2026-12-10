<?php

namespace App\Jobs;

use App\Http\Controllers\BusinessHoursController;
use App\Models\BusinessHour;
use App\Models\Domain;
use App\Models\FusionCache;
use App\Services\FreeswitchEslService;
use App\Services\Ha\ActiveNodeResolver;
use App\Services\HolidayCalendar;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class RefreshBusinessHourCalendars implements ShouldQueue, ShouldBeUniqueUntilProcessing
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $uniqueFor = 600;
    public int $timeout = 240;
    public int $maxExceptions = 5;
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(public string $revision)
    {
        $this->onConnection('scheduled-jobs')->onQueue('scheduled-jobs');
    }

    public function uniqueId(): string
    {
        return $this->revision;
    }

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addDay();
    }

    private function waitForRollout(): void
    {
        $this->release(min(1800, 30 * (2 ** min(6, $this->attempts()))));
    }

    public function handle(HolidayCalendar $catalog, ActiveNodeResolver $owner, BusinessHoursController $renderer): void
    {
        if ($this->revision !== $catalog->revision()) {
            return;
        }
        if (! $catalog->storageReady()) {
            $this->waitForRollout();
            return;
        }
        $state = DB::table('holiday_calendar_refreshes')->where('id', 1)->first();
        if ($state?->completed_revision === $this->revision) {
            return;
        }

        $execution = $owner->claimExecution('business-hours', 'holiday-calendars', 300);
        if (! $execution) {
            $this->waitForRollout();
            return;
        }

        try {
            $state = DB::table('holiday_calendar_refreshes')->where('id', 1)->first();
            if ($state?->revision !== $this->revision) {
                $owner->withExecution($execution, function () {
                    DB::table('holiday_calendar_refreshes')->updateOrInsert(['id' => 1], [
                        'revision' => $this->revision, 'completed_revision' => null,
                        'cursor' => null, 'scanned' => false, 'failed' => null,
                    ]);
                });
            }
            $state = DB::table('holiday_calendar_refreshes')->where('id', 1)->first();
            $failed = json_decode($state->failed ?? '[]', true, flags: JSON_THROW_ON_ERROR);
            $pendingContexts = json_decode($state->pending_contexts ?? '[]', true, flags: JSON_THROW_ON_ERROR);
            $ids = $state->scanned ? array_slice($failed, 0, 25) : BusinessHour::query()
                ->when($state->cursor, fn ($query, $cursor) => $query->where('uuid', '>', $cursor))
                ->orderBy('uuid')->limit(25)->pluck('uuid')->all();

            foreach ($ids as $id) {
                try {
                    $pendingContexts = $owner->withExecution($execution, function () use ($id, $renderer, $catalog, $pendingContexts) {
                        $schedule = BusinessHour::whereKey($id)->lockForUpdate()->first();
                        if (! $schedule) {
                            return $pendingContexts;
                        }
                        $domainName = Domain::whereKey($schedule->domain_uuid)->value('domain_name');
                        if (! $domainName) {
                            throw new RuntimeException('Business Hours account is missing.');
                        }
                        $schedule->load(['periods.target', 'holidays.target', 'after_hours_target']);
                        $context = $renderer->persistDialplan($schedule, $domainName, true, $catalog);
                        if ($context !== null && ! in_array($context, $pendingContexts, true)) {
                            // Commit the cache work with the XML so a worker restart can finish it.
                            $pendingContexts[] = $context;
                            DB::table('holiday_calendar_refreshes')->where('id', 1)->update([
                                'pending_contexts' => json_encode($pendingContexts, JSON_THROW_ON_ERROR),
                            ]);
                        }
                        return $pendingContexts;
                    });
                    $failed = array_values(array_diff($failed, [$id]));
                } catch (Throwable $error) {
                    if ($error->getCode() === 409) {
                        throw $error;
                    }
                    // Keep the previous XML. Rotate failures so one invalid destination cannot starve other schedules.
                    $failed = [...array_diff($failed, [$id]), $id];
                    logger()->error('Business Hours calendar rebuild failed', ['uuid' => $id, 'exception' => $error]);
                }
            }

            $scanned = $state->scanned || count($ids) < 25;
            $this->clearChangedContexts($pendingContexts);
            $owner->withExecution($execution, function () use ($scanned, $state, $ids, $failed) {
                DB::table('holiday_calendar_refreshes')->where('id', 1)->update([
                    'cursor' => $state->scanned || ! $ids ? $state->cursor : end($ids),
                    'scanned' => $scanned, 'failed' => json_encode(array_values($failed), JSON_THROW_ON_ERROR),
                    'pending_contexts' => null,
                    'completed_revision' => $scanned && ! $failed ? $this->revision : null,
                ]);
            });
        } catch (Throwable $error) {
            $owner->finishExecution($execution, 'failed', $error->getMessage());
            throw $error;
        }
        $owner->finishExecution($execution, $scanned && $failed ? 'failed' : 'completed',
            $scanned && $failed ? count($failed).' schedules pending retry.' : null);

        if (! $scanned) {
            self::dispatch($this->revision);
            return;
        }
        if ($failed) {
            throw new RuntimeException(count($failed).' Business Hours schedules still require a calendar rebuild.');
        }
    }

    private function clearChangedContexts(array $contexts): void
    {
        if (! $contexts) {
            return;
        }
        foreach ($contexts as $context) {
            FusionCache::clearDialplanContext($context);
        }
        $esl = app(FreeswitchEslService::class);
        $reply = $esl->isConnected() ? $esl->executeCommand('reloadxml') : null;
        if (! is_string($reply) || ! preg_match('/^\+?OK\b/i', $reply)) {
            throw new RuntimeException('FreeSWITCH did not confirm the Business Hours reload.');
        }
    }
}
