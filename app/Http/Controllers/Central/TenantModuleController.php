<?php

declare(strict_types=1);

namespace App\Http\Controllers\Central;

use App\DTOs\Central\ModuleResponseData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Central\UpdateTenantModulesRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Tenant;
use App\Services\Central\TenantAdminService;
use App\Services\Central\TenantPriceService;
use App\Services\ModuleEntitlementService;
use App\Support\ModuleCatalog;
use Illuminate\Http\JsonResponse;

/**
 * A tenant's modules and the pages switched off in each (chosen per tenant; the plan only sets limits).
 */
class TenantModuleController extends Controller
{
    public function __construct(
        private readonly TenantAdminService $tenants,
        private readonly ModuleEntitlementService $modules,
        private readonly TenantPriceService $prices,
    ) {}

    public function show(string $tenant): JsonResponse
    {
        return ApiResponse::success($this->payload($this->tenants->find($tenant)), 'Tenant modules fetched successfully.');
    }

    public function update(UpdateTenantModulesRequest $request, string $tenant): JsonResponse
    {
        $model = $this->tenants->find($tenant);
        /** @var list<array{code: string, disabled_resources?: list<string>|null}> $selection */
        $selection = $request->validated('modules');
        $this->tenants->syncModules($model, $selection);

        return ApiResponse::success($this->payload($model), 'Tenant modules saved.');
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Tenant $tenant): array
    {
        $selection = $this->modules->selectionForTenant((string) $tenant->id);

        return [
            'tenant_id' => $tenant->id,
            'modules' => array_keys($selection),
            'selection' => array_map(
                fn (string $code, array $off): array => ['code' => $code, 'disabled_resources' => $off],
                array_keys($selection),
                array_values($selection),
            ),
            'warnings' => ModuleCatalog::warnings($selection),
            'price_summary' => $this->prices->summary($tenant),
            'available' => ModuleResponseData::collectionToArray($this->modules->catalog()),
        ];
    }
}
