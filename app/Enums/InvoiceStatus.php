<?php

namespace App\Enums;

enum InvoiceStatus: string
{
    case Unpaid = 'UNPAID';
    case Paid = 'PAID';
    case Failed = 'FAILED';
    case Expired = 'EXPIRED';
    case Cancelled = 'CANCELLED';

    public function label(): string
    {
        return match ($this) {
            self::Unpaid => 'Belum Dibayar',
            self::Paid => 'Lunas',
            self::Failed => 'Pembayaran Gagal',
            self::Expired => 'Kedaluwarsa',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Unpaid => 'warning',
            self::Paid => 'success',
            self::Failed => 'danger',
            self::Expired => 'muted',
            self::Cancelled => 'neutral',
        };
    }

    public function isPayable(): bool
    {
        return in_array($this, [self::Unpaid, self::Failed], true);
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Paid, self::Expired, self::Cancelled], true);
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
