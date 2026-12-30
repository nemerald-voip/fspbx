<?php

namespace App\Services;

use App\Http\Controllers\BusinessHoursController;
use App\Models\BusinessHour;
use App\Models\BusinessHourHoliday;
use App\Models\Dialplans;
use App\Models\Domain;
use App\Models\FusionCache;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BusinessHoursService
{
    private const HOLIDAY_FIELDS = [
        'holiday_type', 'description', 'start_date', 'end_date', 'start_time', 'end_time', 'mon', 'mday', 'wday', 'mweek', 'week',
    ];

    public function list(string $domainUuid, int $limit, ?string $startingAfter = null): Collection
    {
        return BusinessHour::query()
            ->where('domain_uuid', $domainUuid)
            ->when($startingAfter, fn ($query) => $query->where('uuid', '>', $startingAfter))
            ->orderBy('uuid')
            ->limit($limit)
            ->get();
    }

    public function find(string $domainUuid, string $uuid): ?BusinessHour
    {
        return BusinessHour::query()->where('domain_uuid', $domainUuid)->whereKey($uuid)->first();
    }

    public function create(Domain $domain, array $data): BusinessHour
    {
        return DB::transaction(function () use ($domain, $data) {
            $businessHour = new BusinessHour([
                'domain_uuid' => $domain->domain_uuid,
                'context' => $domain->domain_name,
                'timezone' => get_local_time_zone($domain->domain_uuid),
                'enabled' => true,
            ]);

            return $this->save($businessHour, $data);
        });
    }

    /** Update only the fields that were sent. `periods` replaces the whole week. */
    public function update(BusinessHour $businessHour, array $data): BusinessHour
    {
        return DB::transaction(fn () => $this->save($this->locked($businessHour), $data));
    }

    public function delete(BusinessHour $businessHour): void
    {
        DB::transaction(function () use ($businessHour) {
            $businessHour = $this->locked($businessHour);
            $businessHour->periods()->delete();
            // A bulk delete skips the observer, which would rebuild the dialplan that is about to go.
            $businessHour->holidays()->delete();
            if ($businessHour->dialplan_uuid) {
                Dialplans::query()->where('domain_uuid', $businessHour->domain_uuid)->whereKey($businessHour->dialplan_uuid)->delete();
            }
            $businessHour->delete();
        });

        FusionCache::clear('dialplan:'.$businessHour->context);
        app(FreeswitchEslService::class)->rawCommand('bgapi reloadxml');
    }

    public function listHolidays(BusinessHour $businessHour, int $limit, ?string $startingAfter = null): Collection
    {
        return $businessHour->holidays()
            ->when($startingAfter, fn ($query) => $query->where('uuid', '>', $startingAfter))
            ->orderBy('uuid')
            ->limit($limit)
            ->get();
    }

    public function findHoliday(BusinessHour $businessHour, string $uuid): ?BusinessHourHoliday
    {
        return $businessHour->holidays()->whereKey($uuid)->first();
    }

    /** The holiday observer rebuilds the dialplan, here and in the two methods below. */
    public function createHoliday(BusinessHour $businessHour, array $data): BusinessHourHoliday
    {
        return DB::transaction(fn () => $businessHour->holidays()->create($this->holidayAttributes($businessHour, $data))->fresh());
    }

    /** `$data` is the whole holiday: the request adds the stored values of the fields that were not sent. */
    public function updateHoliday(BusinessHourHoliday $holiday, BusinessHour $businessHour, array $data): BusinessHourHoliday
    {
        return DB::transaction(function () use ($holiday, $businessHour, $data) {
            $holiday->update($this->holidayAttributes($businessHour, $data, $holiday->calendar));

            return $holiday->fresh();
        });
    }

    public function deleteHoliday(BusinessHourHoliday $holiday): void
    {
        DB::transaction(fn () => $holiday->delete());
    }

    /** The columns that hold a public holiday calendar selection. Empty for the other holiday types. */
    public function calendarAttributes(array $data, ?array $previous = null): array
    {
        if ($data['holiday_type'] !== 'public_holiday_calendar') {
            return $previous ? ['calendar' => null] : [];
        }
        $catalog = app(HolidayCalendar::class);
        if (! $catalog->storageReady()) {
            throw ValidationException::withMessages(['holiday_type' => __('Public holiday calendars are waiting for database setup or replication.')]);
        }
        $selection = $catalog->selection($data, $previous);

        return ['calendar' => $selection, 'description' => $catalog->title($selection)];
    }

    private function save(BusinessHour $businessHour, array $data): BusinessHour
    {
        $businessHour->fill(array_intersect_key($data, array_flip(['name', 'extension', 'timezone', 'description'])));
        if (array_key_exists('after_hours_action', $data)) {
            $businessHour->fill($this->target($businessHour, $data['after_hours_action'], $data['after_hours_target'] ?? null, 'after_hours_'));
        }
        $businessHour->save();

        if (array_key_exists('periods', $data)) {
            $businessHour->periods()->delete();
            foreach ($data['periods'] as $period) {
                $businessHour->periods()->create([
                    'day_of_week' => (int) $period['day_of_week'],
                    'start_time' => $period['start_time'].':00',
                    'end_time' => $period['end_time'].':00',
                    ...$this->target($businessHour, $period['action'], $period['target'] ?? null),
                ]);
            }
        }

        $this->rebuildDialplan($businessHour);

        return $businessHour->fresh();
    }

    private function holidayAttributes(BusinessHour $businessHour, array $data, ?array $previousCalendar = null): array
    {
        return [
            // Fields that do not belong to this type of holiday are left out of $data, and cleared.
            ...array_fill_keys(self::HOLIDAY_FIELDS, null),
            ...array_intersect_key($data, array_flip(self::HOLIDAY_FIELDS)),
            'end_date' => $data['end_date'] ?? $data['start_date'] ?? null,
            ...$this->calendarAttributes($data, $previousCalendar),
            ...$this->target($businessHour, $data['action'], $data['target'] ?? null),
        ];
    }

    /** Point to the target's own row in the schedule's domain, never to a UUID from the request. */
    private function target(BusinessHour $businessHour, string $action, mixed $target, string $prefix = ''): array
    {
        $model = null;
        if (CallRoutingOptionsService::requiresTarget($action)) {
            $routing = new CallRoutingOptionsService($businessHour->domain_uuid);
            $model = $routing->findTarget($action, (string) $target, byDestination: true)
                ?? throw ValidationException::withMessages([$prefix.'target' => __('Select a valid routing target in this account.')]);
        }

        return [
            $prefix.'action' => $action,
            $prefix.'target_type' => $model ? $model::class : null,
            $prefix.'target_id' => $model?->getKey(),
        ];
    }

    private function locked(BusinessHour $businessHour): BusinessHour
    {
        return BusinessHour::query()
            ->where('domain_uuid', $businessHour->domain_uuid)
            ->whereKey($businessHour->uuid)
            ->lockForUpdate()
            ->firstOrFail();
    }

    /** The web form, the holiday observer and the calendar refresh share this renderer. */
    private function rebuildDialplan(BusinessHour $businessHour): void
    {
        app(BusinessHoursController::class)->generateDialPlanXML($businessHour);
    }
}
