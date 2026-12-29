<?php

namespace App\Http\Resources;

use App\Models\SystemClient;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SystemClient
 */
class SystemClientResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'client_id' => $this->client_id,
            'key_prefix' => $this->key_prefix,
            'scopes' => $this->scopes ?? [],
            'allowed_ips' => $this->allowed_ips,
            'is_active' => $this->is_active,
            'has_signing_secret' => $this->signing_secret !== null && $this->signing_secret !== '',
            'revoked_at' => $this->revoked_at?->toIso8601String(),
            'last_used_at' => $this->last_used_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
