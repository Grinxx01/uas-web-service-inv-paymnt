<?php

namespace App\Http\Resources;

use App\Models\PaymentCallback;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PaymentCallback
 */
class PaymentCallbackResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'event_id' => $this->event_id,
            'payment_id' => $this->payment_id,
            'status' => $this->status,
            'outcome' => $this->outcome,
            'rejection_reason' => $this->rejection_reason,
            'signature_valid' => $this->signature_valid,
            'ip_address' => $this->ip_address,
            'user_agent' => $this->user_agent,
            'payload' => $this->payload,
            'processed_at' => $this->processed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
