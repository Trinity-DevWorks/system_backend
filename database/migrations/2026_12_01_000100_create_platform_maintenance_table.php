<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central maintenance mode: closes all (or chosen) tenants for a planned window. One row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_maintenance', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_enabled')->default(false);
            // all | selected
            $table->string('applies_to', 10)->default('all');
            $table->json('tenant_ids')->nullable();
            $table->text('message_en')->nullable();
            $table->text('message_ar')->nullable();
            // Null start = now. Before the start, tenants see a warning banner.
            $table->timestamp('starts_at')->nullable();
            // Null end = until turned off. After the end, maintenance is over on its own.
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_maintenance');
    }
};
