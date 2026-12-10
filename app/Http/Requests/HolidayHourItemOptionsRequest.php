<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class HolidayHourItemOptionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return userCheckPermission($this->filled('item_uuid')
            ? 'business_hours_holidays_update'
            : 'business_hours_holidays_create');
    }

    public function rules(): array
    {
        return [
            'item_uuid' => ['nullable', 'uuid'],
            'business_hour_uuid' => ['nullable', 'uuid'],
            'country' => ['sometimes', 'required', 'string', 'size:2'],
            'region' => ['nullable', 'string', 'max:80'],
        ];
    }
}
