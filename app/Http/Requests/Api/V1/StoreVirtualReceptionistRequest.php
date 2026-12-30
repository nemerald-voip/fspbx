<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Recordings;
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

class StoreVirtualReceptionistRequest extends FormRequest
{
    protected string $permission = 'ivr_menu_add';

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
        $current = $this->route('ivr_menu_uuid');
        $unique = new UniqueExtension(Str::isUuid((string) $current) ? $current : null, $domainUuid);
        $sound = new AvailableSound($domainUuid);
        $text = new DialplanText();

        return [
            'ivr_menu_name' => ['required', 'string', 'max:75', $text],
            // This number becomes a regular expression in the dialplan, so only digits are allowed.
            'ivr_menu_extension' => ['bail', 'required', 'string', 'regex:/^\d{2,20}\z/', $unique],
            'ivr_menu_enabled' => ['sometimes', 'required', 'boolean'],
            'ivr_menu_description' => ['nullable', 'string', 'max:100', $text],
            'ivr_menu_greet_long' => ['bail', 'nullable', 'string', 'max:255', Rule::exists(Recordings::class, 'recording_filename')->where('domain_uuid', $domainUuid)],
            'ivr_menu_timeout' => ['sometimes', 'required', 'numeric', 'between:0.5,60'],
            'repeat_prompt' => ['sometimes', 'required', 'integer', 'between:1,5'],
            'ivr_menu_digit_len' => ['sometimes', 'required', 'integer', 'between:1,11'],
            'ivr_menu_direct_dial' => ['sometimes', 'required', 'boolean'],
            'ivr_menu_pin_number' => ['nullable', 'string', 'regex:/^\d{1,20}\z/'],
            'ivr_menu_ringback' => ['bail', 'sometimes', 'required', 'string', $this->availableRingback($domainUuid)],
            'ivr_menu_invalid_sound' => ['bail', 'sometimes', 'required', 'string', $sound],
            'ivr_menu_exit_sound' => ['bail', 'sometimes', 'required', 'string', $sound],
            'ivr_menu_cid_prefix' => ['nullable', 'string', 'max:25', $text],
            'ivr_menu_exit_action' => ['required_with:ivr_menu_exit_target', 'nullable', 'string', Rule::in(CallRoutingOptionsService::destinationTypes())],
            'ivr_menu_exit_target' => [new RoutingTarget('ivr_menu_exit_action', byDestination: true, domainUuid: $domainUuid)],
        ];
    }

    /** The value goes into a FreeSWITCH variable, so accept only what the web form offers for this domain. */
    private function availableRingback(string $domainUuid): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($domainUuid) {
            $tones = array_merge(...array_column(getRingBackTonesCollectionGrouped($domainUuid), 'items'));

            if (! in_array($value, array_column($tones, 'value'), true)) {
                $fail('The :attribute must be a ringback tone that is available in this domain.');
            }
        };
    }

    public function bodyParameters(): array
    {
        return [
            'ivr_menu_name' => [
                'description' => 'Display name.',
                'example' => 'Main Menu',
            ],
            'ivr_menu_extension' => [
                'description' => 'Number used to reach the virtual receptionist. Digits only. Must be unique in the domain.',
                'example' => '9150',
            ],
            'ivr_menu_enabled' => [
                'description' => 'Whether the virtual receptionist is enabled. Defaults to true.',
                'example' => true,
            ],
            'ivr_menu_description' => [
                'description' => 'Optional description.',
                'example' => 'Office hours menu',
            ],
            'ivr_menu_greet_long' => [
                'description' => 'Greeting callers hear: the filename of a recording in this domain.',
                'example' => 'main-menu.wav',
            ],
            'ivr_menu_timeout' => [
                'description' => 'Seconds to wait for a key press, from 0.5 to 60.',
                'example' => 3,
            ],
            'repeat_prompt' => [
                'description' => 'How many times the greeting plays before the exit destination is used, from 1 to 5. Defaults to 3.',
                'example' => 3,
            ],
            'ivr_menu_digit_len' => [
                'description' => 'Most digits a caller can enter, from 1 to 11.',
                'example' => 5,
            ],
            'ivr_menu_direct_dial' => [
                'description' => 'Whether callers can dial an extension directly.',
                'example' => false,
            ],
            'ivr_menu_pin_number' => [
                'description' => 'PIN for the virtual receptionist. Digits only. Never returned. Null to remove it.',
                'example' => '4821',
            ],
            'ivr_menu_ringback' => [
                'description' => 'Sound callers hear while a destination rings: a ringtone, music on hold or stream the web form offers for this domain.',
                'example' => '${us-ring}',
            ],
            'ivr_menu_invalid_sound' => [
                'description' => 'Sound played after an invalid entry: a recording filename from this domain or an installed sound.',
                'example' => 'ivr/ivr-that_was_an_invalid_entry.wav',
            ],
            'ivr_menu_exit_sound' => [
                'description' => 'Sound played before the exit destination is used.',
                'example' => 'silence_stream://100',
            ],
            'ivr_menu_cid_prefix' => [
                'description' => 'Prefix added to the caller ID name.',
                'example' => 'Main',
            ],
            'ivr_menu_exit_action' => [
                'description' => 'Destination type used when the caller presses nothing valid. Null to remove it.',
                'example' => 'voicemails',
            ],
            'ivr_menu_exit_target' => [
                'description' => 'Exit destination number. For a bridge use its UUID, and for a recording its filename.',
                'example' => '1001',
            ],
        ];
    }
}
