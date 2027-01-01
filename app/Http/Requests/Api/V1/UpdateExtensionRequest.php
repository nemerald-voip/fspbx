<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Extensions;
use App\Rules\RoutingTarget;
use App\Rules\UniqueExtension;
use App\Services\CallRoutingOptionsService;
use App\Services\ExtensionForwardingService;
use App\Services\PhoneNumberService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Knuckles\Scribe\Attributes\BodyParam;
use libphonenumber\PhoneNumberFormat;

#[BodyParam(
    'user_record', 'string', 'Calls to record for this extension. Send `null` to turn extension recording off. Omit this field to keep the current setting.',
    required: false, example: 'outbound', enum: [...Extensions::RECORDING_MODES, null], nullable: true,
)]
class UpdateExtensionRequest extends FormRequest
{
    public function authorize(): bool
    {
        // API uses route middleware for permissions + domain scope
        return true;
    }

    public function rules(): array
    {
        $domainUuid = (string) $this->route('domain_uuid');
        $currentUuid = (string) $this->route('extension_uuid');

        return [
            // allow updating the extension number, but it must remain unique within domain
            'extension' => ['sometimes', 'numeric', new UniqueExtension($currentUuid, $domainUuid)],

            'directory_first_name' => ['sometimes', 'nullable', 'string', 'max:60'],
            'directory_last_name'  => ['sometimes', 'nullable', 'string', 'max:60'],

            'voicemail_mail_to' => ['sometimes', 'nullable', 'email', 'max:255'],
            'voicemail_sms_to'  => ['sometimes', 'nullable', 'string'],

            'description' => ['sometimes', 'nullable', 'string'],
            'suspended'   => ['sometimes', 'nullable', 'boolean'],

            'do_not_disturb' => ['sometimes', 'boolean'],
            'enabled'        => ['sometimes', 'boolean'],
            'call_timeout'   => ['sometimes', 'string'],

            'directory_visible'       => ['sometimes', 'boolean'],
            'directory_exten_visible' => ['sometimes', 'boolean'],

            'user_record' => ['sometimes', 'nullable', 'string', Rule::in(Extensions::RECORDING_MODES)],

            'call_screen_enabled' => ['sometimes', 'boolean'],

            'max_registrations' => ['sometimes', 'nullable', 'string'],
            'limit_max'         => ['sometimes', 'nullable', 'string'],
            'limit_destination' => ['sometimes', 'nullable', 'string'],
            'toll_allow'        => ['sometimes', 'nullable', 'string'],
            'call_group'        => ['sometimes', 'nullable', 'string'],
            'hold_music'        => ['sometimes', 'nullable', 'string'],
            'cidr'              => ['sometimes', 'nullable', 'string'],

            'sip_force_contact' => ['sometimes', 'nullable', 'string'],
            'sip_force_expires' => ['sometimes', 'nullable', 'string'],
            'sip_bypass_media'  => ['sometimes', 'nullable', 'string'],

            'mwi_account'           => ['sometimes', 'nullable', 'string'],
            'absolute_codec_string' => ['sometimes', 'nullable', 'string'],
            'dial_string'           => ['sometimes', 'nullable', 'string'],
            'force_ping'            => ['sometimes', 'nullable', 'string'],

            'auth_acl' => ['sometimes', 'nullable', 'string'],

            'outbound_caller_id_number'  => ['sometimes', 'nullable', 'string'],
            'emergency_caller_id_number' => ['sometimes', 'nullable', 'string'],
            'outbound_caller_id_name'    => ['sometimes', 'nullable', 'string'],
            'emergency_caller_id_name'   => ['sometimes', 'nullable', 'string'],

            // Voicemail control:
            // - If omitted: keep existing behavior (no change)
            // - If provided:
            //    - true => ensure voicemail exists (create/update)
            //    - false => disable/delete voicemail (you choose behavior)
            'voicemail_enabled' => ['sometimes', 'boolean'],

            'voicemail_id' => ['sometimes'],
            'voicemail_file' => ['sometimes', 'nullable', Rule::in(['attach', 'link', ''])],

            'voicemail_local_after_email'      => ['sometimes', 'boolean'],
            'voicemail_transcription_enabled'  => ['sometimes', 'boolean'],
            'voicemail_description'            => ['sometimes', 'nullable', 'string'],
            'voicemail_password'               => ['sometimes', 'nullable', 'numeric'],
            'voicemail_tutorial'               => ['sometimes', 'boolean'],
            'voicemail_recording_instructions' => ['sometimes', 'boolean'],

            // Each forwarding field also needs its own permission, which the controller checks.
            ...$this->forwardingRules($domainUuid),
            'follow_me' => ['sometimes', 'required', 'array:enabled,destinations'],
            'follow_me.enabled' => ['sometimes', 'required', 'boolean'],
            'follow_me.destinations' => ['sometimes', 'array', 'list', 'max:20'],
            'follow_me.destinations.*' => ['array:destination,delay,timeout,prompt'],
            'follow_me.destinations.*.destination' => ['required', $this->phoneNumberRule()],
            'follow_me.destinations.*.delay' => ['sometimes', 'required', 'integer', 'min:0', 'max:600'],
            'follow_me.destinations.*.timeout' => ['sometimes', 'required', 'integer', 'min:1', 'max:600'],
            'follow_me.destinations.*.prompt' => ['sometimes', 'required', 'boolean'],
            'user_context' => ['sometimes', 'filled', 'string', 'max:255'],
        ];
    }

    private function forwardingRules(string $domainUuid): array
    {
        $rules = [];

        foreach (ExtensionForwardingService::forwardingTypes() as $type) {
            $rules[$type] = ['sometimes', 'required', 'array:enabled,action,target'];
            $rules["{$type}.enabled"] = ['sometimes', 'required', 'boolean'];
            $rules["{$type}.action"] = ["required_with:{$type}.target", 'string', Rule::in(CallRoutingOptionsService::forwardingDestinationTypes())];
            $rules["{$type}.target"] = $this->input("{$type}.action") === 'external'
                ? ['required', $this->phoneNumberRule()]
                : ["required_with:{$type}.action", new RoutingTarget('action', byDestination: true, domainUuid: $domainUuid)];
        }

        return $rules;
    }

    /** Digits with an optional leading +, so nothing else can reach a dial string. */
    private function phoneNumberRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if ((! is_string($value) && ! is_int($value)) || preg_match('/^\+?\d{1,32}\z/', (string) $value) !== 1) {
                $fail('The :attribute must contain only digits, with an optional leading +.');
            }
        };
    }

    /** Drop the usual phone number punctuation. Anything else is left for validation to reject. */
    private function withoutPunctuation(mixed $value): mixed
    {
        return is_string($value) ? preg_replace('/[\s().-]+/', '', $value) : $value;
    }

    public function prepareForValidation()
    {
        if ($this->has('voicemail_file')) {
            $this->merge([
                'voicemail_file' => in_array($this->input('voicemail_file'), ['attach', 'link'], true)
                    ? $this->input('voicemail_file')
                    : '',
            ]);
        }

        foreach (ExtensionForwardingService::forwardingTypes() as $type) {
            $forward = $this->input($type);
            if (is_array($forward) && ($forward['action'] ?? null) === 'external' && isset($forward['target'])) {
                $this->merge([$type => ['target' => $this->withoutPunctuation($forward['target'])] + $forward]);
            }
        }

        $followMe = $this->input('follow_me');
        if (is_array($followMe) && is_array($followMe['destinations'] ?? null)) {
            foreach ($followMe['destinations'] as $index => $destination) {
                if (is_array($destination) && isset($destination['destination'])) {
                    $followMe['destinations'][$index]['destination'] = $this->withoutPunctuation($destination['destination']);
                }
            }
            $this->merge(['follow_me' => $followMe]);
        }

        $phoneNumbers = app(PhoneNumberService::class);
        foreach (['outbound_caller_id_number', 'emergency_caller_id_number'] as $field) {
            if (array_key_exists($field, $this->all())) {
                $this->merge([
                    $field => $phoneNumbers->formatForDomain(
                        $this->input($field),
                        (string) $this->route('domain_uuid'),
                        PhoneNumberFormat::E164
                    ),
                ]);
            }
        }
    }

    public function bodyParameters(): array
    {
        return [
            // --- Core identity ---
            'extension' => [
                'description' => 'Numeric extension number. If omitted, value is unchanged.',
                'example' => '1001',
            ],
            'directory_first_name' => [
                'description' => 'Omit to keep the current first name. Send `null` to clear it.',
                'example' => 'Front',
            ],
            'directory_last_name' => [
                'description' => 'Last name for directory display. If omitted, value is unchanged.',
                'example' => 'Desk',
            ],

            // --- Labels / status ---
            'description' => [
                'description' => 'Optional description/label. If omitted, value is unchanged.',
                'example' => 'Main reception phone',
            ],
            'suspended' => [
                'description' => 'Whether the extension is suspended. If omitted, value is unchanged.',
                'example' => 'false',
            ],
            'enabled' => [
                'description' => 'Whether the extension is enabled. If omitted, value is unchanged.',
                'example' => 'true',
            ],
            'do_not_disturb' => [
                'description' => 'Enable Do Not Disturb for this extension. If omitted, value is unchanged.',
                'example' => 'false',
            ],
            'call_timeout' => [
                'description' => 'Ring timeout in seconds. If omitted, value is unchanged.',
                'example' => '25',
            ],

            // --- Directory visibility ---
            'directory_visible' => [
                'description' => 'Whether this user is visible in the directory (dial-by-name). If omitted, value is unchanged.',
                'example' => 'true',
            ],
            'directory_exten_visible' => [
                'description' => 'Whether the extension number is visible in the directory (dial-by-name). If omitted, value is unchanged.',
                'example' => 'true',
            ],

            // --- Call screening ---
            'call_screen_enabled' => [
                'description' => 'Whether call screening is enabled. If omitted, value is unchanged.',
                'example' => 'false',
            ],

            // --- Limits / registrations ---
            'max_registrations' => [
                'description' => 'Maximum allowed SIP registrations for this extension. If omitted, value is unchanged.',
                'example' => '1',
            ],
            'limit_max' => [
                'description' => 'Max number of allowed outgoing calls. If omitted, value is unchanged.',
                'example' => '5',
            ],
            'limit_destination' => [
                'description' => 'Limit destination. If omitted, value is unchanged.',
                'example' => '!USER_BUSY',
            ],

            // --- Dial permissions / groups ---
            'toll_allow' => [
                'description' => 'Toll allow string (e.g., domestic, international, local). If omitted, value is unchanged.',
                'example' => 'domestic',
            ],
            'call_group' => [
                'description' => 'Call group string. Users in the same call group can use call pickup/intercept. If omitted, value is unchanged.',
                'example' => 'sales',
            ],

            // --- Music on hold ---
            'hold_music' => [
                'description' => 'Music on hold source/category. If omitted, value is unchanged.',
                'example' => 'local_stream://default',
            ],

            // --- Network / security ---
            'cidr' => [
                'description' => 'CIDR/network restriction (if used by your security/dialplan rules). If omitted, value is unchanged.',
                'example' => '192.168.1.0/24',
            ],
            'auth_acl' => [
                'description' => 'Auth ACL name (if used for registration/auth restrictions). If omitted, value is unchanged.',
                'example' => 'localnet',
            ],

            // --- SIP knobs ---
            'sip_force_contact' => [
                'description' => 'SIP force-contact setting. If omitted, value is unchanged.',
                'example' => 'NDLB-connectile-dysfunction',
            ],
            'sip_force_expires' => [
                'description' => 'SIP force-expires setting. If omitted, value is unchanged.',
                'example' => '300',
            ],
            'sip_bypass_media' => [
                'description' => 'SIP bypass-media setting. If omitted, value is unchanged.',
                'example' => 'false',
            ],
            'mwi_account' => [
                'description' => 'MWI account string. If omitted, value is unchanged.',
                'example' => '1001@your-domain.com',
            ],
            'absolute_codec_string' => [
                'description' => 'Absolute codec string. If omitted, value is unchanged.',
                'example' => 'PCMU,PCMA,OPUS',
            ],
            'dial_string' => [
                'description' => 'Custom dial string. If omitted, value is unchanged.',
                'example' => '{sip_invite_domain=${domain_name}}${sofia_contact(${dialed_user}@${dialed_domain})}',
            ],
            'force_ping' => [
                'description' => 'Force ping setting. If omitted, value is unchanged.',
                'example' => 'true',
            ],

            // --- Caller ID ---
            'outbound_caller_id_number' => [
                'description' => 'Outbound caller ID number. Valid national numbers are normalized to E.164 using the domain country. If omitted, value is unchanged.',
                'example' => '+12135551212',
            ],
            'outbound_caller_id_name' => [
                'description' => 'Outbound caller ID name. If omitted, value is unchanged.',
                'example' => 'Front Desk',
            ],
            'emergency_caller_id_number' => [
                'description' => 'Emergency caller ID number. Valid national numbers are normalized to E.164 using the domain country. If omitted, value is unchanged.',
                'example' => '+12135559876',
            ],
            'emergency_caller_id_name' => [
                'description' => 'Emergency caller ID name. If omitted, value is unchanged.',
                'example' => 'Front Desk',
            ],

            // --- Voicemail ---
            'voicemail_enabled' => [
                'description' => 'Whether voicemail should be enabled. If omitted, value is unchanged.',
                'example' => 'true',
            ],
            'voicemail_password' => [
                'description' => 'Voicemail PIN/password. If omitted, value is unchanged.',
                'example' => '1001',
            ],
            // --- Contact / notifications ---
            'voicemail_mail_to' => [
                'description' => 'Email address for voicemail-to-email notifications. If omitted, value is unchanged.',
                'example' => 'frontdesk@example.com',
            ],
            'voicemail_sms_to' => [
                'description' => 'Optional SMS destination for voicemail alerts. If omitted, value is unchanged.',
                'example' => '+12135551212',
            ],
            'voicemail_file' => [
                'description' => 'Voicemail delivery mode. Use "attach" to attach the recording, "link" to email a signed download link, or blank for notification only. If omitted, value is unchanged.',
                'example' => 'link',
            ],
            'voicemail_local_after_email' => [
                'description' => 'Whether to keep voicemail local after emailing it. If omitted, value is unchanged.',
                'example' => 'true',
            ],
            'voicemail_transcription_enabled' => [
                'description' => 'Whether voicemail transcription is enabled. If omitted, value is unchanged.',
                'example' => 'true',
            ],
            'voicemail_tutorial' => [
                'description' => 'Whether voicemail tutorial is enabled. If omitted, value is unchanged.',
                'example' => 'true',
            ],
            'voicemail_recording_instructions' => [
                'description' => 'Whether voicemail recording instructions are enabled. If omitted, value is unchanged.',
                'example' => 'true',
            ],
            'voicemail_description' => [
                'description' => 'Optional voicemail description/label. If omitted, value is unchanged.',
                'example' => 'Front Desk Voicemail',
            ],
            'voicemail_destinations' => [
                'description' => 'Optional voicemail destinations array (if used by your routing). If omitted, value is unchanged.',
                'example' => '[]',
            ],

            // --- Forwarding and follow me ---
            'forward_all' => [
                'description' => 'Forwarding for all calls. Omitted fields inside the object are unchanged. Requires the `extension_forward_all` permission.',
                'example' => ['enabled' => true, 'action' => 'extensions', 'target' => '1002'],
            ],
            'forward_all.enabled' => [
                'description' => 'Whether this forwarding is on. A target must be stored or sent to turn it on.',
                'example' => true,
            ],
            'forward_all.action' => [
                'description' => 'Destination type. Required with `target`. Use `external` for an outside number.',
                'example' => 'extensions',
            ],
            'forward_all.target' => [
                'description' => 'Destination number for the selected action. Required with `action`.',
                'example' => '1002',
            ],
            'forward_busy' => [
                'description' => 'Forwarding for calls that arrive while the extension is busy. Omitted fields inside the object are unchanged. Requires the `extension_forward_busy` permission.',
                'example' => ['enabled' => true, 'action' => 'extensions', 'target' => '1002'],
            ],
            'forward_busy.enabled' => [
                'description' => 'Whether this forwarding is on. A target must be stored or sent to turn it on.',
                'example' => true,
            ],
            'forward_busy.action' => [
                'description' => 'Destination type. Required with `target`. Use `external` for an outside number.',
                'example' => 'extensions',
            ],
            'forward_busy.target' => [
                'description' => 'Destination number for the selected action. Required with `action`.',
                'example' => '1002',
            ],
            'forward_no_answer' => [
                'description' => 'Forwarding for calls that are not answered. Omitted fields inside the object are unchanged. Requires the `extension_forward_no_answer` permission.',
                'example' => ['enabled' => true, 'action' => 'extensions', 'target' => '1002'],
            ],
            'forward_no_answer.enabled' => [
                'description' => 'Whether this forwarding is on. A target must be stored or sent to turn it on.',
                'example' => true,
            ],
            'forward_no_answer.action' => [
                'description' => 'Destination type. Required with `target`. Use `external` for an outside number.',
                'example' => 'extensions',
            ],
            'forward_no_answer.target' => [
                'description' => 'Destination number for the selected action. Required with `action`.',
                'example' => '1002',
            ],
            'forward_user_not_registered' => [
                'description' => 'Forwarding for calls that arrive while no device is registered. Omitted fields inside the object are unchanged. Requires the `extension_forward_not_registered` permission.',
                'example' => ['enabled' => true, 'action' => 'extensions', 'target' => '1002'],
            ],
            'forward_user_not_registered.enabled' => [
                'description' => 'Whether this forwarding is on. A target must be stored or sent to turn it on.',
                'example' => true,
            ],
            'forward_user_not_registered.action' => [
                'description' => 'Destination type. Required with `target`. Use `external` for an outside number.',
                'example' => 'extensions',
            ],
            'forward_user_not_registered.target' => [
                'description' => 'Destination number for the selected action. Required with `action`.',
                'example' => '1002',
            ],
            'follow_me' => [
                'description' => 'Follow me (call sequence). Omitted fields inside the object are unchanged. Requires the `extension_call_sequence` permission.',
                'example' => ['enabled' => true, 'destinations' => [['destination' => '1001', 'delay' => 0, 'timeout' => 20, 'prompt' => false]]],
            ],
            'follow_me.enabled' => [
                'description' => 'Whether follow me is on. At least one destination must be stored or sent to turn it on.',
                'example' => true,
            ],
            'follow_me.destinations' => [
                'description' => 'Replaces the whole list, in ring order (max 20). Include the extension itself to keep its own devices ringing.',
                'example' => [['destination' => '1001', 'delay' => 0, 'timeout' => 20, 'prompt' => false]],
            ],
            'follow_me.destinations.*.destination' => [
                'description' => 'Extension or outside number. Digits with an optional leading +.',
                'example' => '+12135551212',
            ],
            'follow_me.destinations.*.delay' => [
                'description' => 'Seconds to wait before ringing this destination. Defaults to 0.',
                'example' => 20,
            ],
            'follow_me.destinations.*.timeout' => [
                'description' => 'Seconds to ring this destination. Defaults to 30.',
                'example' => 30,
            ],
            'follow_me.destinations.*.prompt' => [
                'description' => 'Whether the person answering must confirm the call. Defaults to false.',
                'example' => true,
            ],
            'user_context' => [
                'description' => 'Omit to keep the current routing. Use the account’s domain name for normal routing or `public` to apply inbound routes to calls from this extension. Setting this field requires the `extension_user_context` permission.',
                'example' => 'public',
            ],
        ];
    }
}
