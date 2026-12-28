<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BulkDeleteDomainRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() && userCheckPermission('domain_delete');
    }

    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'list', 'min:1'],
            'items.*' => ['bail', 'required', 'uuid', 'distinct'],
        ];
    }
}
