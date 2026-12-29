<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Pending = 'PENDING';
    case Paid = 'PAID';
    case Failed = 'FAILED';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu Gateway',
            self::Paid => 'Berhasil',
            self::Failed => 'Gagal',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'info',
            self::Paid => 'success',
            self::Failed => 'danger',
        };
    }

    public function isPending(): bool
    {
        return $this === self::Pending;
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
