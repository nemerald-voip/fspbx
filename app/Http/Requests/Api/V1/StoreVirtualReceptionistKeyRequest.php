<?php

namespace App\Http\Requests\Api\V1;

use App\Models\IvrMenuOptions;
use App\Rules\DialplanText;
use App\Rules\RoutingTarget;
use App\Services\Auth\PermissionService;
use App\Services\CallRoutingOptionsService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreVirtualReceptionistKeyRequest extends FormRequest
{
    protected string $permission = 'ivr_menu_edit';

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

        return [
            // The IVR script writes the digits into its XML as they are, so allow dial characters only.
            'ivr_menu_option_digits' => ['bail', 'required', 'string', 'regex:/^[0-9*#]{1,11}\z/', $this->unusedKey($domainUuid)],
            'ivr_menu_option_action' => ['required', 'string', Rule::in(CallRoutingOptionsService::destinationTypes())],
            'ivr_menu_option_target' => [new RoutingTarget('ivr_menu_option_action', byDestination: true, domainUuid: $domainUuid)],
            'ivr_menu_option_description' => ['nullable', 'string', 'max:255', new DialplanText()],
            'ivr_menu_option_enabled' => ['sometimes', 'required', 'boolean'],
        ];
    }

    private function unusedKey(string $domainUuid): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($domainUuid) {
            // The controller answers for an invalid UUID. PostgreSQL would refuse the query.
            if (! Str::isUuid((string) $this->route('ivr_menu_uuid'))) {
                return;
            }

            $current = $this->route('ivr_menu_option_uuid');
            $inUse = IvrMenuOptions::query()
                ->where('domain_uuid', $domainUuid)
                ->where('ivr_menu_uuid', $this->route('ivr_menu_uuid'))
                ->where('ivr_menu_option_digits', $value)
                ->when(Str::isUuid((string) $current), fn ($query) => $query->whereKeyNot($current))
                ->exists();

            if ($inUse) {
                $fail('The virtual receptionist already has this key.');
            }
        };
    }

    public function bodyParameters(): array
    {
        return [
            'ivr_menu_option_digits' => [
                'description' => 'Key or code the caller enters: 1 to 11 characters from 0-9, * and #. Must be unique in the virtual receptionist.',
                'example' => '1',
            ],
            'ivr_menu_option_action' => [
                'description' => 'Destination type.',
                'example' => 'ring_groups',
            ],
            'ivr_menu_option_target' => [
                'description' => 'Destination number. For a bridge use its UUID, and for a recording its filename.',
                'example' => '9000',
            ],
            'ivr_menu_option_description' => [
                'description' => 'Optional description.',
                'example' => 'Sales',
            ],
            'ivr_menu_option_enabled' => [
                'description' => 'Whether the key is enabled. Defaults to true.',
                'example' => true,
            ],
        ];
    }
}
