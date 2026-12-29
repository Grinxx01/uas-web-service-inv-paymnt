<?php

namespace App\Console\Commands;

use App\Services\InvoiceService;
use Illuminate\Console\Command;

class ExpireInvoices extends Command
{
    protected $signature = 'invoices:expire';

    protected $description = 'Kedaluwarsakan tagihan lewat jatuh tempo, transaksi pending yang timeout, dan tahanan kamar yang habis';

    public function handle(InvoiceService $invoices): int
    {
        $result = $invoices->expireDue();

        $this->info(sprintf(
            'Selesai: %d tagihan kedaluwarsa, %d reservasi kedaluwarsa, %d pembayaran gagal (timeout).',
            $result['expired_invoices'],
            $result['expired_reservations'],
            $result['failed_payments'],
        ));

        return self::SUCCESS;
    }
}
