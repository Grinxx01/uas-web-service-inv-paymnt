<?php

namespace App\Models;

use Database\Factories\SystemClientFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $name
 * @property string $client_id
 * @property string $key_hash
 * @property string $key_prefix
 * @property string|null $signing_secret
 * @property list<string> $scopes
 * @property list<string>|null $allowed_ips
 * @property bool $is_active
 * @property Carbon|null $last_used_at
 * @property Carbon|null $revoked_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class SystemClient extends Model
{
    /** @use HasFactory<SystemClientFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'client_id',
        'key_hash',
        'key_prefix',
        'signing_secret',
        'scopes',
        'allowed_ips',
        'is_active',
        'last_used_at',
        'revoked_at',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'key_hash',
        'signing_secret',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'signing_secret' => 'encrypted',
            'scopes' => 'array',
            'allowed_ips' => 'array',
            'is_active' => 'boolean',
            'last_used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'created_by_client_id');
    }

    /**
     * @return HasMany<PaymentCallback, $this>
     */
    public function callbacks(): HasMany
    {
        return $this->hasMany(PaymentCallback::class, 'client_id');
    }

    /**
     * @param  Builder<SystemClient>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true)->whereNull('revoked_at');
    }

    public static function hashKey(string $plainKey): string
    {
        return hash('sha256', $plainKey);
    }

    public function verifyKey(string $plainKey): bool
    {
        return hash_equals($this->key_hash, self::hashKey($plainKey));
    }

    public function hasScope(string $scope): bool
    {
        return in_array('*', $this->scopes ?? [], true) || in_array($scope, $this->scopes ?? [], true);
    }

    public function applyPlainKey(string $plainKey): void
    {
        $this->key_hash = self::hashKey($plainKey);
        $this->key_prefix = Str::substr($plainKey, 0, 14);
    }

    public function signingSecret(): ?string
    {
        return $this->signing_secret;
    }

    public function isRevoked(): bool
    {
        return ! $this->is_active || $this->revoked_at !== null;
    }
}
