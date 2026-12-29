<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TransitionReservationRequest extends FormRequest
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
            'status' => ['required', 'string', 'in:CANCELLED,CHECKED_IN,CHECKED_OUT'],
            'reason' => ['nullable', 'string', 'max:255'],
            'version' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
