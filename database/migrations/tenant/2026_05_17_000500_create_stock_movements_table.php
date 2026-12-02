<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('lot_id')->nullable()->constrained('inventory_lots')->restrictOnDelete();
            $table->decimal('quantity_delta', 14, 6);
            $table->decimal('unit_cost', 20, 6)->default(0);
            $table->decimal('value_delta', 20, 4)->default(0);
            // Inbound that filled negative stock: how much it filled, and the extra (or saved) cost of sales:
            // the filled part at the new cost minus what it was sold at. Posted in the document's own entry.
            $table->decimal('negative_fill_quantity', 20, 6)->default(0);
            $table->decimal('cost_correction', 20, 4)->default(0);
            // Outbound that took stock below zero: the part no inbound has covered yet.
            $table->decimal('below_zero_open', 20, 6)->default(0);
            $table->string('type', 32);
            $table->string('reference_type', 100)->nullable();
            $table->uuid('reference_id')->nullable();
            $table->foreignId('item_uom_id')->nullable()->constrained('item_uoms')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['item_id', 'warehouse_id']);
            $table->index('lot_id');
            $table->index(['warehouse_id', 'created_at']);
            $table->index(['type', 'created_at']);
            $table->index(['reference_type', 'reference_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
