<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Destinations;
use App\Services\PhoneNumberService;
use Illuminate\Validation\Rule;

class UpdatePhoneNumberRequest extends StorePhoneNumberRequest
{
    public function rules(): array
    {
        $domainUuid = (string) $this->route('domain_uuid');
        $destinationUuid = (string) $this->route('destination_uuid');

        return [
            'destination_number' => [
                'sometimes',
                'required',
                'string',
                'regex:/^\+?\d+$/',
                Rule::unique('v_destinations', 'destination_number')
                    ->where(fn ($q) => $q->where('domain_uuid', $domainUuid))
                    ->ignore($destinationUuid, 'destination_uuid'),
            ],

            'destination_prefix' => ['sometimes', 'nullable', 'string', 'max:5'],

            'destination_description' => ['sometimes', 'nullable', 'string', 'max:150'],

            'destination_record' => ['sometimes', 'boolean'],
            'destination_type_fax' => ['sometimes', 'boolean'],

            'destination_hold_music' => ['sometimes', 'nullable', 'string', 'max:120'],
            'destination_distinctive_ring' => ['sometimes', 'nullable', 'string', 'max:30'],
            'destination_cid_name_prefix' => ['sometimes', 'nullable', 'string', 'max:20'],
            'destination_accountcode' => ['sometimes', 'nullable', 'string', 'max:50'],
            'fax_uuid' => ['sometimes', 'nullable', 'uuid', Rule::exists('v_fax', 'fax_uuid')],
            'destination_enabled' => ['sometimes', 'boolean'],

            ...$this->routingOptionRules($domainUuid),
        ];
    }

    public function prepareForValidation(): void
    {
        if (is_string($this->input('destination_number'))) {
            $domainUuid = (string) $this->route('domain_uuid');
            $prefix = $this->has('destination_prefix') ? $this->input('destination_prefix')
                : Destinations::where('domain_uuid', $domainUuid)
                    ->where('destination_uuid', $this->route('destination_uuid'))->value('destination_prefix');
            $this->merge(app(PhoneNumberService::class)->destinationParts(
                $this->input('destination_number'), $prefix, $domainUuid
            ));
        }

        $this->normalizeRoutingOptions();
    }
}
