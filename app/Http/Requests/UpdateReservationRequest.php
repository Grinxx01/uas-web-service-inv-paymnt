<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateReservationRequest extends FormRequest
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
            'room_id' => ['sometimes', 'required', 'integer', 'exists:rooms,id'],
            'check_in' => ['sometimes', 'required', 'date'],
            'check_out' => ['sometimes', 'required', 'date'],
            'guests' => ['nullable', 'integer', 'min:1', 'max:10'],
            'guest_name' => ['nullable', 'string', 'max:120'],
            'guest_email' => ['nullable', 'email', 'max:160'],
            'guest_phone' => ['nullable', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'version' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $checkIn = $this->input('check_in');
                $checkOut = $this->input('check_out');

                if ($checkIn !== null && $checkOut !== null && strtotime((string) $checkOut) <= strtotime((string) $checkIn)) {
                    $validator->errors()->add('check_out', 'Tanggal check-out harus setelah tanggal check-in.');
                }

                $user = $this->user();

                if ($user !== null && $user->role !== UserRole::Tamu && $this->has('guest_name') && blank($this->input('guest_name'))) {
                    $validator->errors()->add('guest_name', 'Nama tamu tidak boleh kosong.');
                }
            },
        ];
    }
}
