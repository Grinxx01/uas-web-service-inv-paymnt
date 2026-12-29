<?php

namespace App\Http\Requests;

use App\Enums\RoomType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInvoiceRequest extends FormRequest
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
            'reservation_id' => ['required', 'string', 'max:64'],
            'guest_name' => ['nullable', 'string', 'max:120'],
            'guest_email' => ['nullable', 'email', 'max:160'],
            'room_type' => ['nullable', Rule::in(array_column(RoomType::cases(), 'value'))],
            'check_in' => ['nullable', 'date'],
            'check_out' => ['nullable', 'date'],
            'nights' => ['nullable', 'integer', 'min:1', 'max:365'],
            'rate_per_night' => ['nullable', 'integer', 'min:0'],
            'total_amount' => ['required', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
