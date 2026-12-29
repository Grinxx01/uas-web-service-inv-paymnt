<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSystemClientRequest extends FormRequest
{
    /**
     * @return list<string>
     */
    public static function availableScopes(): array
    {
        return [
            'invoices:write',
            'invoices:read',
            'payments:callback',
            'payments:read',
            'reservations:write',
            'reservations:read',
        ];
    }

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
            'name' => ['required', 'string', 'max:120'],
            'client_id' => ['required', 'string', 'max:64', 'alpha_dash', 'unique:system_clients,client_id'],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => ['required', 'string', Rule::in(self::availableScopes())],
            'allowed_ips' => ['nullable', 'array', 'max:20'],
            'allowed_ips.*' => ['ip'],
            'signing_secret' => ['sometimes', 'boolean'],
        ];
    }
}
