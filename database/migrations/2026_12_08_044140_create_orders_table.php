<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_code', 40)->unique();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('seat_hold_id')->nullable()->constrained('seat_holds')->nullOnDelete();
            $table->decimal('total_amount', 12, 2);
            $table->string('currency', 10)->default('VND');
            // PENDING | PAID | FAILED | EXPIRED | PAID_LATE_CONFLICT
            $table->string('status', 30)->default('PENDING');
            $table->boolean('refund_required')->default(false);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['event_id', 'status']);
            $table->index(['user_id', 'created_at']);
            $table->index('refund_required');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};

