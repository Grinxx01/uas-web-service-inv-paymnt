<?php

namespace App\Http\Resources;

use App\Models\Room;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Room
 */
class RoomResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'name' => $this->name,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'capacity' => $this->capacity,
            'rate_per_night' => $this->rate_per_night,
            'description' => $this->description,
            'amenities' => $this->amenities ?? [],
            'image_variant' => $this->image_variant,
            'image_url' => $this->imageUrl(),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'status_tone' => $this->status->tone(),
            'floor' => $this->floor,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
