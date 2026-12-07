<?php

declare(strict_types=1);

namespace App\Jobs\Central;

use App\Models\Tenant;
use App\Services\UserSessionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Nightly clean-up of one tenant: old audit rows (`audits`) or expired / idle sign-ins (`sessions`).
 * One job per tenant and kind (audits:prune, sessions:prune), so tenants are cleaned in parallel.
 * Audit rows are deleted in chunks to keep each statement short on large tables.
 */
class PruneTenantDataJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public const AUDITS = 'audits';

    public const SESSIONS = 'sessions';

    private const CHUNK = 5000;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public int $timeout = 80;

    public int $uniqueFor = 3600;

    /**
     * @param  string|null  $cutoff  ISO date (audits): rows older than this go
     */
    public function __construct(
        public readonly string $tenantId,
        public readonly string $kind,
        public readonly ?string $cutoff = null,
    ) {}

    public function uniqueId(): string
    {
        return $this->kind.':'.$this->tenantId;
    }

    public function handle(UserSessionService $sessions): void
    {
        $tenant = Tenant::query()->find($this->tenantId);
        if ($tenant === null) {
            return;
        }

        $deleted = (int) $tenant->run(fn (): int => match ($this->kind) {
            self::AUDITS => self::pruneAudits(Carbon::parse((string) $this->cutoff)),
            self::SESSIONS => $sessions->pruneDead(),
            default => 0,
        });

        if ($deleted > 0) {
            Log::info('Tenant clean-up', ['tenant' => $this->tenantId, 'kind' => $this->kind, 'deleted' => $deleted]);
        }
    }

    /**
     * Deletes audit rows older than the cutoff on the current connection (tenant or central), in chunks.
     */
    public static function pruneAudits(Carbon $cutoff, ?string $connection = null): int
    {
        $table = (string) config('audit.drivers.database.table', 'audits');
        if (! Schema::connection($connection)->hasTable($table)) {
            return 0;
        }

        $total = 0;
        do {
            $ids = DB::connection($connection)->table($table)->where('created_at', '<', $cutoff)->orderBy('id')->limit(self::CHUNK)->pluck('id');
            $deleted = $ids->isEmpty() ? 0 : DB::connection($connection)->table($table)->whereIn('id', $ids)->delete();
            $total += $deleted;
        } while ($deleted === self::CHUNK);

        return $total;
    }

    public function failed(\Throwable $e): void
    {
        Log::warning('Tenant clean-up failed', ['tenant' => $this->tenantId, 'kind' => $this->kind, 'error' => $e->getMessage()]);
    }
}
