<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 32)->unique();
            $table->foreignId('reservation_id')->unique()->constrained()->restrictOnDelete();
            $table->string('reservation_code', 32);
            $table->string('guest_name', 120);
            $table->string('guest_email', 160)->nullable();
            $table->string('room_type', 32);
            $table->date('check_in');
            $table->date('check_out');
            $table->unsignedSmallInteger('nights');
            $table->unsignedInteger('rate_per_night');
            $table->unsignedInteger('subtotal');
            $table->unsignedInteger('tax_amount')->default(0);
            $table->unsignedInteger('total_amount');
            $table->unsignedInteger('amount_paid')->default(0);
            $table->string('status', 24)->default('UNPAID');
            $table->timestamp('due_date');
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->string('last_failure_reason', 255)->nullable();
            $table->foreignId('created_by_client_id')->nullable()->constrained('system_clients')->nullOnDelete();
            $table->string('idempotency_key', 120)->nullable()->unique();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'due_date'], 'invoices_status_due_idx');
            $table->index('guest_email', 'invoices_guest_email_idx');
            $table->index('reservation_code', 'invoices_reservation_code_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
