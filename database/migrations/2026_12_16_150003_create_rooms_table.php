<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->string('number', 12)->unique();
            $table->string('name', 120);
            $table->string('type', 24);
            $table->unsignedSmallInteger('capacity')->default(2);
            $table->unsignedInteger('rate_per_night');
            $table->text('description')->nullable();
            $table->json('amenities')->nullable();
            $table->string('image_variant', 24)->default('standard');
            $table->string('status', 24)->default('AVAILABLE');
            $table->unsignedSmallInteger('floor')->default(1);
            $table->timestamps();

            $table->index(['type', 'status'], 'rooms_type_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rooms');
    }
};
