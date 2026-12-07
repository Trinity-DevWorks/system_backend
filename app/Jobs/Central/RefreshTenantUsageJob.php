<?php

declare(strict_types=1);

namespace App\Jobs\Central;

use App\Models\Tenant;
use App\Services\Central\TenantUsageService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * Recounts one tenant's usage (central Usage page). One job per tenant, so tenants are counted in
 * parallel and a slow or broken tenant does not hold up the others. Unique per tenant: an hourly run
 * never queues a second refresh for a tenant that is still waiting.
 */
class RefreshTenantUsageJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    /** Below the worker's --timeout (90 s). */
    public int $timeout = 80;

    public int $uniqueFor = 3300;

    public function __construct(public readonly string $tenantId) {}

    public function uniqueId(): string
    {
        return $this->tenantId;
    }

    public function handle(TenantUsageService $usage): void
    {
        $tenant = Tenant::query()->find($this->tenantId);
        if ($tenant !== null) {
            $usage->refresh($tenant);
        }
    }

    public function failed(\Throwable $e): void
    {
        Log::warning('Tenant usage refresh failed', ['tenant' => $this->tenantId, 'error' => $e->getMessage()]);
    }
}
