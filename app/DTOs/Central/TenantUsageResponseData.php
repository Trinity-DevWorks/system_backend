<?php

declare(strict_types=1);

namespace App\DTOs\Central;

use App\Enums\TenantStatus;
use App\Models\Central\Plan;
use App\Models\Central\TenantUsageSnapshot;
use App\Models\Tenant;
use Stancl\Tenancy\Database\Models\Domain;

/**
 * One row of the central Usage page: the tenant, its plan limits (null = unlimited) and the last
 * collected usage (`usage` null = not collected yet).
 */
readonly class TenantUsageResponseData
{
    private const BYTES_PER_MB = 1048576;

    /**
     * @param  array{id: int, name: string}|null  $plan
     * @param  array<string, int|null>  $limits
     * @param  array<string, mixed>|null  $usage
     */
    public function __construct(
        public string $id,
        public ?string $name,
        public string $status,
        public ?string $primaryDomain,
        public ?array $plan,
        public ?string $subscriptionEndsAt,
        public array $limits,
        public ?array $usage,
    ) {}

    public static function fromModel(Tenant $tenant): self
    {
        $plan = $tenant->relationLoaded('plan') ? $tenant->plan : null;
        $snapshot = $tenant->relationLoaded('usage') ? $tenant->usage : null;
        $domain = $tenant->relationLoaded('domains') ? $tenant->domains->first() : null;

        $status = $tenant->status instanceof TenantStatus
            ? $tenant->status->value
            : (string) ($tenant->status ?? TenantStatus::Active->value);

        return new self(
            id: (string) $tenant->id,
            name: $tenant->name !== null ? (string) $tenant->name : null,
            status: $status,
            primaryDomain: $domain instanceof Domain ? (string) $domain->domain : null,
            plan: $plan instanceof Plan ? ['id' => (int) $plan->id, 'name' => (string) $plan->name] : null,
            subscriptionEndsAt: $tenant->subscription_ends_at?->toDateString(),
            limits: array_combine(
                Plan::LIMITS,
                array_map(fn (string $key): ?int => $plan instanceof Plan ? $plan->limit($key) : null, Plan::LIMITS)
            ),
            usage: $snapshot instanceof TenantUsageSnapshot ? self::usage($snapshot) : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'status' => $this->status,
            'primary_domain' => $this->primaryDomain,
            'plan' => $this->plan,
            'subscription_ends_at' => $this->subscriptionEndsAt,
            'limits' => $this->limits,
            'usage' => $this->usage,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function usage(TenantUsageSnapshot $s): array
    {
        return [
            'users' => $s->active_users,
            'users_total' => $s->total_users,
            'branches' => $s->branches,
            'warehouses' => $s->warehouses,
            'storage_mb' => (int) ceil($s->storage_bytes / self::BYTES_PER_MB),
            'sales_invoices_month' => $s->sales_invoices_month,
            'purchase_invoices_month' => $s->purchase_invoices_month,
            'emails_per_month' => $s->emails_month,
            'last_activity_at' => $s->last_activity_at?->toIso8601String(),
            'computed_at' => $s->computed_at->toIso8601String(),
        ];
    }
}
