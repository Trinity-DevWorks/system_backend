<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Which inbound covered which issue below zero, and the cost correction that made. */
    public function up(): void
    {
        Schema::create('stock_negative_fills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outbound_movement_id')->constrained('stock_movements')->cascadeOnDelete();
            $table->foreignId('inbound_movement_id')->constrained('stock_movements')->cascadeOnDelete();
            $table->decimal('quantity', 20, 6);
            $table->decimal('unit_cost', 20, 6);
            $table->decimal('correction', 20, 4);
            // The issue was reversed: its units came back at the cost they were filled at.
            $table->boolean('is_released')->default(false);

            $table->index('outbound_movement_id');
            $table->index('inbound_movement_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_negative_fills');
    }
};
