<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seat_hold_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seat_hold_id')->constrained('seat_holds')->cascadeOnDelete();
            $table->foreignId('seat_id')->constrained('seats')->cascadeOnDelete();
            $table->decimal('price_snapshot', 12, 2);
            $table->timestamps();

            $table->unique(['seat_hold_id', 'seat_id']);
            $table->index('seat_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seat_hold_items');
    }
};
