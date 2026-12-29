<?php

namespace App\Models;

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use Database\Factories\ReservationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $code
 * @property int|null $user_id
 * @property int $room_id
 * @property string $guest_name
 * @property string|null $guest_email
 * @property string|null $guest_phone
 * @property Carbon $check_in
 * @property Carbon $check_out
 * @property int $nights
 * @property int $rate_per_night
 * @property int $total_amount
 * @property ReservationStatus $status
 * @property string|null $notes
 * @property int|null $created_by
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $checked_in_at
 * @property Carbon|null $checked_out_at
 * @property Carbon|null $cancelled_at
 * @property Carbon|null $expired_at
 * @property Carbon|null $hold_expires_at
 * @property string|null $cancellation_reason
 * @property int $version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Reservation extends Model
{
    /** @use HasFactory<ReservationFactory> */
    use HasFactory;

    protected $fillable = [
        'code',
        'user_id',
        'room_id',
        'guest_name',
        'guest_email',
        'guest_phone',
        'check_in',
        'check_out',
        'nights',
        'guests',
        'rate_per_night',
        'total_amount',
        'status',
        'notes',
        'created_by',
        'confirmed_at',
        'checked_in_at',
        'checked_out_at',
        'cancelled_at',
        'expired_at',
        'hold_expires_at',
        'cancellation_reason',
        'version',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'PENDING',
        'version' => 1,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'check_in' => 'date',
            'check_out' => 'date',
            'nights' => 'integer',
            'rate_per_night' => 'integer',
            'total_amount' => 'integer',
            'status' => ReservationStatus::class,
            'version' => 'integer',
            'confirmed_at' => 'datetime',
            'checked_in_at' => 'datetime',
            'checked_out_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'expired_at' => 'datetime',
            'hold_expires_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /**
     * @return HasOne<Invoice, $this>
     */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    /**
     * @return HasManyThrough<Payment, Invoice, $this>
     */
    public function payments(): HasManyThrough
    {
        return $this->hasManyThrough(Payment::class, Invoice::class);
    }

    /**
     * @param  Builder<Reservation>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereIn('status', [
            ReservationStatus::Pending->value,
            ReservationStatus::Confirmed->value,
            ReservationStatus::CheckedIn->value,
        ]);
    }

    /**
     * Reservations that block a room for the given half-open date interval.
     *
     * @param  Builder<Reservation>  $query
     */
    public function scopeOverlapping(Builder $query, Carbon|string $checkIn, Carbon|string $checkOut): void
    {
        $start = Carbon::parse($checkIn)->toDateString();
        $end = Carbon::parse($checkOut)->toDateString();

        $query->whereIn('status', [
            ReservationStatus::Pending->value,
            ReservationStatus::Confirmed->value,
            ReservationStatus::CheckedIn->value,
        ])->where('check_in', '<', $end)
            ->where('check_out', '>', $start);
    }

    /**
     * @param  Builder<Reservation>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->isStaff()) {
            return;
        }

        $query->where(function (Builder $builder) use ($user): void {
            $builder->where('user_id', $user->id)
                ->orWhereRaw('LOWER(guest_email) = ?', [mb_strtolower($user->email)]);
        });
    }

    /**
     * @param  Builder<Reservation>  $query
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        $term = trim($term);

        if ($term === '') {
            return;
        }

        $query->where(function (Builder $builder) use ($term): void {
            $builder->whereLike('code', "%{$term}%")
                ->orWhereLike('guest_name', "%{$term}%")
                ->orWhereLike('guest_email', "%{$term}%");
        });
    }

    public function belongsToUser(User $user): bool
    {
        if ($user->role === UserRole::Tamu) {
            return $this->user_id === $user->id
                || ($this->guest_email !== null && mb_strtolower($this->guest_email) === mb_strtolower($user->email));
        }

        return $this->user_id === $user->id;
    }

    public function isPaid(): bool
    {
        return $this->invoice?->status->value === 'PAID';
    }

    public function isPending(): bool
    {
        return $this->status === ReservationStatus::Pending;
    }
}
