<?php

declare(strict_types=1);

namespace App\Support;

use App\Modules\Lookup\Support\LookupAccess;

/**
 * The pages (RBAC resources) of each sellable module (config/modules.php) and which pages use which
 * (taken from the form lookups in {@see LookupAccess}, so there is one source of truth).
 */
final class ModuleCatalog
{
    /** Core pages that can never be switched off (a tenant must manage its users and see its plan). */
    public const ALWAYS_ON = ['users', 'roles', 'permissions', 'subscription'];

    /**
     * @return list<string>
     */
    public static function resourcesOf(string $module): array
    {
        /** @var list<string> */
        return array_values(config("modules.catalog.{$module}.resources", []));
    }

    public static function moduleOf(string $resource): ?string
    {
        foreach (config('modules.catalog', []) as $code => $meta) {
            if (in_array($resource, $meta['resources'] ?? [], true)) {
                return (string) $code;
            }
        }

        return null;
    }

    /**
     * Pages a page uses in its forms (e.g. sales_invoices → customers, items, warehouses, …).
     *
     * @return array<string, list<string>>
     */
    public static function requiresMap(): array
    {
        static $map = null;
        if ($map !== null) {
            return $map;
        }

        $map = [];
        foreach (LookupAccess::definitions() as $definition) {
            foreach ($definition['used_by'] as $user) {
                if ($user !== $definition['resource']) {
                    $map[$user][] = $definition['resource'];
                }
            }
        }
        foreach (LookupAccess::itemsUsedBy() as $user) {
            if ($user !== 'items') {
                $map[$user][] = 'items';
            }
        }
        foreach ($map as $resource => $needs) {
            $needs = array_values(array_unique($needs));
            sort($needs);
            $map[$resource] = $needs;
        }
        ksort($map);

        return $map;
    }

    /**
     * Pages switched off that an enabled page uses: `[page => [missing pages]]`. Only pages of the
     * chosen modules count (a module that is not chosen is a separate decision).
     *
     * @param  array<string, list<string>>  $selection  module code => disabled pages
     * @return array<string, list<string>>
     */
    public static function warnings(array $selection): array
    {
        $enabled = [];
        $disabled = [];
        foreach ($selection as $module => $off) {
            foreach (self::resourcesOf($module) as $resource) {
                if (in_array($resource, $off, true)) {
                    $disabled[$resource] = true;
                } else {
                    $enabled[$resource] = true;
                }
            }
        }

        $warnings = [];
        foreach (self::requiresMap() as $resource => $needs) {
            if (! isset($enabled[$resource])) {
                continue;
            }
            $missing = array_values(array_filter($needs, fn (string $n): bool => isset($disabled[$n])));
            if ($missing !== []) {
                $warnings[$resource] = $missing;
            }
        }

        return $warnings;
    }
}
