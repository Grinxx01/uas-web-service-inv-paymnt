<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_logs', function (Blueprint $table) {
            $table->id();
            $table->string('direction', 16);
            $table->string('system', 64);
            $table->string('method', 8);
            $table->string('endpoint', 255);
            $table->json('request_headers')->nullable();
            $table->json('request_body')->nullable();
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->json('response_body')->nullable();
            $table->boolean('signature_valid')->nullable();
            $table->string('status', 16);
            $table->string('error', 255)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->uuid('correlation_id')->nullable();
            $table->timestamps();

            $table->index(['system', 'status'], 'integration_logs_system_status_idx');
            $table->index('created_at', 'integration_logs_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_logs');
    }
};
