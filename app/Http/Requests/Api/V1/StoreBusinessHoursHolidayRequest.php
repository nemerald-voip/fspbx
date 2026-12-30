<?php

namespace App\Http\Requests\Api\V1;

use App\Rules\RoutingTarget;
use App\Services\Auth\PermissionService;
use App\Services\CallRoutingOptionsService;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBusinessHoursHolidayRequest extends FormRequest
{
    private const PRESETS = ['us_holiday', 'ca_holiday', 'uk_holiday'];

    /** The dialplan gets a condition for every day of a range. */
    private const MAX_DAYS = 366;

    protected string $permission = 'business_hours_holidays_create';

    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && app(PermissionService::class)->userHasPermission(
            $user,
            $this->permission,
            (string) $this->route('domain_uuid')
        );
    }

    public function rules(): array
    {
        $presets = implode(',', self::PRESETS);
        $calendar = 'exclude_unless:holiday_type,public_holiday_calendar';
        $notCalendar = 'exclude_if:holiday_type,public_holiday_calendar';
        $pattern = "exclude_unless:holiday_type,recurring_pattern,{$presets}";

        return [
            'holiday_type' => ['required', 'string', Rule::in(['public_holiday_calendar', 'single_date', 'date_range', 'recurring_pattern', ...self::PRESETS])],
            'description' => [$notCalendar, 'required', 'string', 'max:255'],
            'country' => [$calendar, 'required', 'string', 'size:2'],
            'region' => [$calendar, 'nullable', 'string', 'max:80'],
            'mode' => [$calendar, 'required', 'string', Rule::in(['all', 'selected'])],
            'holiday_ids' => [$calendar, 'required_if:mode,selected', 'array', 'max:200'],
            'holiday_ids.*' => ['string', 'distinct', 'regex:/^[a-f0-9]{20}\z/'],
            'start_date' => ['exclude_unless:holiday_type,single_date,date_range', 'required', 'date_format:Y-m-d'],
            'end_date' => ['bail', 'exclude_unless:holiday_type,date_range', 'required', 'date_format:Y-m-d', $this->withinRange()],
            'start_time' => [$notCalendar, 'nullable', 'required_with:end_time', 'date_format:H:i'],
            'end_time' => [$notCalendar, 'nullable', 'required_with:start_time', 'date_format:H:i'],
            // These become attributes of a dialplan condition, so each one has a fixed form.
            'mon' => [$pattern, "required_if:holiday_type,{$presets}", 'nullable', 'integer', 'between:1,12'],
            'mday' => [$pattern, 'nullable', $this->dayOfMonth()],
            'wday' => [$pattern, 'nullable', 'integer', 'between:1,7'],
            'mweek' => [$pattern, 'nullable', 'integer', 'between:1,6'],
            'week' => ['exclude_unless:holiday_type,recurring_pattern', 'nullable', 'integer', 'between:1,53'],
            'action' => ['required', 'string', Rule::in(CallRoutingOptionsService::destinationTypes())],
            'target' => [new RoutingTarget('action', byDestination: true, domainUuid: (string) $this->route('domain_uuid'))],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $data = $validator->getData();
            $type = $data['holiday_type'] ?? null;
            $has = fn (string $field) => filled($data[$field] ?? null);

            if (in_array($type, self::PRESETS, true) && ! $has('mday') && ! ($has('wday') && $has('mweek'))) {
                $validator->errors()->add('mday', 'The holiday needs mday, or wday and mweek.');
            }
            if ($type === 'recurring_pattern' && ! collect(['mon', 'mday', 'wday', 'mweek', 'week'])->contains($has)) {
                $validator->errors()->add('mon', 'A recurring pattern needs at least one of mon, mday, wday, mweek and week.');
            }

            $oneDay = $type === 'single_date' || ($type === 'date_range' && $data['start_date'] === $data['end_date']);
            if ($oneDay && $has('end_time') && $data['end_time'] < $data['start_time']) {
                $validator->errors()->add('end_time', __('The end time must be a time after or equal to start time.'));
            }
        });
    }

    private function withinRange(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail, $validator) {
            // Its own rules report a start date that is missing or not a date.
            if ($validator->errors()->has('start_date') || ! is_string($validator->getData()['start_date'] ?? null)) {
                return;
            }

            $start = CarbonImmutable::createFromFormat('!Y-m-d', $validator->getData()['start_date'], 'UTC');
            $days = $start->diffInDays(CarbonImmutable::createFromFormat('!Y-m-d', $value, 'UTC'));
            if ($days < 0) {
                $fail('The end date must be the start date or later.');
            } elseif ($days >= self::MAX_DAYS) {
                $fail('A date range can be at most '.self::MAX_DAYS.' days.');
            }
        };
    }

    private function dayOfMonth(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $valid = (is_string($value) || is_int($value)) && preg_match('/^(\d{1,2})(?:-(\d{1,2}))?\z/', (string) $value, $days) === 1;
            [$first, $last] = $valid ? [(int) $days[1], (int) ($days[2] ?? $days[1])] : [0, 0];

            if ($first < 1 || $last > 31 || $last < $first) {
                $fail('The :attribute must be a day of the month, or a range such as 15-21.');
            }
        };
    }

    public function bodyParameters(): array
    {
        return [
            'holiday_type' => [
                'description' => 'Kind of holiday: single_date, date_range, recurring_pattern, us_holiday, ca_holiday, uk_holiday or public_holiday_calendar.',
                'example' => 'single_date',
            ],
            'description' => [
                'description' => 'Name of the holiday. Not used by public_holiday_calendar.',
                'example' => 'Staff day',
            ],
            'country' => [
                'description' => 'Country code of a public holiday calendar.',
                'example' => 'US',
            ],
            'region' => [
                'description' => 'Region code. Null for national holidays.',
                'example' => 'CA',
            ],
            'mode' => [
                'description' => 'all for every holiday in the calendar, or selected for those in holiday_ids.',
                'example' => 'selected',
            ],
            'holiday_ids' => [
                'description' => 'Holiday IDs from the calendar. Required when mode is selected.',
                'example' => ['0f1e2d3c4b5a69788796'],
            ],
            'start_date' => [
                'description' => 'Date, or first date of a range, as YYYY-MM-DD.',
                'example' => '2027-03-12',
            ],
            'end_date' => [
                'description' => 'Last date of a range, as YYYY-MM-DD.',
                'example' => '2027-03-14',
            ],
            'start_time' => [
                'description' => 'Start time, in 24-hour HH:MM. Leave out both times for the whole day.',
                'example' => '09:00',
            ],
            'end_time' => [
                'description' => 'End time, in 24-hour HH:MM.',
                'example' => '12:00',
            ],
            'mon' => [
                'description' => 'Month, from 1 to 12.',
                'example' => 12,
            ],
            'mday' => [
                'description' => 'Day of the month, or a range such as 15-21.',
                'example' => '25',
            ],
            'wday' => [
                'description' => 'Day of the week, from 1 (Sunday) to 7 (Saturday).',
                'example' => 2,
            ],
            'mweek' => [
                'description' => 'Week of the month, from 1 to 5, or 6 for the last.',
                'example' => 1,
            ],
            'week' => [
                'description' => 'Week of the year, from 1 to 53.',
                'example' => 52,
            ],
            'action' => [
                'description' => 'Destination type during the holiday.',
                'example' => 'voicemails',
            ],
            'target' => [
                'description' => 'Destination number during the holiday. For a bridge use its UUID, and for a recording its filename.',
                'example' => '1001',
            ],
        ];
    }
}
