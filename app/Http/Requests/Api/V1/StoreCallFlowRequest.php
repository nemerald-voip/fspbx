<?php

namespace App\Http\Requests\Api\V1;

use App\Models\CallFlows;
use App\Rules\AvailableSound;
use App\Rules\DialplanText;
use App\Rules\RoutingTarget;
use App\Rules\UniqueExtension;
use App\Services\Auth\PermissionService;
use App\Services\CallRoutingOptionsService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreCallFlowRequest extends FormRequest
{
    protected string $permission = 'call_flow_add';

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
        $domainUuid = (string) $this->route('domain_uuid');
        // The controller answers for an invalid UUID. PostgreSQL would refuse a query that uses it.
        $callFlowUuid = Str::isUuid((string) $this->route('call_flow_uuid')) ? $this->route('call_flow_uuid') : null;
        $destinations = Rule::in(CallRoutingOptionsService::destinationTypes());
        $sound = new AvailableSound($domainUuid);
        $text = new DialplanText();
        $unique = new UniqueExtension($callFlowUuid, $domainUuid);

        return [
            'call_flow_name' => ['required', 'string', 'max:255', $text],
            // These numbers become regular expressions in the dialplan, so only plain dial characters are allowed.
            'call_flow_extension' => ['bail', 'required', 'string', 'regex:/^\*?\d{2,20}\z/', $unique, $this->unusedFeatureCode($domainUuid, $callFlowUuid)],
            'call_flow_feature_code' => ['bail', 'nullable', 'string', 'regex:/^(?:flow\+)?[*#\d]{2,20}\z/', $unique, $this->unusedFeatureCode($domainUuid, $callFlowUuid)],
            'call_flow_status' => ['sometimes', 'required', 'boolean'],
            'call_flow_pin_number' => ['nullable', 'string', 'regex:/^\d{1,20}\z/'],
            'call_flow_label' => ['nullable', 'string', 'max:255', $text],
            'call_flow_sound' => ['nullable', 'string', 'max:255', $sound],
            'call_flow_action' => ['required', 'string', $destinations],
            'call_flow_target' => [new RoutingTarget('call_flow_action', byDestination: true, domainUuid: $domainUuid)],
            'call_flow_alternate_label' => ['nullable', 'string', 'max:255', $text],
            'call_flow_alternate_sound' => ['nullable', 'string', 'max:255', $sound],
            'call_flow_alternate_action' => ['required_with:call_flow_alternate_target', 'nullable', 'string', $destinations],
            'call_flow_alternate_target' => [new RoutingTarget('call_flow_alternate_action', byDestination: true, domainUuid: $domainUuid)],
            'call_flow_group' => ['nullable', 'string', 'max:255', $text],
            'call_flow_enabled' => ['sometimes', 'required', 'boolean'],
            'call_flow_description' => ['nullable', 'string', 'max:255', $text],
        ];
    }

    /** UniqueExtension covers extension numbers only, so also check the codes of other call flows. */
    private function unusedFeatureCode(string $domainUuid, ?string $callFlowUuid): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($domainUuid, $callFlowUuid) {
            $code = preg_replace('/^flow\+/', '', (string) $value);
            $inUse = CallFlows::query()
                ->where('domain_uuid', $domainUuid)
                ->when($callFlowUuid, fn ($query) => $query->where('call_flow_uuid', '!=', $callFlowUuid))
                ->where(fn ($query) => $query
                    ->whereIn('call_flow_feature_code', [$code, 'flow+'.$code])
                    ->orWhere('call_flow_extension', $code))
                ->exists();

            if ($inUse) {
                $fail(__('This extension number is already in use.'));
            }
        };
    }

    public function bodyParameters(): array
    {
        return [
            'call_flow_name' => [
                'description' => 'Display name.',
                'example' => 'Night Mode',
            ],
            'call_flow_extension' => [
                'description' => 'Number callers and routes use to reach the call flow. Digits, with an optional leading *. Must be unique in the domain.',
                'example' => '9250',
            ],
            'call_flow_feature_code' => [
                'description' => 'Code dialled from a phone to switch the call flow. Digits, * and #, with an optional flow+ prefix. Must not be in use. Null for none.',
                'example' => '*9250',
            ],
            'call_flow_status' => [
                'description' => 'Route in use: true for the default destination, false for the alternate one.',
                'example' => true,
            ],
            'call_flow_pin_number' => [
                'description' => 'PIN asked for when switching from a phone. Digits only. Never returned. Null to remove it.',
                'example' => '4821',
            ],
            'call_flow_label' => [
                'description' => 'Label for the default route.',
                'example' => 'Open',
            ],
            'call_flow_sound' => [
                'description' => 'Sound played when switching to the default route: a recording filename from this domain or an installed sound.',
                'example' => 'uploaded_abc123.wav',
            ],
            'call_flow_action' => [
                'description' => 'Default destination type.',
                'example' => 'ring_groups',
            ],
            'call_flow_target' => [
                'description' => 'Default destination number. For a bridge use its UUID, and for a recording its filename.',
                'example' => '9000',
            ],
            'call_flow_alternate_label' => [
                'description' => 'Label for the alternate route.',
                'example' => 'Closed',
            ],
            'call_flow_alternate_sound' => [
                'description' => 'Sound played when switching to the alternate route.',
                'example' => 'uploaded_def456.wav',
            ],
            'call_flow_alternate_action' => [
                'description' => 'Alternate destination type. Null to remove the alternate destination.',
                'example' => 'voicemails',
            ],
            'call_flow_alternate_target' => [
                'description' => 'Alternate destination number.',
                'example' => '1001',
            ],
            'call_flow_group' => [
                'description' => 'Group name. Only one call flow in a group can use its alternate route.',
                'example' => 'Reception',
            ],
            'call_flow_enabled' => [
                'description' => 'Whether the call flow is enabled.',
                'example' => true,
            ],
            'call_flow_description' => [
                'description' => 'Optional description.',
                'example' => 'Switches reception to voicemail',
            ],
        ];
    }
}
