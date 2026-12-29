<?php

namespace App\Models;

use App\Enums\RoomStatus;
use App\Enums\RoomType;
use Database\Factories\RoomFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $number
 * @property string $name
 * @property RoomType $type
 * @property int $capacity
 * @property int $rate_per_night
 * @property string $description
 * @property list<string>|null $amenities
 * @property string $image_variant
 * @property RoomStatus $status
 * @property int $floor
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Room extends Model
{
    /** @use HasFactory<RoomFactory> */
    use HasFactory;

    protected $fillable = [
        'number',
        'name',
        'type',
        'capacity',
        'rate_per_night',
        'description',
        'amenities',
        'image_variant',
        'status',
        'floor',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'AVAILABLE',
        'image_variant' => 'standard',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => RoomType::class,
            'status' => RoomStatus::class,
            'capacity' => 'integer',
            'rate_per_night' => 'integer',
            'floor' => 'integer',
            'amenities' => 'array',
        ];
    }

    /**
     * @return HasMany<Reservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /**
     * @param  Builder<Room>  $query
     */
    public function scopeBookable(Builder $query): void
    {
        $query->where('status', RoomStatus::Available->value);
    }

    /**
     * @param  Builder<Room>  $query
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        $term = trim($term);

        if ($term === '') {
            return;
        }

        $query->where(function (Builder $builder) use ($term): void {
            $builder->whereLike('name', "%{$term}%")
                ->orWhereLike('number', "%{$term}%")
                ->orWhereLike('description', "%{$term}%");
        });
    }

    public function imageUrl(): string
    {
        return asset('img/rooms/'.$this->image_variant.'.svg');
    }
}
