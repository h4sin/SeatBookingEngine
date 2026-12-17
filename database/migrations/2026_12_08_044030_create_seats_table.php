<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('ticket_tier_id')->constrained('ticket_tiers')->restrictOnDelete();
            $table->string('zone', 50)->default('MAIN');
            $table->string('row_label', 10);
            $table->unsignedSmallInteger('seat_number');
            $table->string('seat_code', 30); // VD: VIP-A01
            $table->unsignedSmallInteger('grid_x')->default(0);
            $table->unsignedSmallInteger('grid_y')->default(0);
            $table->string('status', 30)->default('AVAILABLE')->comment('AVAILABLE | HELD | SOLD | BLOCKED'); // AVAILABLE | HELD | SOLD | BLOCKED
            $table->foreignId('current_hold_id')->nullable()->constrained('seat_holds')->nullOnDelete();
            $table->timestamp('held_until')->nullable();
            $table->unsignedInteger('version')->default(1); // Hỗ trợ Optimistic Locking
            $table->timestamps();

            $table->unique(['event_id', 'seat_code']);
            $table->unique(['event_id', 'zone', 'row_label', 'seat_number']);
            $table->index(['event_id', 'status']);
            $table->index(['event_id', 'grid_y', 'grid_x']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seats');
    }
};

