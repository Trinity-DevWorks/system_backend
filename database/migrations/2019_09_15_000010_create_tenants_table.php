<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CreateTenantsTable extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamp('suspended_at')->nullable();
            $table->text('suspension_reason')->nullable();
            // Subscription: the plan sets limits (modules are chosen per tenant); an ended subscription suspends the tenant.
            $table->foreignId('plan_id')->nullable()->constrained('plans')->restrictOnDelete();
            $table->date('subscription_starts_at')->nullable();
            $table->date('subscription_ends_at')->nullable();
            $table->date('trial_ends_at')->nullable();
            $table->timestamps();
            $table->json('data')->nullable();

            $table->index('status');
            $table->index('subscription_ends_at');
            // PostgreSQL does not index foreign keys on its own (tenants per plan, usage page).
            $table->index('plan_id');
        });

        // Central tenant search is `ILIKE '%text%'` on id and name: trigram indexes keep it fast with
        // thousands of tenants (a normal b-tree index cannot serve a leading wildcard).
        if (self::trigramAvailable()) {
            DB::statement('CREATE INDEX tenants_id_trgm ON tenants USING gin (id gin_trgm_ops)');
            DB::statement('CREATE INDEX tenants_name_trgm ON tenants USING gin (name gin_trgm_ops)');
        }
    }

    /**
     * Enables pg_trgm when the server ships it (it is in PostgreSQL contrib; managed databases allow it).
     * Without it the search still works, only unindexed.
     */
    public static function trigramAvailable(): bool
    {
        if (DB::getDriverName() !== 'pgsql') {
            return false;
        }
        if (DB::selectOne("select 1 as ok from pg_available_extensions where name = 'pg_trgm'") === null) {
            return false;
        }
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        return true;
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
}
