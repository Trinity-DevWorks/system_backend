<?php

declare(strict_types=1);

namespace App\Services;

use App\Jobs\BootstrapTenantRbac;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Stancl\Tenancy\Database\Models\Domain;

/**
 * Creates a company (tenant): its schema (migrated by Stancl's TenantCreated pipeline), its domain,
 * the owner user, roles/permissions and the default modules.
 *
 * Used by the central API (TenantController::store) and by `php artisan tenants:create`,
 * so both create companies exactly the same way.
 */
final class TenantProvisioner
{
    /** Subdomains that cannot be tenant workspace ids (central app + common hosts). */
    public const RESERVED_TENANT_SLUGS = ['app', 'www', 'api', 'admin', 'mail', 'ftp', 'cdn', 'static'];

    public function __construct(private readonly ModuleEntitlementService $modules) {}

    /**
     * @return array{tenant: Tenant, owner: array{name: string, email: string}, modules: mixed}
     *
     * @throws ValidationException when the domain is invalid or already taken
     */
    public function create(string $name, string $domain, string $ownerEmail, string $ownerPassword): array
    {
        $domain = strtolower(trim($domain));
        $tenantId = self::tenantIdFromHost($domain);

        if ($tenantId === '') {
            throw ValidationException::withMessages([
                'domain' => ['Could not derive a tenant id from this domain (use e.g. tenant.localhost).'],
            ]);
        }

        if (! preg_match('/^[a-z0-9][a-z0-9_-]*$/', $tenantId) || strlen($tenantId) > 63) {
            throw ValidationException::withMessages([
                'domain' => ['Subdomain must start with a letter or digit, then letters, digits, underscores, or hyphens (max 63 chars).'],
            ]);
        }

        if (in_array($tenantId, self::RESERVED_TENANT_SLUGS, true)) {
            throw ValidationException::withMessages([
                'domain' => ['This subdomain is reserved.'],
            ]);
        }

        if (Tenant::query()->whereKey($tenantId)->exists()) {
            throw ValidationException::withMessages([
                'domain' => ['A tenant with this subdomain already exists.'],
            ]);
        }

        if (Domain::query()->where('domain', $domain)->exists()) {
            throw ValidationException::withMessages([
                'domain' => ['This domain is already registered.'],
            ]);
        }

        $tenant = Tenant::create([
            'id' => $tenantId,
            'name' => $name,
        ]);

        $tenant->domains()->create([
            'domain' => $domain,
        ]);

        $ownerName = "{$name}_owner";
        $ownerUserId = null;

        $tenant->run(function () use ($ownerName, $ownerEmail, $ownerPassword, &$ownerUserId): void {
            $user = User::query()->create([
                'name' => $ownerName,
                'email' => $ownerEmail,
                'password' => $ownerPassword,
                'is_active' => true,
            ]);
            $ownerUserId = $user->id;
        });

        if ($ownerUserId === null) {
            throw new RuntimeException('Failed to create tenant owner user.');
        }

        BootstrapTenantRbac::dispatchSync($tenant, $ownerUserId);
        $this->modules->assignDefaults($tenant);

        return [
            'tenant' => $tenant,
            'owner' => ['name' => $ownerName, 'email' => $ownerEmail],
            'modules' => $this->modules->codesForTenant($tenant->id),
        ];
    }

    /** First DNS label of the host is the tenant id / PostgreSQL schema name (same as legacy backend). */
    public static function tenantIdFromHost(string $host): string
    {
        if ($host === '') {
            return '';
        }

        $first = strstr($host, '.', true);

        return $first !== false ? $first : $host;
    }
}
