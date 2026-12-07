<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Models\Tenant as TenantModel;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use Stancl\Tenancy\Contracts\Tenant;
use Stancl\Tenancy\Resolvers\DomainTenantResolver;

/**
 * Domain → tenant lookup, cached as plain arrays.
 *
 * Stancl caches the Tenant object itself, but our cache only unserializes plain data
 * (config cache.serializable_classes = false, a guard against gadget-chain attacks), so a cached
 * object would come back broken. We store the tenant's and its domains' attributes instead and
 * rebuild the models from them: no queries on a hit, and nothing executable in the cache.
 */
class CachedDomainTenantResolver extends DomainTenantResolver
{
    public function resolve(...$args): Tenant
    {
        if (! static::$shouldCache) {
            return $this->resolveWithoutCache(...$args);
        }

        $key = $this->getCacheKey(...$args);
        $cached = $this->cache->get($key);

        if (is_array($cached) && isset($cached['tenant'], $cached['domains'])) {
            $tenant = $this->hydrate($cached);
            $this->resolved($tenant, ...$args);

            return $tenant;
        }

        $tenant = $this->resolveWithoutCache(...$args);
        $this->cache->put($key, $this->dehydrate($tenant), static::$cacheTTL);

        return $tenant;
    }

    /** Same key for this class and the parent, so invalidation by domain works either way. */
    public function getCacheKey(...$args): string
    {
        return '_tenancy_resolver:'.DomainTenantResolver::class.':'.json_encode($args);
    }

    /** @return array{tenant: array<string, mixed>, domains: list<array<string, mixed>>} */
    private function dehydrate(Tenant $tenant): array
    {
        if (! $tenant instanceof TenantModel) {
            throw new LogicException('tenancy.tenant_model must be '.TenantModel::class);
        }
        $attributes = $tenant->getAttributes();
        unset($attributes[TenantModel::getDataColumn()]);

        return [
            'tenant' => $attributes,
            'domains' => $tenant->domains->map(fn (Model $domain): array => $domain->getAttributes())->values()->all(),
        ];
    }

    /** @param array{tenant: array<string, mixed>, domains: list<array<string, mixed>>} $cached */
    private function hydrate(array $cached): Tenant
    {
        $tenantModel = config('tenancy.tenant_model');
        $domainModel = config('tenancy.domain_model');

        /** @var Model&Tenant $tenant */
        $tenant = (new $tenantModel)->newFromBuilder($cached['tenant']);
        $tenant->setRelation('domains', $domainModel::hydrate($cached['domains']));

        return $tenant;
    }
}
