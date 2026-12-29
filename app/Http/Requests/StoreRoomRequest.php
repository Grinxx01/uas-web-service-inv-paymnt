<?php

namespace App\Http\Requests;

use App\Enums\RoomStatus;
use App\Enums\RoomType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRoomRequest extends FormRequest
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
            'number' => ['required', 'string', 'max:12', 'unique:rooms,number'],
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(array_column(RoomType::cases(), 'value'))],
            'capacity' => ['required', 'integer', 'min:1', 'max:10'],
            'rate_per_night' => ['required', 'integer', 'min:1000', 'max:100000000'],
            'description' => ['nullable', 'string', 'max:2000'],
            'amenities' => ['nullable', 'array', 'max:20'],
            'amenities.*' => ['string', 'max:60'],
            'image_variant' => ['required', 'string', 'in:standard,deluxe,family,suite,executive'],
            'status' => ['required', Rule::in(array_column(RoomStatus::cases(), 'value'))],
            'floor' => ['required', 'integer', 'min:1', 'max:60'],
        ];
    }
}
