<?php

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'number' => 'PAY-'.now()->year.'-'.fake()->unique()->numerify('#####'),
            'invoice_id' => Invoice::factory(),
            'amount' => 900000,
            'method' => PaymentMethod::VirtualAccount,
            'reference' => 'TRX-'.fake()->unique()->lexify('??????????'),
            'status' => PaymentStatus::Pending,
            'gateway_reference' => null,
            'paid_at' => null,
            'failed_at' => null,
            'failure_reason' => null,
            'idempotency_key' => null,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Payment $payment): void {
            if ($payment->invoice_id && $payment->amount === 900000) {
                $invoice = Invoice::query()->find($payment->invoice_id);

                if ($invoice && $invoice->total_amount !== 900000) {
                    $payment->amount = $invoice->total_amount;
                }
            }
        });
    }

    public function forInvoice(Invoice $invoice): static
    {
        return $this->state(fn () => [
            'invoice_id' => $invoice->id,
            'amount' => $invoice->amount_paid > 0 ? $invoice->amount_paid : $invoice->total_amount,
        ]);
    }

    public function paid(): static
    {
        return $this->state(fn () => [
            'status' => PaymentStatus::Paid,
            'paid_at' => now(),
            'gateway_reference' => 'GW-'.fake()->unique()->lexify('????????'),
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn () => [
            'status' => PaymentStatus::Failed,
            'failed_at' => now(),
            'failure_reason' => 'INSUFFICIENT_FUNDS',
        ]);
    }
}
