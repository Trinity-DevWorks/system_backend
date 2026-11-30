<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The modules each plan includes. A tenant's modules always equal its plan's.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_modules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('plans')->cascadeOnDelete();
            $table->string('module_code');
            $table->foreign('module_code')->references('code')->on('modules')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['plan_id', 'module_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_modules');
    }
};
