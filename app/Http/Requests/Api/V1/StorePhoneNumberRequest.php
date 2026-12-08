<?php

namespace App\Http\Requests\Api\V1;

use App\Rules\RoutingTarget;
use App\Services\CallRoutingOptionsService;
use App\Services\PhoneNumberService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePhoneNumberRequest extends FormRequest
{
    public function authorize(): bool
    {
        // API uses middleware for permissions + domain scope
        return true;
    }

    public function rules(): array
    {
        $domainUuid = (string) $this->route('domain_uuid');

        return [
            'destination_number' => [
                'required',
                'string',
                'regex:/^\+?\d+$/',
                Rule::unique('v_destinations', 'destination_number')->where(fn ($q) => $q->where('domain_uuid', $domainUuid)),
            ],

            'destination_prefix' => ['nullable', 'string', 'max:5'],

            'destination_description' => ['nullable', 'string', 'max:150'],

            'destination_record' => ['sometimes', 'boolean'],
            'destination_type_fax' => ['sometimes', 'boolean'],

            'destination_hold_music' => ['nullable', 'string', 'max:120'],
            'destination_distinctive_ring' => ['nullable', 'string', 'max:30'],
            'destination_cid_name_prefix' => ['nullable', 'string', 'max:20'],
            'destination_accountcode' => ['nullable', 'string', 'max:50'],
            'fax_uuid' => ['nullable', 'uuid', Rule::exists('v_fax', 'fax_uuid')],
            'destination_enabled' => ['sometimes', 'boolean'],

            ...$this->routingOptionRules($domainUuid),
        ];
    }

    protected function routingOptionRules(string $domainUuid): array
    {
        return [
            'routing_options' => ['sometimes', 'nullable', 'array'],
            'routing_options.*' => ['array'],
            'routing_options.*.type' => [
                'required_with:routing_options',
                Rule::in(CallRoutingOptionsService::destinationTypes()),
            ],
            'routing_options.*.extension' => Rule::forEach(function ($value, $attribute) use ($domainUuid) {
                $type = $this->input(str_replace('.extension', '.type', $attribute));
                if (! is_string($type) || ! CallRoutingOptionsService::requiresTarget($type)) {
                    return ['present'];
                }
                if ($type === 'custom_dialplans') {
                    return [new RoutingTarget('type', byDestination: true, domainUuid: $domainUuid)];
                }
                if (in_array(CallRoutingOptionsService::destinationHandler($type), ['bridge', 'recording'], true)) {
                    return ['required'];
                }

                return ['required', 'regex:/^\+?\d+$/'];
            }),
            'routing_options.*.bridge_uuid' => [
                'sometimes', 'nullable',
                'uuid',
                Rule::exists('v_bridges', 'bridge_uuid')
                    ->where(fn ($query) => $query->where('domain_uuid', $domainUuid)),
            ],
        ];
    }

    public function prepareForValidation(): void
    {
        if (is_string($this->input('destination_number'))) {
            $this->merge(app(PhoneNumberService::class)->destinationParts(
                $this->input('destination_number'), $this->input('destination_prefix'), (string) $this->route('domain_uuid')
            ));
        }
        $this->normalizeRoutingOptions();
    }

    protected function normalizeRoutingOptions(): void
    {
        $routing = $this->input('routing_options');
        if (! is_array($routing)) {
            return;
        }
        foreach ($routing as $index => $option) {
            $value = $option['extension'] ?? null;
            $type = $option['type'] ?? null;
            if ((! is_string($value) && ! is_int($value)) || ! is_string($type) || $type === 'custom_dialplans'
                || in_array(CallRoutingOptionsService::destinationHandler($type), ['bridge', 'recording'], true)) {
                continue;
            }

            $digits = preg_replace('/[^\d+]+/', '', (string) $value);
            $routing[$index]['extension'] = (str_starts_with($digits, '+') ? '+' : '').str_replace('+', '', $digits);
        }
        $this->merge(['routing_options' => $routing]);
    }

    public function bodyParameters(): array
    {
        return [
            'destination_number' => [
                'description' => 'Phone number. Digits and + only',
                'example' => '5023883937',
            ],
            'destination_prefix' => [
                'description' => 'Optional country prefix.',
                'example' => '1',
            ],
            'destination_enabled' => [
                'description' => 'Whether the phone number is enabled. Default: true',
                'example' => true,
            ],
            'destination_description' => [
                'description' => 'Optional label/description.',
                'example' => 'Main inbound line',
            ],
            'fax_uuid' => [
                'description' => 'Optional fax UUID. Helps with fax detection',
                'example' => '9a458dfd-a989-4e77-ab1d-711f5ecd35cb',
            ],
            'destination_record' => [
                'description' => 'Whether to record calls for this phone number.',
                'example' => false,
            ],
            'destination_type_fax' => [
                'description' => 'Activate this setting if calls will be routed directly to a physical fax machine. This ensures proper handling of fax transmissions.',
                'example' => false,
            ],
            'destination_hold_music' => [
                'description' => 'Optional hold music value.',
                'example' => null,
            ],
            'destination_distinctive_ring' => [
                'description' => 'Optional distinctive ring value.',
                'example' => 'ring4',
            ],
            'destination_cid_name_prefix' => [
                'description' => 'Optional caller ID name prefix.',
                'example' => 'Sales',
            ],
            'destination_accountcode' => [
                'description' => 'Optional account code.',
                'example' => '23435456',
            ],
            'routing_options' => [
                'description' => 'Optional call routing options.',
                'example' => [
                    ['type' => 'ring_groups', 'extension' => '9000'],
                ],
            ],
            'routing_options.*.type' => [
                'description' => 'Routing type.',
                'example' => 'ring_groups',
            ],
            'routing_options.*.extension' => [
                'description' => 'Target for this routing type. For a custom dialplan, use its exact dialplan number, including any star or pound sign.',
                'example' => '9000',
            ],
            'routing_options.*.bridge_uuid' => [
                'description' => 'Optional bridge UUID used to keep the route synchronized when the bridge changes.',
                'example' => '9a458dfd-a989-4e77-ab1d-711f5ecd35cb',
            ],
        ];
    }
}
