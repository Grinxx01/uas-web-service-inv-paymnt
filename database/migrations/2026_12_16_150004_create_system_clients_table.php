<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('system_clients', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('client_id', 64)->unique();
            $table->char('key_hash', 64)->unique();
            $table->string('key_prefix', 24);
            $table->text('signing_secret')->nullable();
            $table->json('scopes');
            $table->json('allowed_ips')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['is_active', 'revoked_at'], 'system_clients_active_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_clients');
    }
};
