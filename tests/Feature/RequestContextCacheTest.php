<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Branch\Models\Branch;
use App\Modules\Rbac\Models\Permission;
use App\Modules\Rbac\Models\Role;
use App\Modules\Rbac\Models\RolePermission;
use App\Services\PermissionService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Money\MoneyTestCase;

/**
 * Tenant, branch and permission checks are cached (BranchContextService, RbacCacheVersion, the tenant
 * domain cache). These tests prove the cache saves the queries and that every change still applies on the
 * very next request.
 */
class RequestContextCacheTest extends MoneyTestCase
{
    public function test_a_warm_request_makes_no_tenant_branch_or_permission_queries(): void
    {
        $this->send('GET', 'customers')->assertOk(); // warms the caches

        $sql = $this->queriesDuring(fn () => $this->send('GET', 'customers')->assertOk());

        $context = array_filter($sql, fn (string $q): bool => (bool) preg_match('/"(tenants|domains|branches|branch_user|roles|role_permissions)"/', $q));
        $this->assertSame([], array_values($context), 'Context queries on a warm request');
        $this->assertLessThanOrEqual(5, count($sql), implode("\n", $sql));
    }

    public function test_taking_a_user_off_a_branch_applies_on_the_next_request(): void
    {
        $second = $this->createBranch('Second');
        [$userId, $token, $roleId] = $this->limitedUser([$this->defaultBranchId(), $second]);

        $this->sendAs($token, 'customers', $second)->assertOk()->assertHeader('X-Branch-Id', (string) $second);

        $this->send('PUT', "users/{$userId}", [
            'name' => 'Limited User',
            'email' => 'limited@test.local',
            'is_active' => true,
            'branch_assignments' => [['branch_id' => $this->defaultBranchId(), 'role_id' => $roleId]],
        ])->assertOk();

        // Asking for the removed branch now falls back to the one still assigned.
        $this->sendAs($token, 'customers', $second)->assertOk()->assertHeader('X-Branch-Id', (string) $this->defaultBranchId());
    }

    public function test_deactivating_a_branch_applies_on_the_next_request(): void
    {
        $second = $this->createBranch('Closing');
        $this->sendAs($this->token, 'customers', $second)->assertOk()->assertHeader('X-Branch-Id', (string) $second);

        $this->send('PUT', "branches/{$second}", $this->branchPayload('Closing', false))->assertOk();

        $this->sendAs($this->token, 'customers', $second)->assertOk()->assertHeader('X-Branch-Id', (string) $this->defaultBranchId());
    }

    public function test_removing_a_permission_applies_on_the_next_request(): void
    {
        [, $token, $roleId] = $this->limitedUser([$this->defaultBranchId()]);
        $this->sendAs($token, 'customers')->assertOk();

        // The owner takes "view customers" away through the roles screen's API.
        $permissionId = (int) $this->tenant->run(fn () => Permission::query()->where('resource_key', 'customers')->valueOrFail('id'));
        $flags = array_fill_keys(['can_view', 'can_add', 'can_edit', 'can_delete', 'can_import', 'can_export', 'can_reverse', 'can_reopen'], false);
        $this->send('PUT', "roles/{$roleId}/permissions", [
            'permissions' => [['permission_id' => $permissionId, ...$flags]],
        ])->assertOk();

        $this->sendAs($token, 'customers')->assertForbidden();
    }

    public function test_a_removed_domain_stops_working_at_once(): void
    {
        $this->send('GET', 'customers')->assertOk(); // the domain is now in the cache

        $this->tenant->domains()->where('domain', $this->tenantDomain)->firstOrFail()->delete();

        $this->assertNotSame(200, $this->send('GET', 'customers')->status());
    }

    // ---------------------------------------------------------------- helpers

    /** @return list<string> */
    private function queriesDuring(callable $callback): array
    {
        $sql = [];
        $this->app['events']->listen(QueryExecuted::class, function (QueryExecuted $q) use (&$sql): void {
            $sql[] = $q->sql;
        });
        $callback();
        $this->app['events']->forget(QueryExecuted::class);

        return $sql;
    }

    private function sendAs(string $token, string $path, ?int $branchId = null): TestResponse
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }
        $this->app['auth']->forgetGuards();
        $request = $this->asTenantRequest($token);
        if ($branchId !== null) {
            $request = $request->withHeaders(['X-Branch-Id' => (string) $branchId]);
        }

        return $request->json('GET', $this->tenantUrl($path));
    }

    private function defaultBranchId(): int
    {
        return (int) $this->tenant->run(fn () => Branch::query()->where('is_default', true)->value('id'));
    }

    private function createBranch(string $name): int
    {
        return (int) $this->send('POST', 'branches', $this->branchPayload($name, true))->assertCreated()->json('data.id');
    }

    /** @return array<string, mixed> */
    private function branchPayload(string $name, bool $active): array
    {
        return ['name' => $name, 'shortcut_name' => strtoupper(substr($name, 0, 3)), 'is_active' => $active, 'is_default' => false];
    }

    /**
     * A non-owner user who may view customers in the given branches.
     *
     * @param  list<int>  $branchIds
     * @return array{0: string, 1: string, 2: int}
     */
    private function limitedUser(array $branchIds): array
    {
        return $this->tenant->run(function () use ($branchIds): array {
            $role = Role::query()->create(['name' => 'Cache check', 'is_active' => true]);
            RolePermission::query()->create([
                'role_id' => $role->id,
                'permission_id' => (int) Permission::query()->where('resource_key', 'customers')->valueOrFail('id'),
                'can_view' => true,
            ]);
            $user = User::factory()->create(['name' => 'Limited User', 'email' => 'limited@test.local', 'is_active' => true]);
            foreach ($branchIds as $branchId) {
                $user->branches()->attach($branchId, ['role_id' => $role->id]);
            }
            app(PermissionService::class)->invalidateCacheForUser($user);

            return [(string) $user->id, $user->createToken('cache')->plainTextToken, (int) $role->id];
        });
    }
}
