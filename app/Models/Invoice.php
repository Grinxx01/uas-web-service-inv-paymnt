<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use App\Enums\UserRole;
use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $number
 * @property int $reservation_id
 * @property string $reservation_code
 * @property string $guest_name
 * @property string|null $guest_email
 * @property string $room_type
 * @property Carbon $check_in
 * @property Carbon $check_out
 * @property int $nights
 * @property int $rate_per_night
 * @property int $subtotal
 * @property int $tax_amount
 * @property int $total_amount
 * @property int $amount_paid
 * @property InvoiceStatus $status
 * @property Carbon $due_date
 * @property Carbon|null $paid_at
 * @property Carbon|null $expired_at
 * @property Carbon|null $failed_at
 * @property string|null $last_failure_reason
 * @property int|null $created_by_client_id
 * @property string|null $idempotency_key
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use HasFactory;

    protected $fillable = [
        'number',
        'reservation_id',
        'reservation_code',
        'guest_name',
        'guest_email',
        'room_type',
        'check_in',
        'check_out',
        'nights',
        'rate_per_night',
        'subtotal',
        'tax_amount',
        'total_amount',
        'amount_paid',
        'status',
        'due_date',
        'paid_at',
        'expired_at',
        'failed_at',
        'last_failure_reason',
        'created_by_client_id',
        'idempotency_key',
        'notes',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'UNPAID',
        'amount_paid' => 0,
        'tax_amount' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'check_in' => 'date',
            'check_out' => 'date',
            'due_date' => 'datetime',
            'paid_at' => 'datetime',
            'expired_at' => 'datetime',
            'failed_at' => 'datetime',
            'nights' => 'integer',
            'rate_per_night' => 'integer',
            'subtotal' => 'integer',
            'tax_amount' => 'integer',
            'total_amount' => 'integer',
            'amount_paid' => 'integer',
            'status' => InvoiceStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Reservation, $this>
     */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /**
     * @return BelongsTo<SystemClient, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(SystemClient::class, 'created_by_client_id');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderByDesc('id');
    }

    /**
     * @param  Builder<Invoice>  $query
     */
    public function scopePayable(Builder $query): void
    {
        $query->whereIn('status', [InvoiceStatus::Unpaid->value, InvoiceStatus::Failed->value]);
    }

    /**
     * @param  Builder<Invoice>  $query
     */
    public function scopeOverdue(Builder $query): void
    {
        $query->payable()->where('due_date', '<=', now());
    }

    /**
     * @param  Builder<Invoice>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->role !== UserRole::Tamu) {
            return;
        }

        $query->where(function (Builder $builder) use ($user): void {
            $builder->where('guest_email', $user->email)
                ->orWhereHas('reservation', fn (Builder $reservation) => $reservation->where('user_id', $user->id));
        });
    }

    /**
     * @param  Builder<Invoice>  $query
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        $term = trim($term);

        if ($term === '') {
            return;
        }

        $query->where(function (Builder $builder) use ($term): void {
            $builder->whereLike('number', "%{$term}%")
                ->orWhereLike('reservation_code', "%{$term}%")
                ->orWhereLike('guest_name', "%{$term}%");
        });
    }

    public function outstandingAmount(): int
    {
        return max(0, $this->total_amount - $this->amount_paid);
    }

    public function isPayable(): bool
    {
        return $this->status->isPayable() && $this->due_date->isFuture();
    }

    public function belongsToUser(User $user): bool
    {
        if ($user->role !== UserRole::Tamu) {
            return true;
        }

        return ($this->guest_email !== null && mb_strtolower($this->guest_email) === mb_strtolower($user->email))
            || $this->reservation?->user_id === $user->id;
    }
}
