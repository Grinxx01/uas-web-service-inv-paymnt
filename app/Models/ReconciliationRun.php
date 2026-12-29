<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $code
 * @property Carbon $period_start
 * @property Carbon $period_end
 * @property string $status
 * @property array<string, mixed> $summary
 * @property list<array<string, mixed>> $discrepancies
 * @property int $repaired_count
 * @property int|null $run_by
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ReconciliationRun extends Model
{
    protected $fillable = [
        'code',
        'period_start',
        'period_end',
        'status',
        'summary',
        'discrepancies',
        'repaired_count',
        'run_by',
        'started_at',
        'finished_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'summary' => 'array',
            'discrepancies' => 'array',
            'repaired_count' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function runner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'run_by');
    }
}
