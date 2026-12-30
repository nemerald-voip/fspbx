<?php

namespace App\Http\Requests\Api\V1;

class UpdateVirtualReceptionistKeyRequest extends StoreVirtualReceptionistKeyRequest
{
    public function rules(): array
    {
        // Omitted fields are unchanged, but a field that must have a value cannot be cleared.
        $rules = array_map(fn (array $rules) => ['sometimes', ...$rules], parent::rules());

        // An action always needs its target, even when the target was left out.
        $rules['ivr_menu_option_target'] = array_slice($rules['ivr_menu_option_target'], 1);
        $rules['ivr_menu_option_action'] = ['required_with:ivr_menu_option_target', ...array_slice($rules['ivr_menu_option_action'], 2)];

        return $rules;
    }
}
