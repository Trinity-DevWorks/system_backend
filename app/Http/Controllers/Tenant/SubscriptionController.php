<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Tenant;
use App\Services\Central\TenantPriceService;
use App\Services\PlanLimitService;
use Illuminate\Http\JsonResponse;

/**
 * The tenant's own plan, limits (null = unlimited), current usage, subscription dates, and the
 * modules it pays for.
 * Read-only here; plans are managed from the central domain.
 */
class SubscriptionController extends Controller
{
    public function __construct(
        private readonly PlanLimitService $planLimits,
        private readonly TenantPriceService $prices,
    ) {}

    public function __invoke(): JsonResponse
    {
        /** @var Tenant $tenant */
        $tenant = tenant();

        return ApiResponse::success(
            [
                ...$this->planLimits->current(),
                'usage' => $this->planLimits->usage(),
                // Modules chosen (with prices) and the total per billing period.
                'price_summary' => $this->prices->summary($tenant),
            ],
            'Subscription fetched successfully.'
        );
    }
}
