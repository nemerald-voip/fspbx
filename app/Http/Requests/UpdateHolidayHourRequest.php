<?php

namespace App\Http\Requests;

use Illuminate\Support\Facades\Auth;

class UpdateHolidayHourRequest extends StoreHolidayHourRequest
{
    public function authorize(): bool
    {
        if (! Auth::check() || ! userCheckPermission('business_hours_holidays_update')) {
            return false;
        }

        $holiday = $this->route('holiday_hour');
        abort_unless($holiday->businessHour()->value('domain_uuid') === session('domain_uuid'), 404);

        return true;
    }

    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['business_hour_uuid']);

        return $rules;
    }
}
