<?php

namespace App\Http\Resources;

use App\Enums\RoomType;
use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Invoice
 */
class InvoiceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'reservation_id' => $this->reservation_id,
            'reservation_code' => $this->reservation_code,
            'guest_name' => $this->guest_name,
            'guest_email' => $this->guest_email,
            'room_type' => $this->room_type,
            'room_type_label' => RoomType::tryFrom($this->room_type)?->label() ?? $this->room_type,
            'check_in' => $this->check_in?->toDateString(),
            'check_out' => $this->check_out?->toDateString(),
            'nights' => $this->nights,
            'rate_per_night' => $this->rate_per_night,
            'subtotal' => $this->subtotal,
            'tax_amount' => $this->tax_amount,
            'total_amount' => $this->total_amount,
            'amount_paid' => $this->amount_paid,
            'outstanding_amount' => $this->outstandingAmount(),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'status_tone' => $this->status->tone(),
            'due_date' => $this->due_date?->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'expired_at' => $this->expired_at?->toIso8601String(),
            'failed_at' => $this->failed_at?->toIso8601String(),
            'last_failure_reason' => $this->last_failure_reason,
            'idempotency_key' => $this->idempotency_key,
            'notes' => $this->notes,
            'created_by_client_id' => $this->created_by_client_id,
            'client' => $this->whenLoaded('client', fn () => $this->client ? [
                'id' => $this->client->id,
                'name' => $this->client->name,
                'client_id' => $this->client->client_id,
            ] : null),
            'reservation' => new ReservationResource($this->whenLoaded('reservation')),
            'payments' => PaymentResource::collection($this->whenLoaded('payments')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
