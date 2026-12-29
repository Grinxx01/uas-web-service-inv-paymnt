<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('room_id')->constrained()->restrictOnDelete();
            $table->string('guest_name', 120);
            $table->string('guest_email', 160)->nullable();
            $table->string('guest_phone', 30)->nullable();
            $table->date('check_in');
            $table->date('check_out');
            $table->unsignedSmallInteger('nights');
            $table->unsignedInteger('rate_per_night');
            $table->unsignedInteger('total_amount');
            $table->string('status', 24)->default('PENDING');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamp('checked_out_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->timestamp('hold_expires_at')->nullable();
            $table->string('cancellation_reason', 255)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->index(['room_id', 'status', 'check_in', 'check_out'], 'reservations_room_status_dates_idx');
            $table->index(['user_id', 'status'], 'reservations_user_status_idx');
            $table->index(['status', 'check_in'], 'reservations_status_checkin_idx');
            $table->index('guest_email', 'reservations_guest_email_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservations');
    }
};
