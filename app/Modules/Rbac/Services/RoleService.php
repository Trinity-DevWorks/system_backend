<?php

namespace App\Modules\Rbac\Services;

use App\Modules\Rbac\Models\Permission;
use App\Modules\Rbac\Models\Role;
use App\Modules\Rbac\Models\RolePermission;
use App\Modules\Rbac\RbacResourceCatalog;
use App\Services\ModuleEntitlementService;
use App\Services\PermissionService;
use App\Support\ListPagination;
use App\Support\TenantReferenceCache;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class RoleService
{
    private const CACHE_LIST = 'roles.list';

    private const OWNER_ROLE_NAME = 'Owner';

    private const SYSTEM_ROLE_NAMES = ['Owner', 'Admin'];

    public function __construct(
        private readonly PermissionService $permissionService,
        private readonly ModuleEntitlementService $modules,
    ) {}

    public function list(): Collection
    {
        return TenantReferenceCache::rememberModels(
            self::CACHE_LIST,
            Role::class,
            fn (): Collection => Role::query()->orderBy('name')->get()
        );
    }

    public function paginateForTable(?string $search, int $perPage): LengthAwarePaginator
    {
        $query = Role::query()->orderBy('name');
        ListPagination::applySearch($query, $search, ['name', 'description']);

        return $query->paginate($perPage);
    }

    /**
     * @param  array{name: string, description?: string|null, is_active: bool, permissions?: array<int, array<string, mixed>>}  $data
     */
    public function create(array $data): Role
    {
        return DB::transaction(function () use ($data): Role {
            $role = Role::query()->create([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'is_active' => $data['is_active'],
                // Highest discount % this role may give without a manager (null = no limit).
                'max_discount_percent' => $data['max_discount_percent'] ?? null,
                'created_by' => Auth::id(),
            ]);

            $permissions = $data['permissions'] ?? $this->defaultDeniedPermissionRows();
            $this->syncPermissions($role, $permissions);
            $this->permissionService->invalidateCacheForAllUsers();
            TenantReferenceCache::forget(self::CACHE_LIST);

            return $role->load('permissions');
        });
    }

    /**
     * @param  array{name: string, description?: string|null, is_active: bool, permissions?: array<int, array<string, mixed>>}  $data
     */
    public function update(Role $role, array $data): Role
    {
        return DB::transaction(function () use ($role, $data): Role {
            if ($role->name === self::OWNER_ROLE_NAME) {
                abort(422, 'Cannot edit the Owner role or its permissions.', [
                    'X-Error-Code' => 'ROLE_OWNER_EDIT_FORBIDDEN',
                ]);
            }

            if (in_array($role->name, self::SYSTEM_ROLE_NAMES, true) && $data['name'] !== $role->name) {
                abort(422, 'Cannot rename system role.', ['X-Error-Code' => 'ROLE_SYSTEM_RENAME_FORBIDDEN']);
            }

            $role->update([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'is_active' => $data['is_active'],
                // Highest discount % this role may give without a manager (null = no limit).
                'max_discount_percent' => $data['max_discount_percent'] ?? null,
            ]);

            if (array_key_exists('permissions', $data) && is_array($data['permissions'])) {
                $this->syncPermissions($role, $data['permissions']);
            }
            $this->permissionService->invalidateCacheForAllUsers();
            TenantReferenceCache::forget(self::CACHE_LIST);

            return $role->refresh()->load('permissions');
        });
    }

    public function delete(Role $role): void
    {
        if (in_array($role->name, self::SYSTEM_ROLE_NAMES, true)) {
            abort(422, 'Cannot delete system role.', ['X-Error-Code' => 'ROLE_SYSTEM_DELETE_FORBIDDEN']);
        }

        if ($role->users()->exists()) {
            abort(409, 'Cannot delete role while users are assigned.', ['X-Error-Code' => 'ROLE_DELETE_HAS_ASSIGNED_USERS']);
        }

        $role->delete();
        $this->permissionService->invalidateCacheForAllUsers();
        TenantReferenceCache::forget(self::CACHE_LIST);
    }

    /**
     * Replace a role's permission matrix without changing role metadata.
     *
     * @param  array<int, array<string, mixed>>  $permissionRows
     */
    public function updatePermissions(Role $role, array $permissionRows): Role
    {
        return DB::transaction(function () use ($role, $permissionRows): Role {
            if ($role->name === self::OWNER_ROLE_NAME) {
                abort(422, 'Cannot edit the Owner role or its permissions.', [
                    'X-Error-Code' => 'ROLE_OWNER_EDIT_FORBIDDEN',
                ]);
            }

            $this->syncPermissions($role, $permissionRows);
            $this->permissionService->invalidateCacheForAllUsers();

            return $role->refresh()->load('permissions');
        });
    }

    /**
     * @return array<int, array{permission_id: int, can_view: bool, can_add: bool, can_edit: bool, can_delete: bool, can_import: bool, can_export: bool, can_reverse: bool, can_reopen: bool, can_print: bool}>
     */
    private function defaultDeniedPermissionRows(): array
    {
        return Permission::query()
            ->orderBy('resource_key')
            ->get()
            ->map(fn (Permission $permission): array => [
                'permission_id' => $permission->id,
                'can_view' => false,
                'can_add' => false,
                'can_edit' => false,
                'can_delete' => false,
                'can_import' => false,
                'can_export' => false,
                'can_reverse' => false,
                'can_reopen' => false,
                'can_print' => false,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array<string, mixed>>  $permissionRows
     */
    private function syncPermissions(Role $role, array $permissionRows): void
    {
        // Pages the tenant does not have are hidden on the permissions screen: keep what the role had
        // for them, so switching a page back on gives the old permissions back.
        $tenantId = tenant('id');
        $hidden = $tenantId !== null ? array_keys($this->modules->unavailableResourcesForTenant((string) $tenantId)) : [];
        $hiddenIds = $hidden === [] ? [] : Permission::query()->whereIn('resource_key', $hidden)->pluck('id')->map(fn ($id): int => (int) $id)->all();

        $keep = $hiddenIds === [] ? [] : $role->permissions()->whereIn('permissions.id', $hiddenIds)->pluck('permissions.id')->all();
        $role->permissions()->detach(
            $role->permissions()->pluck('permissions.id')->reject(fn ($id): bool => in_array((int) $id, $keep, true))->all()
        );

        $permissionIds = [];
        foreach ($permissionRows as $row) {
            $permissionIds[] = (int) $row['permission_id'];
        }
        $keysById = Permission::query()
            ->whereIn('id', $permissionIds)
            ->pluck('resource_key', 'id');

        foreach ($permissionRows as $row) {
            $permissionId = (int) $row['permission_id'];
            if (in_array($permissionId, $hiddenIds, true)) {
                continue;
            }
            $resourceKey = (string) ($keysById[$permissionId] ?? '');
            $flags = $resourceKey !== ''
                ? RbacResourceCatalog::clampFlags($resourceKey, $row)
                : [
                    'can_view' => false,
                    'can_add' => false,
                    'can_edit' => false,
                    'can_delete' => false,
                    'can_import' => false,
                    'can_export' => false,
                    'can_reverse' => false,
                    'can_reopen' => false,
                    'can_print' => false,
                ];

            RolePermission::query()->create([
                'role_id' => $role->id,
                'permission_id' => $permissionId,
                ...$flags,
            ]);
        }
    }
}
