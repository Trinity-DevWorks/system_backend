<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * System health email alerts: who gets them, and the last known state of each check (kept in the
 * database, not Redis, so alerts still work when Redis is the thing that is down). One row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_health_alerts', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_enabled')->default(false);
            // Central users (ids) and extra addresses that get the alerts.
            $table->json('recipient_user_ids')->nullable();
            $table->json('extra_emails')->nullable();
            // Also email when a red check is back to normal.
            $table->boolean('notify_recovery')->default(true);
            // Remind while a check stays red (hours; 0 = never).
            $table->unsignedSmallInteger('reminder_hours')->default(6);
            // {check: {status, since, alerted_at}} from the last run.
            $table->json('check_states')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('last_alert_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_health_alerts');
    }
};
