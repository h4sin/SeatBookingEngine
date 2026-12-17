<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->string('ticket_code', 40)->unique();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('seat_id')->constrained('seats')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->decimal('price', 12, 2);
            $table->string('status', 30)->default('ACTIVE'); // ACTIVE | CANCELLED | REFUNDED
            $table->timestamp('issued_at')->useCurrent();
            $table->timestamps();

            $table->index(['order_id', 'status']);
            $table->index(['user_id', 'event_id']);
        });

        // Chốt chặn tầng PostgreSQL: 1 ghế trong 1 sự kiện chỉ được có tối đa 1 vé ACTIVE
        DB::statement(
            "CREATE UNIQUE INDEX tickets_active_event_seat_unique ON tickets (event_id, seat_id) WHERE status = 'ACTIVE'"
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS tickets_active_event_seat_unique');
        Schema::dropIfExists('tickets');
    }
};
