<?php

namespace App\Http\Requests\Api\V1;

use App\Services\Auth\PermissionService;
use Illuminate\Foundation\Http\FormRequest;

class StoreVoicemailGreetingRequest extends FormRequest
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
            'greeting_name' => ['required', 'string', 'max:255'],
            'greeting_description' => ['nullable', 'string', 'max:255'],
            'file' => ['required', 'file', 'max:51200', 'mimes:wav,mp3,m4a'],
        ];
    }

    public function bodyParameters(): array
    {
        return [
            'greeting_name' => [
                'description' => 'The greeting display name.',
                'example' => 'Holiday greeting',
            ],
            'greeting_description' => [
                'description' => 'Optional description.',
                'example' => 'Played while the office is closed',
            ],
            'file' => [
                'description' => 'WAV, MP3, or M4A audio file. Maximum size: 50 MB.',
            ],
        ];
    }
}
