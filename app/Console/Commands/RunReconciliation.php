<?php

namespace App\Console\Commands;

use App\Services\ReconciliationService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class RunReconciliation extends Command
{
    protected $signature = 'reconciliation:run
        {--repair : Perbaiki ketidaksesuaian yang dapat diselesaikan otomatis}
        {--from= : Tanggal awal periode (YYYY-MM-DD)}
        {--to= : Tanggal akhir periode (YYYY-MM-DD)}';

    protected $description = 'Jalankan rekonsiliasi antara status reservasi, tagihan, dan transaksi pembayaran';

    public function handle(ReconciliationService $reconciliation): int
    {
        $from = $this->option('from') ? Carbon::parse((string) $this->option('from')) : null;
        $to = $this->option('to') ? Carbon::parse((string) $this->option('to')) : null;
        $repair = (bool) $this->option('repair');

        $result = $reconciliation->run($from, $to, null, $repair);
        $run = $result['run'];

        $this->info("Rekonsiliasi {$run->code} selesai.");
        $this->table(
            ['Periode', 'Diperiksa', 'Temuan', 'Diperbaiki', 'Belum selesai'],
            [[
                $run->period_start->toDateString().' s/d '.$run->period_end->toDateString(),
                $run->summary['invoices_checked'] ?? 0,
                $run->summary['discrepancies'] ?? 0,
                $result['repaired'],
                $run->summary['unresolved'] ?? 0,
            ]],
        );

        foreach ($result['discrepancies'] as $discrepancy) {
            $status = $discrepancy['resolved'] ? 'DIPERBAIKI' : 'TEMUAN';
            $this->line(" - [{$status}] {$discrepancy['code']}: {$discrepancy['message']}");
        }

        return self::SUCCESS;
    }
}
