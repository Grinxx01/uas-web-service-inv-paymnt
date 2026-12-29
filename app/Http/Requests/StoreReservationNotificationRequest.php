<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreReservationNotificationRequest extends FormRequest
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
            'event_id' => ['required', 'string', 'max:80'],
            'invoice_number' => ['required', 'string', 'max:32'],
            'payment_number' => ['required', 'string', 'max:32'],
            'reservation_id' => ['nullable', 'string', 'max:32'],
            'status' => ['required', 'string', 'in:PAID,FAILED'],
            'amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'paid_at' => ['nullable', 'date'],
        ];
    }
}
