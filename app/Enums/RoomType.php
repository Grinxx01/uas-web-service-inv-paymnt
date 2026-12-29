<?php

namespace App\Enums;

enum RoomType: string
{
    case Standard = 'STANDARD';
    case Deluxe = 'DELUXE';
    case Family = 'FAMILY';
    case Suite = 'SUITE';
    case Executive = 'EXECUTIVE';

    public function label(): string
    {
        return match ($this) {
            self::Standard => 'Standard',
            self::Deluxe => 'Deluxe',
            self::Family => 'Family',
            self::Suite => 'Suite',
            self::Executive => 'Executive',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $type) => ['value' => $type->value, 'label' => $type->label()],
            self::cases(),
        );
    }
}
