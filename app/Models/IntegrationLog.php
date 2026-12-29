<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $direction
 * @property string $system
 * @property string $method
 * @property string $endpoint
 * @property array<string, mixed>|null $request_headers
 * @property array<string, mixed>|null $request_body
 * @property int|null $response_status
 * @property array<string, mixed>|null $response_body
 * @property bool|null $signature_valid
 * @property string $status
 * @property string|null $error
 * @property int|null $duration_ms
 * @property string|null $correlation_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class IntegrationLog extends Model
{
    protected $fillable = [
        'direction',
        'system',
        'method',
        'endpoint',
        'request_headers',
        'request_body',
        'response_status',
        'response_body',
        'signature_valid',
        'status',
        'error',
        'duration_ms',
        'correlation_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'request_headers' => 'array',
            'request_body' => 'array',
            'response_body' => 'array',
            'signature_valid' => 'boolean',
            'response_status' => 'integer',
            'duration_ms' => 'integer',
        ];
    }
}
