<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case VirtualAccount = 'VIRTUAL_ACCOUNT';
    case BankTransfer = 'BANK_TRANSFER';
    case Qris = 'QRIS';
    case EWallet = 'EWALLET';
    case Cash = 'CASH';

    public function label(): string
    {
        return match ($this) {
            self::VirtualAccount => 'Virtual Account',
            self::BankTransfer => 'Transfer Bank',
            self::Qris => 'QRIS',
            self::EWallet => 'E-Wallet',
            self::Cash => 'Tunai',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $method) => ['value' => $method->value, 'label' => $method->label()],
            self::cases(),
        );
    }
}
