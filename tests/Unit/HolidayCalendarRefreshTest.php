<?php

namespace Tests\Unit;

use App\Http\Controllers\BusinessHoursController;
use App\Jobs\RefreshBusinessHourCalendars;
use App\Models\BusinessHour;
use App\Models\BusinessHourHoliday;
use App\Models\BusinessHourPeriod;
use App\Models\DefaultSettings;
use App\Models\Dialplans;
use App\Models\ScheduledJobExecution;
use App\Services\FrontendAssets;
use App\Services\FreeswitchEslService;
use App\Services\Ha\ActiveNodeResolver;
use App\Services\HolidayCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Bus\UniqueLock;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class HolidayCalendarRefreshTest extends TestCase
{
    private int $year;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'cache.default' => 'array']);
        DB::purge('sqlite');
        $directory = (new FrontendAssets)->holidayCalendarDirectory();
        $this->year = json_decode(file_get_contents($directory.'/manifest.json'), true)['first_year'];
        CarbonImmutable::setTestNow($this->year.'-06-01 12:00 UTC');
        Bus::fake();

        foreach ([new BusinessHour, new BusinessHourHoliday, new BusinessHourPeriod, new Dialplans, new DefaultSettings] as $model) {
            Schema::create($model->getTable(), function (Blueprint $table) use ($model) {
                $table->uuid($model->getKeyName())->primary()->default(DB::raw('(lower(hex(randomblob(16))))'));
                foreach (array_diff($model->getFillable(), [$model->getKeyName(), 'calendar']) as $column) {
                    $table->text($column)->nullable();
                }
                $table->timestamps();
            });
        }
        Schema::create('v_domains', function (Blueprint $table) {
            $table->uuid('domain_uuid')->primary();
            $table->string('domain_name');
        });
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function migrate(): void
    {
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_12_09_220000_add_business_hour_calendars.php',
            '--database' => 'sqlite', '--force' => true])->assertSuccessful();
    }

    public function test_reapplying_calendar_migration_preserves_data_and_finishes_partial_setup(): void
    {
        $migration = require database_path('migrations/2026_12_09_220000_add_business_hour_calendars.php');
        $selection = json_encode(['country' => 'US', 'mode' => 'all'], JSON_THROW_ON_ERROR);
        Schema::table('business_hour_holidays', fn (Blueprint $table) => $table->json('calendar')->nullable());
        DB::table('business_hour_holidays')->insert(['calendar' => $selection]);
        $migration->up();

        $checkpoint = ['id' => 1, 'revision' => 'in-progress', 'pending_contexts' => json_encode(['office.test'], JSON_THROW_ON_ERROR)];
        DB::table('holiday_calendar_refreshes')->insert($checkpoint);
        $migration->up();
        $this->assertDatabaseHas('business_hour_holidays', ['calendar' => $selection]);
        $this->assertDatabaseHas('holiday_calendar_refreshes', $checkpoint);

        $migration->down();
        $migration->down();
        $this->assertFalse(Schema::hasColumn('business_hour_holidays', 'calendar'));
        $this->assertFalse(Schema::hasTable('holiday_calendar_refreshes'));
        $this->assertDatabaseCount('business_hour_holidays', 1);
        Bus::assertNothingDispatched();
    }

    private function owner(): ActiveNodeResolver
    {
        $owner = Mockery::mock(ActiveNodeResolver::class);
        $owner->shouldReceive('claimExecution')->andReturn(new ScheduledJobExecution);
        $owner->shouldReceive('withExecution')->andReturnUsing(fn ($execution, $write) => DB::transaction($write));
        $owner->shouldReceive('finishExecution');
        return $owner;
    }

    private function schedule(string $timezone, bool $enabled = true): BusinessHour
    {
        $domain = (string) Str::uuid();
        $name = $domain.'.test';
        DB::table('v_domains')->insert(['domain_uuid' => $domain, 'domain_name' => $name]);
        return BusinessHour::create(['name' => 'Calendar', 'domain_uuid' => $domain, 'context' => $name,
            'extension' => '9200', 'timezone' => $timezone, 'enabled' => $enabled, 'after_hours_action' => 'company_directory']);
    }

    public function test_update_dispatch_schema_only_migration_rollover_exact_dates_and_unchanged_update(): void
    {
        $this->artisan('business-hours:check-calendars')->assertSuccessful();
        Bus::assertDispatched(RefreshBusinessHourCalendars::class);
        $pending = new RefreshBusinessHourCalendars((new HolidayCalendar)->revision());
        // Calling handle directly bypasses the queue middleware that unlocks a job on dequeue.
        (new UniqueLock(Cache::store()))->release($pending);
        $pending->withFakeQueueInteractions()->handle(new HolidayCalendar, Mockery::mock(ActiveNodeResolver::class), app(BusinessHoursController::class));
        $pending->assertReleased();
        Bus::fake();
        $this->migrate();
        Bus::assertNothingDispatched();
        $catalog = new HolidayCalendar;
        $au = $this->schedule('Australia/Brisbane', false);
        $us = $this->schedule('America/Chicago');
        $options = $catalog->options('US', null, $us->timezone);
        $id = array_search('Thanksgiving Day', (array) $options['names'], true);
        $us->holidays()->createQuietly(['holiday_type' => 'public_holiday_calendar', 'action' => 'hangup',
            'calendar' => $catalog->selection(['country' => 'US', 'mode' => 'selected', 'holiday_ids' => [$id]])]);
        $au->holidays()->createQuietly(['holiday_type' => 'public_holiday_calendar', 'action' => 'hangup',
            'calendar' => $catalog->selection(['country' => 'AU', 'region' => 'QLD', 'mode' => 'all'])]);
        $au->holidays()->createQuietly(['holiday_type' => 'us_holiday', 'action' => 'check_voicemail', 'mon' => '12', 'mday' => '25']);

        $esl = Mockery::mock(FreeswitchEslService::class);
        $esl->shouldReceive('isConnected')->andReturnTrue();
        $esl->shouldReceive('executeCommand')->with('reloadxml')->times(3)->andReturn('+OK');
        $this->app->instance(FreeswitchEslService::class, $esl);
        $repeat = fn () => (new RefreshBusinessHourCalendars($catalog->revision()))->handle($catalog, $this->owner(), app(BusinessHoursController::class));
        $repeat();

        $usId = $us->fresh()->dialplan_uuid;
        $auId = $au->fresh()->dialplan_uuid;
        $read = fn ($uuid) => DB::table('v_dialplans')->where('dialplan_uuid', $uuid)->value('dialplan_xml');
        $xml = $read($usId);
        $this->assertSame(4, substr_count($xml, 'year="'));
        $this->assertStringNotContainsString('wday=', $xml);
        $this->assertStringContainsString('*411 XML '.$us->context, $xml);
        $auXml = $read($auId);
        $this->assertStringContainsString('*98 XML '.$au->context, $auXml);
        $this->assertLessThan(strpos($auXml, 'year="'), strpos($auXml, 'mon="12" mday="25"'));
        $this->assertFalse(Dialplans::findOrFail($auId)->dialplan_enabled);
        for ($year = $this->year; $year <= $this->year + 3; $year++) {
            $day = date('j', strtotime("fourth Thursday of November $year"));
            $this->assertStringContainsString("year=\"$year\" mon=\"11\" mday=\"$day\"", $xml);
            $this->assertStringContainsString("year=\"$year\" mon=\"12\" mday=\"24\" time-of-day=\"18:00:00-23:59:59\"", $auXml);
            $easter = CarbonImmutable::create($year, 3, 21)->addDays(easter_days($year));
            $this->assertStringContainsString('year="'.$year.'" mon="'.$easter->month.'" mday="'.$easter->day.'"', $auXml);
        }

        DB::enableQueryLog();
        $this->artisan('business-hours:check-calendars')->assertSuccessful();
        Bus::assertNothingDispatched();
        $this->assertStringNotContainsString('from "business_hours"', implode(' ', array_column(DB::getQueryLog(), 'query')));
        DB::disableQueryLog();

        // An older release had one fewer future year and a subsequently corrected date.
        $old = new \DOMDocument();
        $old->loadXML($xml);
        $dates = (new \DOMXPath($old))->query('//condition[@year]');
        $dates->item(0)->setAttribute('mday', '1');
        $dates->item(3)->setAttribute('year', (string) ($this->year - 1));
        DB::table('v_dialplans')->where('dialplan_uuid', $usId)->update(['dialplan_xml' => $old->saveXML($old->documentElement)]);
        DB::table('holiday_calendar_refreshes')->update(['revision' => 'older-catalog', 'completed_revision' => 'older-catalog']);
        $this->artisan('business-hours:check-calendars')->assertSuccessful();
        Bus::assertDispatched(RefreshBusinessHourCalendars::class);
        $repeat();
        $this->assertSame($xml, $read($usId));

        CarbonImmutable::setTestNow(($this->year + 1).'-01-01 02:00 UTC');
        // A changed release is installed while Chicago is still in the old year.
        DB::table('holiday_calendar_refreshes')->update(['revision' => 'old', 'completed_revision' => 'old']);
        DB::table('v_dialplans')->where('dialplan_uuid', $usId)->update(['update_date' => 'unchanged']);
        $repeat();
        $this->assertStringNotContainsString('year="'.$this->year.'"', $read($auId));
        $this->assertSame($xml, $read($usId));

        // A standby sees the replicated checkpoint and has no cache work of its own.
        Cache::flush();
        Bus::fake();
        $this->artisan('business-hours:check-calendars')->assertSuccessful();
        Bus::assertNothingDispatched();
        $standby = Mockery::mock(ActiveNodeResolver::class);
        $standby->shouldNotReceive('claimExecution');
        (new RefreshBusinessHourCalendars($catalog->revision()))->handle($catalog, $standby, app(BusinessHoursController::class));
        $this->assertDatabaseHas('v_dialplans', ['dialplan_uuid' => $usId, 'update_date' => 'unchanged']);
    }

    public function test_selected_us_christmas_has_only_its_actual_date_every_year(): void
    {
        $catalog = new HolidayCalendar;
        $names = (array) $catalog->options('US', null, 'America/Chicago')['names'];
        $selection = $catalog->selection(['country' => 'US', 'mode' => 'selected',
            'holiday_ids' => [array_search('Christmas Day', $names, true)]]);
        $conditions = $catalog->conditions($selection, 'America/Chicago');
        $expected = array_map(fn ($year) => "$year-12-25", range($this->year, $this->year + 3));
        $this->assertSame($expected, array_keys($conditions));
        $this->assertArrayNotHasKey('2027-12-24', $conditions);
    }

    public function test_failed_schedule_keeps_previous_xml_and_can_be_retried(): void
    {
        $this->migrate();
        $schedule = $this->schedule('UTC');
        $id = (string) Str::uuid();
        $schedule->update(['dialplan_uuid' => $id, 'after_hours_action' => 'invalid']);
        DB::table('v_dialplans')->insert(['dialplan_uuid' => $id, 'domain_uuid' => $schedule->domain_uuid,
            'dialplan_context' => $schedule->context, 'dialplan_xml' => '<extension/>']);
        $catalog = new HolidayCalendar;
        $job = new RefreshBusinessHourCalendars($catalog->revision());
        try {
            $job->handle($catalog, $this->owner(), app(BusinessHoursController::class));
            $this->fail('The invalid schedule must remain pending.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('require a calendar rebuild', $error->getMessage());
        }
        $this->assertDatabaseHas('v_dialplans', ['dialplan_uuid' => $id, 'dialplan_xml' => '<extension/>']);
        $this->assertDatabaseHas('holiday_calendar_refreshes', ['id' => 1, 'completed_revision' => null]);
        $schedule->update(['after_hours_action' => 'hangup']);
        $esl = Mockery::mock(FreeswitchEslService::class);
        $esl->shouldReceive('isConnected')->once()->andReturnTrue();
        $esl->shouldReceive('executeCommand')->with('reloadxml')->once()->andReturn('+OK');
        $this->app->instance(FreeswitchEslService::class, $esl);
        $job->handle($catalog, $this->owner(), app(BusinessHoursController::class));
        $this->assertDatabaseHas('holiday_calendar_refreshes', ['completed_revision' => $catalog->revision()]);
    }

    public function test_only_the_owner_retries_a_failed_reload_after_xml_is_committed(): void
    {
        $this->migrate();
        $schedule = $this->schedule('UTC');
        $catalog = new HolidayCalendar;
        $renderer = app(BusinessHoursController::class);
        $job = new RefreshBusinessHourCalendars($catalog->revision());
        $esl = Mockery::mock(FreeswitchEslService::class);
        $esl->shouldReceive('isConnected')->twice()->andReturnTrue();
        $esl->shouldReceive('executeCommand')->with('reloadxml')->twice()->andReturn('-ERR', '+OK');
        $this->app->instance(FreeswitchEslService::class, $esl);

        try {
            $job->handle($catalog, $this->owner(), $renderer);
            $this->fail('A failed reload must leave the batch pending.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('did not confirm', $error->getMessage());
        }
        $this->assertDatabaseHas('holiday_calendar_refreshes', [
            'pending_contexts' => json_encode([$schedule->context]), 'completed_revision' => null,
        ]);
        $dialplanId = $schedule->fresh()->dialplan_uuid;
        $this->assertNotEmpty(DB::table('v_dialplans')->where('dialplan_uuid', $dialplanId)->value('dialplan_xml'));
        DB::table('v_dialplans')->where('dialplan_uuid', $dialplanId)->update(['update_date' => 'unchanged']);

        $standby = Mockery::mock(ActiveNodeResolver::class);
        $standby->shouldReceive('claimExecution')->once()->andReturnNull();
        $job->withFakeQueueInteractions()->handle($catalog, $standby, $renderer);
        $job->assertReleased();
        $job->handle($catalog, $this->owner(), $renderer);
        $this->assertDatabaseHas('v_dialplans', ['dialplan_uuid' => $dialplanId, 'update_date' => 'unchanged']);
        $this->assertDatabaseHas('holiday_calendar_refreshes', [
            'pending_contexts' => null, 'completed_revision' => $catalog->revision(),
        ]);
    }
}
