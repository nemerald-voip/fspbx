<?php

namespace App\Http\Requests\Api\V1;

use App\Services\Auth\PermissionService;
use Illuminate\Foundation\Http\FormRequest;

class UpdateVoicemailGreetingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && app(PermissionService::class)->userHasPermission(
            $user,
            'voicemail_edit',
            (string) $this->route('domain_uuid')
        );
    }

    public function rules(): array
    {
        return [
            'greeting_name' => ['sometimes', 'required', 'string', 'max:255'],
            'greeting_description' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    public function bodyParameters(): array
    {
        return [
            'greeting_name' => [
                'description' => 'Optional greeting display name.',
                'example' => 'Summer holiday greeting',
            ],
            'greeting_description' => [
                'description' => 'Optional description; may be null.',
                'example' => 'Played in January',
            ],
        ];
    }
}
