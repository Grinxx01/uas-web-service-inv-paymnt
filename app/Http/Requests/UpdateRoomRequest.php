<?php

namespace App\Http\Requests;

use App\Enums\RoomStatus;
use App\Enums\RoomType;
use App\Models\Room;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRoomRequest extends FormRequest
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
        $room = $this->route('room');
        $roomId = $room instanceof Room ? $room->id : $room;

        return [
            'number' => ['sometimes', 'required', 'string', 'max:12', Rule::unique('rooms', 'number')->ignore($roomId)],
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'type' => ['sometimes', 'required', Rule::in(array_column(RoomType::cases(), 'value'))],
            'capacity' => ['sometimes', 'required', 'integer', 'min:1', 'max:10'],
            'rate_per_night' => ['sometimes', 'required', 'integer', 'min:1000', 'max:100000000'],
            'description' => ['nullable', 'string', 'max:2000'],
            'amenities' => ['nullable', 'array', 'max:20'],
            'amenities.*' => ['string', 'max:60'],
            'image_variant' => ['sometimes', 'required', 'string', 'in:standard,deluxe,family,suite,executive'],
            'status' => ['sometimes', 'required', Rule::in(array_column(RoomStatus::cases(), 'value'))],
            'floor' => ['sometimes', 'required', 'integer', 'min:1', 'max:60'],
        ];
    }
}
