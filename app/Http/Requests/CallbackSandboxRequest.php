<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CallbackSandboxRequest extends FormRequest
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
            'status' => ['required', 'string', 'in:PAID,FAILED'],
            'valid_signature' => ['sometimes', 'boolean'],
            'amount' => ['nullable', 'integer', 'min:1', 'max:1000000000'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }
}
