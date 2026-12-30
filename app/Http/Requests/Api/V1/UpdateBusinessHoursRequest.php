<?php

namespace App\Http\Requests\Api\V1;

class UpdateBusinessHoursRequest extends StoreBusinessHoursRequest
{
    protected string $permission = 'business_hours_update';

    protected function scheduleRules(): array
    {
        // Omitted fields are unchanged, but a field that must have a value cannot be cleared.
        $rules = array_map(fn (array $rules) => ['sometimes', ...$rules], parent::scheduleRules());

        // An action always needs its target, even when the target was left out.
        $rules['after_hours_target'] = array_slice($rules['after_hours_target'], 1);
        $rules['after_hours_action'] = ['required_with:after_hours_target', ...array_slice($rules['after_hours_action'], 2)];

        return $rules;
    }
}
