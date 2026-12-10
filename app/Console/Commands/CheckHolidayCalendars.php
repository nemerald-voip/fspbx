<?php

namespace App\Console\Commands;

use App\Jobs\RefreshBusinessHourCalendars;
use App\Services\HolidayCalendar;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CheckHolidayCalendars extends Command
{
    protected $signature = 'business-hours:check-calendars';
    protected $description = 'Queue a Business Hours refresh when the installed holiday calendar changes';

    public function handle(HolidayCalendar $catalog): int
    {
        $revision = $catalog->revision();
        // The updater commonly runs before migrations. Its queued job can wait for the rollout.
        $completed = Schema::hasTable('holiday_calendar_refreshes')
            ? DB::table('holiday_calendar_refreshes')->where('id', 1)->value('completed_revision')
            : null;
        if ($completed !== $revision) {
            RefreshBusinessHourCalendars::dispatch($revision);
        }

        return self::SUCCESS;
    }
}
