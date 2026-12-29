<?php

namespace Database\Factories;

use App\Enums\RoomStatus;
use App\Enums\RoomType;
use App\Models\Room;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Room>
 */
class RoomFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $type = fake()->randomElement(RoomType::cases());

        return [
            'number' => (string) fake()->unique()->numberBetween(100, 999),
            'name' => fake()->randomElement(['Cendana', 'Melati', 'Kamboja', 'Seroja', 'Anggrek', 'Teratai', 'Kenanga', 'Flamboyan']).' '.fake()->numberBetween(1, 99),
            'type' => $type,
            'capacity' => match ($type) {
                RoomType::Suite, RoomType::Executive => 3,
                RoomType::Family => 4,
                default => 2,
            },
            'rate_per_night' => match ($type) {
                RoomType::Standard => 450000,
                RoomType::Deluxe => 675000,
                RoomType::Family => 950000,
                RoomType::Suite => 1450000,
                RoomType::Executive => 2100000,
            },
            'description' => fake()->sentence(12),
            'amenities' => ['Wi-Fi', 'AC', 'TV'],
            'image_variant' => strtolower($type->value),
            'status' => RoomStatus::Available,
            'floor' => fake()->numberBetween(1, 5),
        ];
    }

    public function maintenance(): static
    {
        return $this->state(fn () => ['status' => RoomStatus::Maintenance]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['status' => RoomStatus::Inactive]);
    }

    public function ofType(RoomType $type): static
    {
        return $this->state(fn () => [
            'type' => $type,
            'image_variant' => Str::lower($type->value),
        ]);
    }

    public function priced(int $rate): static
    {
        return $this->state(fn () => ['rate_per_night' => $rate]);
    }
}
