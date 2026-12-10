<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Foundation\Http\FormRequest;
use App\Rules\RoutingTarget;
use App\Services\CallRoutingOptionsService;

class StoreHolidayHourRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Auth::check() && userCheckPermission('business_hours_holidays_create');
    }

    public function rules(): array
    {
        $types = [
            'us_holiday',
            'ca_holiday',
            'uk_holiday',
            'public_holiday_calendar',
            'single_date',
            'date_range',
            'recurring_pattern',
        ];

        return [
            'business_hour_uuid' => ['bail', 'required', 'uuid', Rule::exists('business_hours', 'uuid')
                ->where('domain_uuid', session('domain_uuid'))],
            // which kind of holiday
            'holiday_type'     => ['required', Rule::in($types)],

            'description' => ['exclude_if:holiday_type,public_holiday_calendar', 'required', 'string'],
            'country' => ['exclude_unless:holiday_type,public_holiday_calendar', 'required', 'string', 'size:2'],
            'region' => ['exclude_unless:holiday_type,public_holiday_calendar', 'nullable', 'string', 'max:80'],
            'mode' => ['exclude_unless:holiday_type,public_holiday_calendar', 'required', Rule::in(['all', 'selected'])],
            'holiday_ids' => ['exclude_unless:holiday_type,public_holiday_calendar', 'required_if:mode,selected', 'array'],
            'holiday_ids.*' => ['string', 'distinct', 'regex:/^[a-f0-9]{20}$/'],

            // Date fields
            'start_date'       => ['nullable', 'date', 'required_if:holiday_type,single_date,date_range'],
            'end_date'         => [
                'nullable',
                'date',
                'required_if:holiday_type,date_range',
                'after_or_equal:start_date',
            ],

            // Time-of-day slices (optional)
            'start_time'       => ['nullable', 'date_format:H:i', 'required_with:end_time'],
            'end_time'         => ['nullable', 'date_format:H:i', 'required_with:start_time'],

            // Month/day/week‐of‐month for US holidays & recurring patterns
            'mon'              => ['nullable', 'string'],
            'mday'             => ['nullable', 'string'],
            'wday'             => ['nullable', 'string'],
            'mweek'            => ['nullable', 'string'],
            'week'            => ['nullable', 'string'],

            // routing action + target
            'action' => [
                'required',
                'string',
                Rule::in(array_column((new CallRoutingOptionsService)->routingTypes, 'value')),
            ],

            'target' => [new RoutingTarget('action')],

            // free‐form note
            'note'             => ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            // 'ring_group_extension.ring_group_unique' => 'This number is already used',
            'start_date.required_if' => __('The date field is required'),
            'end_date.required_if' => __('The date field is required'),

        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $type = $this->input('holiday_type');
            $startDate = $this->input('start_date');
            $endDate = $this->input('end_date');
            $startTime = $this->input('start_time');
            $endTime = $this->input('end_time');

            // Preset holidays must be fixed-date (mday) OR floating (wday + mweek)
            if (in_array($type, ['us_holiday', 'ca_holiday', 'uk_holiday'], true)) {
                $hasFixed    = filled($this->input('mday'));
                $hasFloating = filled($this->input('wday')) && filled($this->input('mweek'));

                if (! $hasFixed && ! $hasFloating) {
                    $validator->errors()->add(
                        'holiday_type',
                        __('You must select a holiday from the list.')
                    );
                }
            }


            if ($type === 'recurring_pattern') {
                // list of possible recurrence columns
                $fields = ['mon', 'mday', 'wday', 'mweek', 'week'];

                // check if any of them is non-null / non-empty
                $hasAny = collect($fields)
                    ->contains(fn($f) => filled($this->input($f)));

                if (! $hasAny) {
                    $validator->errors()->add(
                        'holiday_type',
                        __('To define a recurring pattern you must fill at least one of the condition fields in the form.')
                    );
                }
            }

            // single_date: force end_date = start_date
            if ($type === 'single_date' && $this->filled('start_date')) {
                if ($this->input('end_date') !== $this->input('start_date')) {
                    $validator->errors()->add(
                        'end_date',
                        __('For a single-date holiday, end_date must equal start_date.')
                    );
                }
            }

            // Only check if both times and dates are present
            if ($startDate && $endDate && $startTime && $endTime) {
                // Only apply the after-or-equal rule if start_date == end_date
                if ($startDate === $endDate) {
                    // Compare as times (string compare is fine for HH:MM 24hr format)
                    if ($endTime < $startTime) {
                        $validator->errors()->add(
                            'end_time',
                            __('The end time must be a time after or equal to start time.')
                        );
                    }
                }
            }
        });
    }


    protected function prepareForValidation(): void
    {
        if ($this->input('holiday_type') === 'single_date') {
            $this->merge([
                'end_date' => $this->input('start_date'),
            ]);
        }
    }
}
