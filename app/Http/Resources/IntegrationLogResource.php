<?php

namespace App\Http\Resources;

use App\Models\IntegrationLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin IntegrationLog
 */
class IntegrationLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'direction' => $this->direction,
            'system' => $this->system,
            'method' => $this->method,
            'endpoint' => $this->endpoint,
            'request_headers' => $this->request_headers,
            'request_body' => $this->request_body,
            'response_status' => $this->response_status,
            'response_body' => $this->response_body,
            'signature_valid' => $this->signature_valid,
            'status' => $this->status,
            'error' => $this->error,
            'duration_ms' => $this->duration_ms,
            'correlation_id' => $this->correlation_id,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
