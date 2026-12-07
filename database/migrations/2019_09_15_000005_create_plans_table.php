<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Subscription plans (central): price and limits (null = unlimited). Runs before the tenants
 * migration because each tenant points at its plan. Plans only set limits; each tenant chooses
 * its own modules and pages (tenant_modules), priced per module (modules.monthly_price / yearly_price).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->text('description')->nullable();
            $table->decimal('price', 12, 2)->default(0);
            $table->string('currency', 3)->default('USD');
            $table->string('billing_cycle', 16)->default('monthly');
            $table->unsignedInteger('max_users')->nullable();
            $table->unsignedInteger('max_branches')->nullable();
            $table->unsignedInteger('max_warehouses')->nullable();
            $table->unsignedInteger('max_storage_mb')->nullable();
            // Document emails: allowed at all, and how many per calendar month (null = unlimited).
            $table->boolean('email_enabled')->default(true);
            $table->unsignedInteger('max_emails_per_month')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plans');
    }
};
