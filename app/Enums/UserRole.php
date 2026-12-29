<?php

namespace App\Enums;

enum UserRole: string
{
    case Tamu = 'tamu';
    case FrontDesk = 'front_desk';
    case AdminReservasi = 'admin_reservasi';
    case AdminPembayaran = 'admin_pembayaran';
    case Manajemen = 'manajemen';

    public function label(): string
    {
        return match ($this) {
            self::Tamu => 'Tamu',
            self::FrontDesk => 'Staf Front Desk',
            self::AdminReservasi => 'Admin Sistem Reservasi',
            self::AdminPembayaran => 'Admin Sistem Pembayaran',
            self::Manajemen => 'Manajemen Hotel',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Tamu => 'Tamu',
            self::FrontDesk => 'Front Desk',
            self::AdminReservasi => 'Admin Reservasi',
            self::AdminPembayaran => 'Admin Pembayaran',
            self::Manajemen => 'Manajemen',
        };
    }

    public function isStaff(): bool
    {
        return $this !== self::Tamu;
    }

    public function canManageReservations(): bool
    {
        return in_array($this, [self::FrontDesk, self::AdminReservasi], true);
    }

    public function canManagePayments(): bool
    {
        return $this === self::AdminPembayaran;
    }

    public function canViewManagement(): bool
    {
        return in_array($this, [self::AdminReservasi, self::AdminPembayaran, self::Manajemen], true);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $role) => ['value' => $role->value, 'label' => $role->label()],
            self::cases(),
        );
    }
}
