<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Responses\ApiResponse;
use App\Services\Central\PlatformMaintenanceService;
use Closure;
use Illuminate\Http\Request;

/**
 * Closes every tenant route (login included) while central maintenance mode is active for the
 * tenant. The public `maintenance-status` route stays open so the frontend knows when it ends.
 * Must run after InitializeTenancyByDomain.
 */
class EnsureTenantNotInMaintenance
{
    public function __construct(
        private readonly PlatformMaintenanceService $maintenance,
    ) {}

    public function handle(Request $request, Closure $next): mixed
    {
        $tenantId = tenant('id');
        if ($tenantId === null || ! $this->maintenance->isActiveForTenant((string) $tenantId)) {
            return $next($request);
        }

        $state = $this->maintenance->stateForTenant((string) $tenantId);

        return ApiResponse::error(
            'This workspace is under maintenance. Please try again later.',
            503,
            $state,
            [],
            null,
            null,
            PlatformMaintenanceService::ERROR_CODE,
        )->withHeaders(['Retry-After' => '60']);
    }
}
