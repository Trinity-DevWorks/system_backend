<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Database\Seeders\ModuleSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Wipes ALL data and rebuilds an empty system: every company (tenant) schema is dropped,
 * the central tables are rebuilt (migrate:fresh) and the module catalog is loaded.
 * No users or companies are created (see deploy/scripts/create-admin.sh, create-tenant.sh).
 *
 * Refuses to run unless DEPLOY_ENV is "staging" or "local" (config app.deploy_env).
 *
 *   php artisan staging:reset --force
 */
final class ResetStaging extends Command
{
    protected $signature = 'staging:reset {--force : Do not ask for confirmation}';

    protected $description = 'Delete all companies and data, then rebuild an empty database (staging/local only)';

    /** Schemas that belong to PostgreSQL itself or to the central app; never dropped here. */
    private const KEEP_SCHEMAS = ['public', 'information_schema'];

    public function handle(): int
    {
        $environment = (string) config('app.deploy_env');
        if (! in_array($environment, ['staging', 'local'], true)) {
            $this->error("Refused: this server is \"{$environment}\". staging:reset only runs on staging or local.");

            return self::FAILURE;
        }

        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->error('Refused: staging:reset supports PostgreSQL only.');

            return self::FAILURE;
        }

        $schemas = collect(DB::select('select schema_name from information_schema.schemata'))
            ->pluck('schema_name')
            ->map(fn ($name) => (string) $name)
            ->reject(fn (string $name) => in_array($name, self::KEEP_SCHEMAS, true) || str_starts_with($name, 'pg_'))
            ->values();

        $this->warn("This deletes ALL data on {$environment}: {$schemas->count()} company schema(s) and all central tables.");
        if ($schemas->isNotEmpty()) {
            $this->line('  Companies: '.$schemas->implode(', '));
        }

        if (! $this->option('force') && ! $this->confirm('Continue?')) {
            $this->info('Cancelled.');

            return self::FAILURE;
        }

        foreach ($schemas as $schema) {
            DB::statement('DROP SCHEMA IF EXISTS "'.str_replace('"', '""', $schema).'" CASCADE');
            $this->line("  dropped schema {$schema}");
        }

        $this->call('migrate:fresh', ['--force' => true]);
        $this->call('db:seed', ['--class' => ModuleSeeder::class, '--force' => true]);

        $this->info('Empty system ready. Next: create-admin.sh, then create-tenant.sh.');

        return self::SUCCESS;
    }
}
