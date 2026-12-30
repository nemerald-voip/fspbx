<?php

namespace App\Http\Requests\Api\V1;

use App\Models\BusinessHourHoliday;
use App\Services\CallRoutingOptionsService;
use Illuminate\Support\Str;

class UpdateBusinessHoursHolidayRequest extends StoreBusinessHoursHolidayRequest
{
    protected string $permission = 'business_hours_holidays_update';

    private ?BusinessHourHoliday $holiday = null;

    public function rules(): array
    {
        // Without a holiday there is nothing to check, and the controller answers with the right error.
        return $this->holiday() ? parent::rules() : [];
    }

    /**
     * Whether a field is needed depends on the others, so validate the holiday as it will be saved:
     * the stored values with the sent ones on top.
     */
    public function validationData(): array
    {
        $sent = parent::validationData();
        $holiday = $this->holiday();
        if (! $holiday) {
            return $sent;
        }

        $stored = ['holiday_type' => $holiday->holiday_type, 'description' => $holiday->description, 'action' => $holiday->action];
        if (($sent['holiday_type'] ?? $holiday->holiday_type) === $holiday->holiday_type) {
            $stored += [
                'country' => $holiday->calendar['country'] ?? null,
                'region' => $holiday->calendar['region'] ?? null,
                'mode' => $holiday->calendar['mode'] ?? null,
                'holiday_ids' => array_map('strval', array_keys($holiday->calendar['holidays'] ?? [])),
                'start_date' => $holiday->start_date?->format('Y-m-d'),
                'end_date' => $holiday->end_date?->format('Y-m-d'),
                'start_time' => $holiday->start_time?->format('H:i'),
                'end_time' => $holiday->end_time?->format('H:i'),
                'mon' => $holiday->mon,
                'mday' => $holiday->mday,
                'wday' => $holiday->wday,
                'mweek' => $holiday->mweek,
                'week' => $holiday->week,
            ];
        }
        // A new action always needs its own target.
        if (! array_key_exists('action', $sent)) {
            $stored['target'] = (new CallRoutingOptionsService((string) $this->route('domain_uuid')))
                ->targetDestination((string) $holiday->action, $holiday->target_id);
        }

        return $sent + $stored;
    }

    private function holiday(): ?BusinessHourHoliday
    {
        $uuids = array_map(fn (string $name) => (string) $this->route($name), ['domain_uuid', 'business_hour_uuid', 'holiday_uuid']);
        if (! collect($uuids)->every(fn (string $uuid) => Str::isUuid($uuid))) {
            return null;
        }

        return $this->holiday ??= BusinessHourHoliday::query()
            ->whereKey($uuids[2])
            ->where('business_hour_uuid', $uuids[1])
            ->whereHas('businessHour', fn ($query) => $query->where('domain_uuid', $uuids[0]))
            ->first();
    }
}
