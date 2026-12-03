<?php

declare(strict_types=1);

namespace App\Services\Central;

use App\Enums\BillingCycle;
use App\Models\Central\Plan;
use App\Models\Tenant;
use App\Services\ModuleEntitlementService;
use App\Support\ListPagination;
use App\Support\TenantReferenceCache;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Subscription plans (limits + base price): CRUD. Modules are chosen per tenant, not per plan.
 */
final class PlanService
{
    private const CACHE_LIST = 'central.plans.list';

    public function __construct(
        private readonly TenantSubscriptionService $subscriptions,
        private readonly ModuleEntitlementService $modules,
    ) {}

    public static function forgetListCache(): void
    {
        TenantReferenceCache::forget(self::CACHE_LIST);
    }

    /**
     * Plans for selects (`?section=names`), ordered like the table.
     *
     * @return Collection<int, Plan>
     */
    public function list(): Collection
    {
        return TenantReferenceCache::rememberModels(
            self::CACHE_LIST,
            Plan::class,
            fn (): Collection => Plan::query()->orderBy('sort_order')->orderBy('name')->get()
        );
    }

    public function paginateForTable(?string $search, int $perPage): LengthAwarePaginator
    {
        $query = Plan::query()
            ->withCount('tenants')
            ->orderBy('sort_order')
            ->orderBy('name');
        ListPagination::applySearch($query, $search, ['name', 'description']);

        return $query->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $data  validated StorePlanRequest
     */
    public function create(array $data): Plan
    {
        $plan = Plan::query()->create($this->attributes($data));

        self::forgetListCache();
        CentralOverviewService::forget();

        return $this->fresh($plan);
    }

    /**
     * Changing limits clears the cached limits of every tenant on the plan.
     *
     * @param  array<string, mixed>  $data  validated UpdatePlanRequest
     */
    public function update(Plan $plan, array $data): Plan
    {
        $plan->update($this->attributes($data));

        Tenant::query()->where('plan_id', $plan->id)->each(
            fn (Tenant $tenant) => $this->subscriptions->forgetLimitsCache($tenant)
        );

        self::forgetListCache();
        CentralOverviewService::forget();

        return $this->fresh($plan);
    }

    public function delete(Plan $plan): void
    {
        if ($plan->tenants()->exists()) {
            abort(409, 'Move the tenants on this plan to another plan before deleting it.', ['X-Error-Code' => 'PLAN_IN_USE']);
        }

        $plan->delete();
        self::forgetListCache();
        CentralOverviewService::forget();
    }

    /**
     * Syncs the module catalog, seeds the "Unlimited" plan (no limits) when no plan exists, and puts
     * every tenant without a plan on it. Safe to run repeatedly.
     */
    public function ensureDefaultPlan(): Plan
    {
        $this->modules->syncCatalog();

        $plan = Plan::query()->where('name', Plan::DEFAULT_PLAN_NAME)->first()
            ?? Plan::query()->orderBy('sort_order')->orderBy('id')->first();

        if ($plan === null) {
            $plan = Plan::query()->create([
                'name' => Plan::DEFAULT_PLAN_NAME,
                'description' => 'No limits.',
                'price' => 0,
                'currency' => 'USD',
                'billing_cycle' => BillingCycle::Monthly,
                'email_enabled' => true,
                'is_active' => true,
                'sort_order' => 0,
            ]);
            self::forgetListCache();
        }

        Tenant::query()->whereNull('plan_id')->each(
            fn (Tenant $tenant) => $this->subscriptions->assign($tenant, $plan, now()->startOfDay(), null, null)
        );

        return $plan;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        return [
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'price' => $data['price'],
            'currency' => strtoupper((string) $data['currency']),
            'billing_cycle' => $data['billing_cycle'],
            'max_users' => $data['max_users'] ?? null,
            'max_branches' => $data['max_branches'] ?? null,
            'max_warehouses' => $data['max_warehouses'] ?? null,
            'max_storage_mb' => $data['max_storage_mb'] ?? null,
            'email_enabled' => (bool) ($data['email_enabled'] ?? true),
            'max_emails_per_month' => $data['max_emails_per_month'] ?? null,
            'is_active' => $data['is_active'],
            'sort_order' => $data['sort_order'] ?? 0,
        ];
    }

    private function fresh(Plan $plan): Plan
    {
        return $plan->refresh()->loadCount('tenants');
    }
}
