<?php

declare(strict_types=1);

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Http\Requests\Central\UpdatePlatformMaintenanceRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Central\PlatformMaintenance;
use App\Services\Central\PlatformMaintenanceService;
use Illuminate\Http\JsonResponse;

/**
 * Central Settings → Maintenance. `status` is the public tenant-host endpoint the tenant app polls.
 */
class PlatformMaintenanceController extends Controller
{
    public function __construct(
        private readonly PlatformMaintenanceService $maintenance,
    ) {}

    public function show(): JsonResponse
    {
        return ApiResponse::success(
            $this->maintenance->payload(PlatformMaintenance::singleton()),
            'Maintenance settings fetched successfully.'
        );
    }

    public function update(UpdatePlatformMaintenanceRequest $request): JsonResponse
    {
        return ApiResponse::success(
            $this->maintenance->payload($this->maintenance->update($request->validated())),
            'Maintenance settings saved.'
        );
    }

    /** Tenant host, no sign-in: off / scheduled / active for this tenant. */
    public function status(): JsonResponse
    {
        return ApiResponse::success(
            $this->maintenance->stateForTenant((string) tenant('id')),
            'Maintenance status fetched successfully.'
        );
    }
}
