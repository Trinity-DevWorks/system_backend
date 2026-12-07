<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central announcements shown inside tenants (banner + "What's new" list), and who saw / read /
 * closed each one. Both tables are central; `announcement_reads` keys tenant users by tenant id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title_en', 150)->nullable();
            $table->string('title_ar', 150)->nullable();
            $table->text('body_en')->nullable();
            $table->text('body_ar')->nullable();
            // info | success | warning | critical
            $table->string('type', 20)->default('info');
            // all | plans | selected
            $table->string('audience', 20)->default('all');
            $table->json('plan_ids')->nullable();
            $table->json('tenant_ids')->nullable();
            // everyone | admins (Owner and Admin roles)
            $table->string('user_scope', 20)->default('everyone');
            $table->string('link_url', 500)->nullable();
            $table->string('link_label_en', 60)->nullable();
            $table->string('link_label_ar', 60)->nullable();
            $table->boolean('is_dismissible')->default(true);
            // false = draft (nobody sees it)
            $table->boolean('is_published')->default(false);
            // Null start = as soon as it is published.
            $table->timestamp('starts_at')->nullable();
            // Null end = until unpublished or deleted.
            $table->timestamp('ends_at')->nullable();
            // Email copy, sent once when the announcement goes live.
            $table->boolean('send_email')->default(false);
            $table->timestamp('emailed_at')->nullable();
            $table->unsignedInteger('email_sent_count')->default(0);
            $table->unsignedInteger('email_failed_count')->default(0);
            $table->uuid('created_by')->nullable();
            $table->timestamps();

            $table->index(['is_published', 'starts_at', 'ends_at']);
        });

        Schema::create('announcement_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('announcement_id')->constrained('announcements')->cascadeOnDelete();
            $table->string('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnUpdate()->cascadeOnDelete();
            $table->uuid('user_id');
            // Shown as a banner or in the list.
            $table->timestamp('seen_at')->nullable();
            // Opened in the "What's new" list.
            $table->timestamp('read_at')->nullable();
            // Banner closed with ×.
            $table->timestamp('dismissed_at')->nullable();
            $table->timestamps();

            $table->unique(['announcement_id', 'tenant_id', 'user_id']);
            $table->index(['tenant_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcement_reads');
        Schema::dropIfExists('announcements');
    }
};
