<?php

namespace App\Services;

use App\Models\DocumentSequence;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class DocumentNumberService
{
    /**
     * Generate the next sequential document number, e.g. INV-2026-00001.
     *
     * Callers should already be inside a database transaction so the row lock
     * is held until the related record is written.
     */
    public function next(string $key, ?int $year = null): string
    {
        $year ??= (int) now()->format('Y');
        $prefix = match ($key) {
            'reservation' => 'RSV',
            'invoice' => 'INV',
            'payment' => 'PAY',
            'reconciliation' => 'REC',
            default => strtoupper(substr($key, 0, 3)),
        };

        $sequence = DocumentSequence::query()
            ->where('key', $key)
            ->where('year', $year)
            ->lockForUpdate()
            ->first();

        if (! $sequence) {
            try {
                $sequence = DocumentSequence::query()->create([
                    'key' => $key,
                    'year' => $year,
                    'last_number' => 0,
                ]);
            } catch (QueryException) {
                $sequence = DocumentSequence::query()
                    ->where('key', $key)
                    ->where('year', $year)
                    ->lockForUpdate()
                    ->firstOrFail();
            }
        }

        $next = $sequence->last_number + 1;

        DocumentSequence::query()
            ->whereKey($sequence->getKey())
            ->update(['last_number' => $next, 'updated_at' => now()]);

        return sprintf('%s-%d-%05d', $prefix, $year, $next);
    }

    /**
     * Keep sequence counters aligned after importing existing records.
     */
    public function sync(string $key, int $year, int $lastNumber): void
    {
        $sequence = DocumentSequence::query()->firstOrNew(['key' => $key, 'year' => $year]);
        $sequence->last_number = max($sequence->last_number ?? 0, $lastNumber);
        $sequence->save();
    }

    /**
     * @param  callable(): mixed  $callback
     */
    public function transactional(callable $callback): mixed
    {
        return DB::transaction($callback);
    }
}
