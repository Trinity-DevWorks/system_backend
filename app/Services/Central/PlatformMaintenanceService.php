<?php

declare(strict_types=1);

namespace App\Services\Central;

use App\Events\PlatformStatusChanged;
use App\Models\Central\PlatformMaintenance;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Maintenance mode for tenants. Read on every tenant request, so the row is cached under one global
 * key (not per tenant), and saving from central clears it for everyone at once.
 *
 * States for a tenant: `off`, `scheduled` (enabled, starts later: tenants see a warning banner),
 * `active` (tenant routes answer 503 TENANT_MAINTENANCE). After `ends_at` it is over on its own.
 */
final class PlatformMaintenanceService
{
    public const ERROR_CODE = 'TENANT_MAINTENANCE';

    private const CACHE_KEY = 'central.platform_maintenance';

    private const CACHE_SECONDS = 300;

    public function get(): PlatformMaintenance
    {
        /** @var array<string, mixed> $attributes */
        $attributes = Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, fn (): array => PlatformMaintenance::singleton()->getAttributes());

        /** @var PlatformMaintenance */
        return PlatformMaintenance::query()->getModel()->newFromBuilder($attributes);
    }

    /**
     * @param  array<string, mixed>  $data  validated UpdatePlatformMaintenanceRequest
     */
    public function update(array $data): PlatformMaintenance
    {
        $selected = $data['applies_to'] === PlatformMaintenance::APPLIES_SELECTED;

        $maintenance = PlatformMaintenance::singleton();
        $maintenance->update([
            'is_enabled' => (bool) $data['is_enabled'],
            'applies_to' => $data['applies_to'],
            'tenant_ids' => $selected ? array_values(array_unique(array_map('strval', $data['tenant_ids'] ?? []))) : null,
            'message_en' => $this->clean($data['message_en'] ?? null),
            'message_ar' => $this->clean($data['message_ar'] ?? null),
            'starts_at' => $data['starts_at'] ?? null,
            'ends_at' => $data['ends_at'] ?? null,
        ]);
        Cache::forget(self::CACHE_KEY);
        // Open tenant apps re-check right away (Reverb push; resolved lazily to avoid a cycle).
        app(PlatformStatusBroadcaster::class)->changed([PlatformStatusChanged::SCOPE_MAINTENANCE]);

        return $maintenance->refresh();
    }

    /**
     * What a tenant sees right now.
     *
     * @return array{state: string, message_en: string|null, message_ar: string|null, starts_at: string|null, ends_at: string|null}
     */
    public function stateForTenant(string $tenantId): array
    {
        $m = $this->get();
        $state = $this->appliesTo($m, $tenantId) ? $this->timeState($m) : 'off';
        // A window that has passed is simply over for tenants.
        $state = $state === 'ended' ? 'off' : $state;

        return [
            'state' => $state,
            'message_en' => $state === 'off' ? null : $m->message_en,
            'message_ar' => $state === 'off' ? null : $m->message_ar,
            'starts_at' => $state === 'off' ? null : $m->starts_at?->toIso8601String(),
            'ends_at' => $state === 'off' ? null : $m->ends_at?->toIso8601String(),
        ];
    }

    public function isActiveForTenant(string $tenantId): bool
    {
        $m = $this->get();

        return $this->appliesTo($m, $tenantId) && $this->timeState($m) === 'active';
    }

    /**
     * Central screen: the saved settings plus the overall state (`off`, `scheduled`, `active`, `ended`).
     *
     * @return array<string, mixed>
     */
    public function payload(PlatformMaintenance $m): array
    {
        return [
            'is_enabled' => $m->is_enabled,
            'applies_to' => $m->applies_to,
            'tenant_ids' => $m->tenant_ids ?? [],
            'message_en' => $m->message_en,
            'message_ar' => $m->message_ar,
            'starts_at' => $m->starts_at?->toIso8601String(),
            'ends_at' => $m->ends_at?->toIso8601String(),
            'state' => $this->timeState($m),
            'updated_at' => $m->updated_at?->toIso8601String(),
        ];
    }

    private function appliesTo(PlatformMaintenance $m, string $tenantId): bool
    {
        if (! $m->is_enabled) {
            return false;
        }

        return $m->applies_to !== PlatformMaintenance::APPLIES_SELECTED
            || in_array($tenantId, $m->tenant_ids ?? [], true);
    }

    /** off | scheduled | active | ended */
    private function timeState(PlatformMaintenance $m): string
    {
        if (! $m->is_enabled) {
            return 'off';
        }

        $now = Carbon::now();
        if ($m->ends_at !== null && $m->ends_at->lte($now)) {
            return 'ended';
        }

        return $m->starts_at !== null && $m->starts_at->gt($now) ? 'scheduled' : 'active';
    }

    private function clean(mixed $value): ?string
    {
        $text = is_string($value) ? trim($value) : '';

        return $text === '' ? null : $text;
    }
}
