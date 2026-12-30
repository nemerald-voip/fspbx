<?php

namespace App\Http\Requests\Api\V1;

use App\Rules\DialplanText;
use App\Rules\RoutingTarget;
use App\Rules\UniqueExtension;
use App\Services\Auth\PermissionService;
use App\Services\CallRoutingOptionsService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreBusinessHoursRequest extends FormRequest
{
    protected string $permission = 'business_hours_create';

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
        return $this->scheduleRules() + $this->periodRules();
    }

    protected function scheduleRules(): array
    {
        $domainUuid = (string) $this->route('domain_uuid');
        // The controller answers for an invalid UUID. PostgreSQL would refuse a query that uses it.
        $current = $this->route('business_hour_uuid');
        $unique = new UniqueExtension(Str::isUuid((string) $current) ? $current : null, $domainUuid);
        $text = new DialplanText();

        return [
            'name' => ['required', 'string', 'max:255', $text],
            // This number becomes a regular expression in the dialplan, so only digits are allowed.
            'extension' => ['bail', 'required', 'string', 'regex:/^\d{2,20}\z/', $unique],
            // The time zone goes into a FreeSWITCH function call, so it must be a real one.
            'timezone' => ['sometimes', 'required', 'string', 'timezone:all'],
            'description' => ['nullable', 'string', 'max:255', $text],
            'after_hours_action' => ['required', 'string', Rule::in(CallRoutingOptionsService::destinationTypes())],
            'after_hours_target' => [new RoutingTarget('after_hours_action', byDestination: true, domainUuid: $domainUuid)],
            'periods' => ['sometimes', 'array', 'list', 'max:100'],
        ];
    }

    private function periodRules(): array
    {
        return [
            'periods.*' => ['array'],
            'periods.*.day_of_week' => ['required', 'integer', 'between:1,7'],
            'periods.*.start_time' => ['required', 'date_format:H:i'],
            'periods.*.end_time' => ['bail', 'required', 'date_format:H:i', $this->afterStart()],
            'periods.*.action' => ['required', 'string', Rule::in(CallRoutingOptionsService::destinationTypes())],
            'periods.*.target' => [new RoutingTarget('action', byDestination: true, domainUuid: (string) $this->route('domain_uuid'))],
        ];
    }

    /** Laravel's "after" rule fails with an error when the other field is not text. */
    private function afterStart(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail, $validator) {
            $start = data_get($validator->getData(), Str::beforeLast($attribute, '.').'.start_time');
            if (is_string($start) && $value <= $start) {
                $fail('The end time must be after the start time.');
            }
        };
    }

    public function bodyParameters(): array
    {
        return [
            'name' => [
                'description' => 'Display name.',
                'example' => 'Office Hours',
            ],
            'extension' => [
                'description' => 'Number used to reach the business hours. Digits only. Must be unique in the domain.',
                'example' => '9200',
            ],
            'timezone' => [
                'description' => 'IANA time zone the times are in. Defaults to the time zone of the domain.',
                'example' => 'America/Los_Angeles',
            ],
            'description' => [
                'description' => 'Optional description.',
                'example' => 'Main office',
            ],
            'after_hours_action' => [
                'description' => 'Destination type for calls outside every opening period and holiday.',
                'example' => 'voicemails',
            ],
            'after_hours_target' => [
                'description' => 'After-hours destination number. For a bridge use its UUID, and for a recording its filename.',
                'example' => '1001',
            ],
            'periods' => [
                'description' => 'Weekly opening periods, up to 100.',
                'example' => [['day_of_week' => 2, 'start_time' => '09:00', 'end_time' => '17:00', 'action' => 'ring_groups', 'target' => '9000']],
            ],
            'periods.*.day_of_week' => [
                'description' => 'Day, from 1 (Sunday) to 7 (Saturday).',
                'example' => 2,
            ],
            'periods.*.start_time' => [
                'description' => 'Start time, in 24-hour HH:MM.',
                'example' => '09:00',
            ],
            'periods.*.end_time' => [
                'description' => 'End time, in 24-hour HH:MM. Must be after start_time.',
                'example' => '17:00',
            ],
            'periods.*.action' => [
                'description' => 'Destination type while open.',
                'example' => 'ring_groups',
            ],
            'periods.*.target' => [
                'description' => 'Destination number while open.',
                'example' => '9000',
            ],
        ];
    }
}
