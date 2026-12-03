<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_modules', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->string('module_code');
            // Pages (RBAC resources) of this module switched off for the tenant. Empty = every page,
            // so pages added to the app later are on by default.
            $table->json('disabled_resources')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'module_code']);
            $table->foreign('tenant_id')
                ->references('id')
                ->on('tenants')
                ->cascadeOnDelete();
            $table->foreign('module_code')
                ->references('code')
                ->on('modules')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_modules');
    }
};
