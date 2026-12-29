<?php

namespace App\Enums;

enum RoomStatus: string
{
    case Available = 'AVAILABLE';
    case Maintenance = 'MAINTENANCE';
    case Inactive = 'INACTIVE';

    public function label(): string
    {
        return match ($this) {
            self::Available => 'Tersedia',
            self::Maintenance => 'Perawatan',
            self::Inactive => 'Nonaktif',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Available => 'success',
            self::Maintenance => 'warning',
            self::Inactive => 'muted',
        };
    }

    /**
     * @return list<array{value: string, label: string, tone: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $status) => [
                'value' => $status->value,
                'label' => $status->label(),
                'tone' => $status->tone(),
            ],
            self::cases(),
        );
    }
}
