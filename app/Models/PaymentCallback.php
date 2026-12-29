<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $event_id
 * @property int $payment_id
 * @property int|null $client_id
 * @property string $status
 * @property array<string, mixed> $payload
 * @property bool $signature_valid
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property string $outcome
 * @property string|null $rejection_reason
 * @property Carbon|null $processed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PaymentCallback extends Model
{
    protected $fillable = [
        'event_id',
        'payment_id',
        'client_id',
        'status',
        'payload',
        'signature_valid',
        'ip_address',
        'user_agent',
        'outcome',
        'rejection_reason',
        'processed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'signature_valid' => 'boolean',
            'processed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * @return BelongsTo<SystemClient, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(SystemClient::class, 'client_id');
    }
}
