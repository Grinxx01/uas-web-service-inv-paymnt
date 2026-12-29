<?php

namespace App\Http\Resources;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Payment
 */
class PaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'invoice_id' => $this->invoice_id,
            'invoice_number' => $this->whenLoaded('invoice', fn () => $this->invoice?->number),
            'invoice_status' => $this->whenLoaded('invoice', fn () => $this->invoice?->status->value),
            'invoice_status_label' => $this->whenLoaded('invoice', fn () => $this->invoice?->status->label()),
            'amount' => $this->amount,
            'method' => $this->method->value,
            'method_label' => $this->method->label(),
            'reference' => $this->reference,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'status_tone' => $this->status->tone(),
            'gateway_reference' => $this->gateway_reference,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'failed_at' => $this->failed_at?->toIso8601String(),
            'failure_reason' => $this->failure_reason,
            'idempotency_key' => $this->idempotency_key,
            'initiated_by' => $this->initiated_by,
            'initiator' => $this->whenLoaded('initiator', fn () => $this->initiator ? [
                'id' => $this->initiator->id,
                'name' => $this->initiator->name,
                'role' => $this->initiator->role->value,
            ] : null),
            'invoice' => new InvoiceResource($this->whenLoaded('invoice')),
            'callbacks' => PaymentCallbackResource::collection($this->whenLoaded('callbacks')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
