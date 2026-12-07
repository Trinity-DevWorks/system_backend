<?php

declare(strict_types=1);

namespace App\Providers;

use App\Jobs\BootstrapTenantChartOfAccounts;
use App\Jobs\BootstrapTenantDefaultBranch;
use App\Jobs\BootstrapTenantItemTypes;
use App\Jobs\BootstrapTenantUnitCatalog;
use App\Jobs\BootstrapTenantWalkInCustomer;
use App\Models\Tenant;
use App\Tenancy\CachedDomainTenantResolver;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Stancl\JobPipeline\JobPipeline;
use Stancl\Tenancy\Database\Models\Domain;
use Stancl\Tenancy\Events;
use Stancl\Tenancy\Jobs;
use Stancl\Tenancy\Listeners;
use Stancl\Tenancy\Middleware;
use Stancl\Tenancy\Resolvers\DomainTenantResolver;

class TenancyServiceProvider extends ServiceProvider
{
    // By default, no namespace is used to support the callable array syntax.
    public static string $controllerNamespace = '';

    public function events()
    {
        return [
            // Tenant events
            Events\CreatingTenant::class => [],
            Events\TenantCreated::class => [
                JobPipeline::make([
                    Jobs\CreateDatabase::class,
                    Jobs\MigrateDatabase::class,
                    BootstrapTenantDefaultBranch::class,
                    BootstrapTenantItemTypes::class,
                    BootstrapTenantUnitCatalog::class,
                    BootstrapTenantChartOfAccounts::class,
                    BootstrapTenantWalkInCustomer::class,
                ])->send(function (Events\TenantCreated $event) {
                    return $event->tenant;
                })->shouldBeQueued(false), // `false` by default, but you probably want to make this `true` for production.
            ],
            Events\SavingTenant::class => [],
            Events\TenantSaved::class => [],
            Events\UpdatingTenant::class => [],
            Events\TenantUpdated::class => [],
            Events\DeletingTenant::class => [],
            Events\TenantDeleted::class => [
                JobPipeline::make([
                    Jobs\DeleteDatabase::class,
                ])->send(function (Events\TenantDeleted $event) {
                    return $event->tenant;
                })->shouldBeQueued(false), // `false` by default, but you probably want to make this `true` for production.
            ],

            // Domain events
            Events\CreatingDomain::class => [],
            Events\DomainCreated::class => [],
            Events\SavingDomain::class => [],
            Events\DomainSaved::class => [],
            Events\UpdatingDomain::class => [],
            Events\DomainUpdated::class => [],
            Events\DeletingDomain::class => [],
            Events\DomainDeleted::class => [],

            // Database events
            Events\DatabaseCreated::class => [],
            Events\DatabaseMigrated::class => [],
            Events\DatabaseSeeded::class => [],
            Events\DatabaseRolledBack::class => [],
            Events\DatabaseDeleted::class => [],

            // Tenancy events
            Events\InitializingTenancy::class => [],
            Events\TenancyInitialized::class => [
                Listeners\BootstrapTenancy::class,
            ],

            Events\EndingTenancy::class => [],
            Events\TenancyEnded::class => [
                Listeners\RevertToCentralContext::class,
            ],

            Events\BootstrappingTenancy::class => [],
            Events\TenancyBootstrapped::class => [],
            Events\RevertingToCentralContext::class => [],
            Events\RevertedToCentralContext::class => [],

            // Resource syncing
            Events\SyncedResourceSaved::class => [
                Listeners\UpdateSyncedResource::class,
            ],

            // Fired only when a synced resource is changed in a different DB than the origin DB (to avoid infinite loops)
            Events\SyncedResourceChangedInForeignDatabase::class => [],
        ];
    }

    public function register()
    {
        //
    }

    public function boot()
    {
        $this->bootEvents();
        $this->cacheTenantLookup();
        $this->mapRoutes();

        $this->makeTenancyMiddlewareHighestPriority();
    }

    /**
     * Find the tenant for a request's domain from the cache instead of the database on every request.
     *
     * The cached entry is removed whenever the tenant or one of its domains changes, so a suspended,
     * edited or deleted tenant, and a renamed or removed domain, take effect at once. The TTL is only a
     * safety net for changes made outside Eloquent (raw SQL).
     */
    protected function cacheTenantLookup(): void
    {
        // Caches plain arrays, not the Tenant object: see CachedDomainTenantResolver.
        $this->app->singleton(DomainTenantResolver::class, CachedDomainTenantResolver::class);
        DomainTenantResolver::$shouldCache = true;
        DomainTenantResolver::$cacheTTL = 3600;

        $forgetDomain = static function (?string $domain): void {
            if ($domain === null || $domain === '') {
                return;
            }
            $resolver = app(DomainTenantResolver::class);
            app('cache')->store(DomainTenantResolver::$cacheStore)->forget($resolver->getCacheKey($domain));
        };
        $forgetTenant = static function (Tenant $tenant) use ($forgetDomain): void {
            foreach (Domain::query()->where('tenant_id', $tenant->getTenantKey())->pluck('domain') as $domain) {
                $forgetDomain((string) $domain);
            }
        };

        Tenant::saved($forgetTenant);
        // "deleting": the domains still exist, so we know which entries to remove.
        Tenant::deleting($forgetTenant);

        $domainModel = config('tenancy.domain_model');
        $domainModel::saved(static function ($domain) use ($forgetDomain): void {
            $forgetDomain($domain->getOriginal('domain'));
            $forgetDomain($domain->domain);
        });
        $domainModel::deleted(static function ($domain) use ($forgetDomain): void {
            $forgetDomain($domain->getOriginal('domain') ?? $domain->domain);
        });
    }

    protected function bootEvents()
    {
        foreach ($this->events() as $event => $listeners) {
            foreach ($listeners as $listener) {
                if ($listener instanceof JobPipeline) {
                    $listener = $listener->toListener();
                }

                Event::listen($event, $listener);
            }
        }
    }

    protected function mapRoutes()
    {
        $this->app->booted(function () {
            if (file_exists(base_path('routes/tenant.php'))) {
                Route::namespace(static::$controllerNamespace)
                    ->group(base_path('routes/tenant.php'));
            }
        });
    }

    protected function makeTenancyMiddlewareHighestPriority()
    {
        $tenancyMiddleware = [
            // Even higher priority than the initialization middleware
            Middleware\PreventAccessFromCentralDomains::class,

            Middleware\InitializeTenancyByDomain::class,
            Middleware\InitializeTenancyBySubdomain::class,
            Middleware\InitializeTenancyByDomainOrSubdomain::class,
            Middleware\InitializeTenancyByPath::class,
            Middleware\InitializeTenancyByRequestData::class,
        ];

        foreach (array_reverse($tenancyMiddleware) as $middleware) {
            $this->app[Kernel::class]->prependToMiddlewarePriority($middleware);
        }
    }
}
