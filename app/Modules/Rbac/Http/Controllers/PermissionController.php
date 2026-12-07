<?php

namespace App\Modules\Rbac\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Modules\Rbac\DTOs\PermissionCatalogResponseData;
use App\Modules\Rbac\Models\Permission;
use App\Modules\Rbac\Services\PermissionCatalogService;
use App\Services\ModuleEntitlementService;
use Illuminate\Http\JsonResponse;

class PermissionController extends Controller
{
    public function __construct(
        private readonly PermissionCatalogService $permissionCatalogService,
        private readonly ModuleEntitlementService $modules,
    ) {}

    /** The permissions screen lists only the pages this tenant has (its modules, pages not switched off). */
    public function index(): JsonResponse
    {
        $hidden = $this->modules->unavailableResourcesForTenant((string) tenant('id'));
        $rows = $this->permissionCatalogService->allOrdered()
            ->reject(fn (Permission $p): bool => isset($hidden[(string) $p->resource_key]))
            ->values();

        return ApiResponse::success(
            PermissionCatalogResponseData::collectionToArray($rows),
            'Permissions fetched successfully.'
        );
    }
}
