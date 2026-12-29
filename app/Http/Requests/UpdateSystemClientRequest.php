<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSystemClientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'scopes' => ['sometimes', 'required', 'array', 'min:1'],
            'scopes.*' => ['required', 'string', Rule::in(StoreSystemClientRequest::availableScopes())],
            'allowed_ips' => ['nullable', 'array', 'max:20'],
            'allowed_ips.*' => ['ip'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
