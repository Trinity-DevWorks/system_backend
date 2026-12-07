<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Module;
use App\Models\Tenant;
use App\Models\TenantModule;
use App\Support\ModuleCatalog;
use App\Support\TenantReferenceCache;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ModuleEntitlementService
{
    public const CACHE_KEY = 'modules.assigned';

    public const DISABLED_CACHE_KEY = 'modules.disabled_resources';

    /**
     * Sync catalog rows from config/modules.php into the modules table. Prices are set in central
     * and never overwritten here.
     */
    public function syncCatalog(): void
    {
        foreach (config('modules.catalog', []) as $code => $meta) {
            Module::query()->updateOrCreate(
                ['code' => $code],
                [
                    'name' => $meta['name'],
                    'description' => $meta['description'] ?? null,
                    'is_core' => (bool) ($meta['is_core'] ?? false),
                    'sort_order' => (int) ($meta['sort_order'] ?? 0),
                ]
            );
        }
    }

    /**
     * @return list<string>
     */
    public function codesForTenant(string $tenantId): array
    {
        return $this->rememberCodesForTenant($tenantId);
    }

    /**
     * @return list<string>
     */
    private function rememberCodesForTenant(string $tenantId): array
    {
        /** @var list<string> */
        return Cache::remember(
            TenantReferenceCache::scopedForTenant($tenantId, self::CACHE_KEY),
            TenantReferenceCache::ttlSeconds(),
            fn (): array => $this->loadCodesFromDatabase($tenantId)
        );
    }

    /**
     * @return list<string>
     */
    private function loadCodesFromDatabase(string $tenantId): array
    {
        $codes = TenantModule::query()
            ->where('tenant_id', $tenantId)
            ->orderBy('module_code')
            ->pluck('module_code')
            ->map(fn ($code) => (string) $code)
            ->values()
            ->all();

        if (! in_array('core', $codes, true)) {
            $codes[] = 'core';
            sort($codes);
        }

        return $codes;
    }

    public function tenantHas(string $tenantId, string $moduleCode): bool
    {
        if ($moduleCode === 'core') {
            return true;
        }

        return in_array($moduleCode, $this->codesForTenant($tenantId), true);
    }

    /**
     * Assign default modules for a newly created tenant.
     */
    public function assignDefaults(Tenant $tenant): void
    {
        $defaults = array_values(array_unique(array_merge(
            ['core'],
            config('modules.default_on_create', ['core'])
        )));

        $this->syncTenantModules($tenant, $defaults);
    }

    /**
     * Replace the tenant's modules and the pages switched off in each. Core is always kept, and the
     * pages in {@see ModuleCatalog::ALWAYS_ON} cannot be switched off.
     *
     * @param  array<int|string, mixed>  $selection  module codes (`['core', 'sales']`), or rows
     *                                               `[{code, disabled_resources: [...]}, ...]`
     * @return list<string> the module codes after the change
     */
    public function syncTenantModules(Tenant $tenant, array $selection): array
    {
        $requested = $this->normalizeSelection($selection);

        DB::connection(config('tenancy.database.central_connection'))->transaction(function () use ($tenant, $requested): void {
            TenantModule::query()->where('tenant_id', $tenant->id)->delete();

            $now = now();
            $rows = [];
            foreach ($requested as $code => $disabled) {
                $rows[] = [
                    'tenant_id' => $tenant->id,
                    'module_code' => $code,
                    'disabled_resources' => $disabled === [] ? null : json_encode($disabled),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            TenantModule::query()->insert($rows);
        });

        TenantReferenceCache::forgetForTenant((string) $tenant->id, self::CACHE_KEY);
        TenantReferenceCache::forgetForTenant((string) $tenant->id, self::DISABLED_CACHE_KEY);

        return $this->codesForTenant($tenant->id);
    }

    /**
     * Module code => pages switched off, for the tenant (central screens; not cached).
     *
     * @return array<string, list<string>>
     */
    public function selectionForTenant(string $tenantId): array
    {
        $selection = [];
        foreach (TenantModule::query()->where('tenant_id', $tenantId)->orderBy('module_code')->get() as $row) {
            $selection[(string) $row->module_code] = array_values(array_map('strval', $row->disabled_resources ?? []));
        }
        if (! isset($selection['core'])) {
            $selection = ['core' => [], ...$selection];
        }

        return $selection;
    }

    /**
     * Pages switched off for the tenant (all modules together).
     *
     * @return list<string>
     */
    public function disabledResourcesForTenant(string $tenantId): array
    {
        /** @var list<string> */
        return Cache::remember(
            TenantReferenceCache::scopedForTenant($tenantId, self::DISABLED_CACHE_KEY),
            TenantReferenceCache::ttlSeconds(),
            function () use ($tenantId): array {
                $disabled = [];
                foreach (TenantModule::query()->where('tenant_id', $tenantId)->pluck('disabled_resources') as $value) {
                    $list = is_string($value) ? json_decode($value, true) : $value;
                    foreach (is_array($list) ? $list : [] as $resource) {
                        $disabled[] = (string) $resource;
                    }
                }

                return array_values(array_unique($disabled));
            }
        );
    }

    /**
     * Pages the tenant cannot use: every page of a module it does not have, plus the pages it
     * switched off. Pages outside the module catalog are never listed.
     *
     * @return array<string, true>
     */
    public function unavailableResourcesForTenant(string $tenantId): array
    {
        $codes = $this->codesForTenant($tenantId);
        $out = [];
        foreach (array_keys(config('modules.catalog', [])) as $code) {
            if (! in_array((string) $code, $codes, true)) {
                foreach (ModuleCatalog::resourcesOf((string) $code) as $resource) {
                    $out[$resource] = true;
                }
            }
        }
        foreach ($this->disabledResourcesForTenant($tenantId) as $resource) {
            $out[$resource] = true;
        }

        return $out;
    }

    public function tenantHasResource(string $tenantId, string $resource): bool
    {
        return ! isset($this->unavailableResourcesForTenant($tenantId)[$resource]);
    }

    /**
     * Validates a selection into `code => disabled pages`, core first and always present.
     *
     * @param  array<int|string, mixed>  $selection
     * @return array<string, list<string>>
     */
    public function normalizeSelection(array $selection): array
    {
        $validCodes = Module::query()->pluck('code')->map(fn ($c): string => (string) $c)->all();

        $requested = [];
        foreach ($selection as $item) {
            if (is_string($item)) {
                $requested[$item] = [];

                continue;
            }
            if (is_array($item) && isset($item['code'])) {
                $off = is_array($item['disabled_resources'] ?? null) ? $item['disabled_resources'] : [];
                $requested[(string) $item['code']] = array_values(array_unique(array_map('strval', $off)));
            }
        }

        $unknown = array_values(array_diff(array_keys($requested), $validCodes));
        if ($unknown !== []) {
            throw ValidationException::withMessages([
                'modules' => ['Unknown module code(s): '.implode(', ', $unknown)],
            ]);
        }

        $requested = ['core' => $requested['core'] ?? [], ...$requested];
        foreach ($requested as $code => $off) {
            $foreign = array_values(array_diff($off, ModuleCatalog::resourcesOf($code)));
            if ($foreign !== []) {
                throw ValidationException::withMessages([
                    'modules' => ["Page(s) not in module {$code}: ".implode(', ', $foreign)],
                ]);
            }
            $locked = array_values(array_intersect($off, ModuleCatalog::ALWAYS_ON));
            if ($locked !== []) {
                throw ValidationException::withMessages([
                    'modules' => ['These pages cannot be switched off: '.implode(', ', $locked)],
                ]);
            }
            sort($off);
            $requested[$code] = $off;
        }

        return $requested;
    }

    /**
     * @return Collection<int, Module>
     */
    public function catalog(): Collection
    {
        return Module::query()->orderBy('sort_order')->orderBy('code')->get();
    }

    /**
     * Grant every catalog module to a tenant (dev migration helper).
     */
    public function grantAll(Tenant $tenant): void
    {
        $this->syncTenantModules(
            $tenant,
            Module::query()->pluck('code')->all()
        );
    }
}
