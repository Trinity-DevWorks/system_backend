<?php

declare(strict_types=1);

namespace App\Http\Controllers\Central;

use App\DTOs\Central\ModuleResponseData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Central\UpdateModulePriceRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Module;
use App\Services\Central\CentralOverviewService;
use Illuminate\Http\JsonResponse;

/**
 * The module catalog (from config/modules.php): pages, which page uses which, and the price a tenant
 * pays for each module on top of its plan.
 */
class ModuleController extends Controller
{
    public function index(): JsonResponse
    {
        $modules = Module::query()
            ->withCount('tenants')
            ->orderBy('sort_order')
            ->orderBy('code')
            ->get();

        return ApiResponse::success(
            ModuleResponseData::collectionToArray($modules),
            'Modules fetched successfully.'
        );
    }

    public function update(UpdateModulePriceRequest $request, string $module): JsonResponse
    {
        $model = Module::query()->where('code', $module)->firstOrFail();
        $model->update($request->validated());
        CentralOverviewService::forget();

        return ApiResponse::success(
            ModuleResponseData::fromModel($model->refresh()->loadCount('tenants'))->toArray(),
            'Module prices saved.'
        );
    }
}
