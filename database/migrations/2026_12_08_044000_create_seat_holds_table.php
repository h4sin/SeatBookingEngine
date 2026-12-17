<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seat_holds', function (Blueprint $table) {
            $table->id();
            $table->uuid('hold_token')->unique();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 30)->default('ACTIVE')->comment('ACTIVE | CONVERTED | EXPIRED | RELEASED'); // ACTIVE | CONVERTED | EXPIRED | RELEASED
            $table->timestamp('expires_at');
            $table->timestamp('released_at')->nullable();
            $table->timestamps();

            // Tối ưu cho job quét phiên hết hạn & kiểm tra giới hạn ghế theo user
            $table->index(['status', 'expires_at']);
            $table->index(['event_id', 'user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seat_holds');
    }
};

