<?php

namespace App\Http\Requests\Api\V1;

class UpdateCallFlowRequest extends StoreCallFlowRequest
{
    protected string $permission = 'call_flow_edit';

    public function rules(): array
    {
        // Omitted fields are unchanged, but a field that must have a value cannot be cleared.
        $rules = array_map(fn (array $rules) => ['sometimes', ...$rules], parent::rules());

        // An action always needs its target, even when the target was left out.
        foreach (['call_flow_target', 'call_flow_alternate_target'] as $target) {
            $rules[$target] = array_slice($rules[$target], 1);
        }
        $rules['call_flow_action'] = ['required_with:call_flow_target', ...array_slice($rules['call_flow_action'], 2)];

        return $rules;
    }
}
