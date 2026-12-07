<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CreateDomainsTable extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('domains', function (Blueprint $table) {
            $table->increments('id');
            $table->string('domain', 255)->unique();
            $table->string('tenant_id');

            $table->timestamps();
            $table->foreign('tenant_id')->references('id')->on('tenants')->onUpdate('cascade')->onDelete('cascade');
            // Every tenant request loads its domains by tenant_id; PostgreSQL does not index foreign keys itself.
            $table->index('tenant_id');
        });

        // Central tenant search matches the domain with `ILIKE '%text%'` (see the tenants migration).
        // pg_trgm is enabled by the tenants migration when the server ships it.
        if (DB::getDriverName() === 'pgsql'
            && DB::selectOne("select 1 as ok from pg_extension where extname = 'pg_trgm'") !== null) {
            DB::statement('CREATE INDEX domains_domain_trgm ON domains USING gin (domain gin_trgm_ops)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('domains');
    }
}
