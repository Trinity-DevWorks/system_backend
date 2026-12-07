<?php

declare(strict_types=1);

namespace App\Modules\Branch\Services;

use App\Models\User;
use App\Modules\Branch\Models\Branch;
use App\Support\RbacCacheVersion;
use App\Support\TenantReferenceCache;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Which branches a user may work in, and the active branch of the request.
 *
 * Everything here is answered from one "branch access" snapshot per user (owner flag, branch list,
 * branch → role assignments). It is built with two queries, kept in the shared cache under the RBAC
 * version (RbacCacheVersion: any change to roles, branches or assignments makes a new one), and kept
 * in memory for the rest of the request. So the many branch checks a request makes cost no queries.
 */
class BranchContextService
{
    public const HEADER = 'X-Branch-Id';

    public const OWNER_ROLE_NAME = 'Owner';

    private const SNAPSHOT_TTL_SECONDS = 3600;

    /**
     * Snapshots and resolved active branches already worked out in this request or job.
     *
     * @var array<string, array{is_owner: bool, owner_role_id: int|null, branches: list<array{id: int, name: string, shortcut_name: string|null, is_default: bool, is_active: bool}>, assignments: array<int, int>}>
     */
    private static array $snapshots = [];

    /** @var array<string, int|null> */
    private static array $activeBranchIds = [];

    /** Forget in-memory copies; called when a request or queued job starts. */
    public static function flushMemo(): void
    {
        self::$snapshots = [];
        self::$activeBranchIds = [];
    }

    /**
     * Branches shown in the switcher (includes inactive — those are listed but not selectable).
     * Owner: all branches. Others: assigned branches.
     *
     * @return Collection<int, Branch>
     */
    public function accessibleBranches(?User $user = null): Collection
    {
        $user = $user ?? $this->authenticatedUser();
        if ($user === null) {
            return new Collection;
        }

        $access = $this->access($user);
        $rows = $access['is_owner']
            ? $access['branches']
            : array_values(array_filter(
                $access['branches'],
                fn (array $b): bool => isset($access['assignments'][$b['id']]),
            ));

        return Branch::hydrate($rows);
    }

    /**
     * Branch IDs the user may actually work in (active only).
     *
     * @return list<int>
     */
    public function accessibleBranchIds(?User $user = null): array
    {
        return $this->accessibleBranches($user)
            ->filter(fn (Branch $b): bool => (bool) $b->is_active)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    /**
     * Whether the user may switch into / operate as this branch (must be active).
     */
    public function canAccessBranch(int $branchId, ?User $user = null): bool
    {
        $user = $user ?? $this->authenticatedUser();
        if ($user === null) {
            return false;
        }

        if ($this->isOwner($user)) {
            foreach ($this->access($user)['branches'] as $branch) {
                if ($branch['id'] === $branchId) {
                    return $branch['is_active'];
                }
            }

            return false;
        }

        return in_array($branchId, $this->assignedBranchIds($user, activeOnly: true), true);
    }

    /**
     * Resolve the active branch for this request.
     * Prefers X-Branch-Id when valid; otherwise the user's saved preference; else default among accessible.
     */
    public function resolveActiveBranchId(?User $user = null): ?int
    {
        $user = $user ?? $this->authenticatedUser();
        if ($user === null) {
            return null;
        }

        $header = (string) request()->header(self::HEADER, '');
        $memoKey = $this->memoKey($user).':'.$header.':'.(int) ($user->preferred_branch_id ?? 0);
        if (array_key_exists($memoKey, self::$activeBranchIds)) {
            return self::$activeBranchIds[$memoKey];
        }

        $resolved = null;
        if ($header !== '' && ctype_digit($header) && $this->canAccessBranch((int) $header, $user)) {
            $resolved = (int) $header;
        }

        return self::$activeBranchIds[$memoKey] = $resolved ?? $this->fallbackBranchId($user);
    }

    /**
     * Persist the user's last chosen branch (no-op when unchanged or inaccessible).
     */
    public function rememberPreferredBranch(int $branchId, ?User $user = null): void
    {
        $user = $user ?? $this->authenticatedUser();
        if ($user === null) {
            return;
        }

        if (! $this->canAccessBranch($branchId, $user)) {
            return;
        }

        if ((int) ($user->preferred_branch_id ?? 0) === $branchId) {
            return;
        }

        $user->forceFill(['preferred_branch_id' => $branchId])->save();
    }

    /**
     * Clear preferred branch when the user can no longer access it.
     */
    public function clearPreferredBranchIfInaccessible(?User $user = null): void
    {
        $user = $user ?? $this->authenticatedUser();
        if ($user === null || $user->preferred_branch_id === null) {
            return;
        }

        if (! $this->canAccessBranch((int) $user->preferred_branch_id, $user)) {
            $user->forceFill(['preferred_branch_id' => null])->save();
        }
    }

    public function requireActiveBranchId(?User $user = null): int
    {
        $id = $this->resolveActiveBranchId($user);
        if ($id === null) {
            abort(422, 'No accessible branch available for this user.', [
                'X-Error-Code' => 'BRANCH_CONTEXT_REQUIRED',
            ]);
        }

        return $id;
    }

    /**
     * Owner if the user has the Owner role on any branch assignment.
     */
    public function isOwner(?User $user = null): bool
    {
        $user = $user ?? $this->authenticatedUser();
        if ($user === null) {
            return false;
        }

        return $this->access($user)['is_owner'];
    }

    /** The user's role in this branch, or null when not assigned there. */
    public function roleIdForBranch(User $user, int $branchId): ?int
    {
        return $this->access($user)['assignments'][$branchId] ?? null;
    }

    /** The Owner role's id (owners browsing a branch they are not assigned to act with it). */
    public function ownerRoleId(User $user): ?int
    {
        return $this->access($user)['owner_role_id'];
    }

    /**
     * @return array{
     *   active_branch_id: int|null,
     *   active_branch: array{id: int, name: string, shortcut_name: string|null, is_default: bool, is_active: bool}|null,
     *   preferred_branch_id: int|null,
     *   accessible_branches: list<array{id: int, name: string, shortcut_name: string|null, is_default: bool, is_active: bool}>,
     *   is_owner: bool
     * }
     */
    public function contextPayload(?User $user = null): array
    {
        $user = $user ?? $this->authenticatedUser();
        $accessible = $this->accessibleBranches($user);
        $activeId = $this->resolveActiveBranchId($user);
        $active = $activeId !== null
            ? $accessible->first(fn (Branch $b): bool => (int) $b->id === $activeId)
            : null;

        if ($active === null && $activeId !== null) {
            $active = Branch::query()->whereKey($activeId)->first(['id', 'name', 'shortcut_name', 'is_default', 'is_active']);
        }

        $preferredId = $user?->preferred_branch_id !== null ? (int) $user->preferred_branch_id : null;
        if ($preferredId !== null && ! $this->canAccessBranch($preferredId, $user)) {
            $preferredId = null;
        }

        return [
            'active_branch_id' => $activeId,
            'active_branch' => $active ? $this->branchToArray($active) : null,
            'preferred_branch_id' => $preferredId,
            'accessible_branches' => $accessible
                ->map(fn (Branch $b): array => $this->branchToArray($b))
                ->values()
                ->all(),
            'is_owner' => $this->isOwner($user),
        ];
    }

    /**
     * @return list<int>
     */
    private function assignedBranchIds(User $user, bool $activeOnly = true): array
    {
        $access = $this->access($user);
        $ids = [];
        foreach ($access['branches'] as $branch) {
            if (isset($access['assignments'][$branch['id']]) && (! $activeOnly || $branch['is_active'])) {
                $ids[] = $branch['id'];
            }
        }

        return $ids;
    }

    /**
     * The user's branch access: memory → shared cache → database (two queries).
     *
     * @return array{is_owner: bool, owner_role_id: int|null, branches: list<array{id: int, name: string, shortcut_name: string|null, is_default: bool, is_active: bool}>, assignments: array<int, int>}
     */
    private function access(User $user): array
    {
        if (RbacCacheVersion::hasPendingBump()) {
            return self::$snapshots[$this->memoKey($user)] ??= $this->loadAccess($user);
        }

        return self::$snapshots[$this->memoKey($user)] ??= Cache::remember(
            TenantReferenceCache::scoped('branch.access.'.$user->id.':'.RbacCacheVersion::forUser($user->id)),
            self::SNAPSHOT_TTL_SECONDS,
            fn (): array => $this->loadAccess($user),
        );
    }

    /**
     * @return array{is_owner: bool, owner_role_id: int|null, branches: list<array{id: int, name: string, shortcut_name: string|null, is_default: bool, is_active: bool}>, assignments: array<int, int>}
     */
    private function loadAccess(User $user): array
    {
        $assignments = [];
        $ownerRoleId = null;
        $rows = DB::table('branch_user')
            ->leftJoin('roles', 'branch_user.role_id', '=', 'roles.id')
            ->where('branch_user.user_id', $user->id)
            ->get(['branch_user.branch_id', 'branch_user.role_id', 'roles.name']);
        foreach ($rows as $row) {
            if ($row->role_id !== null) {
                $assignments[(int) $row->branch_id] = (int) $row->role_id;
            }
            if ($row->name === self::OWNER_ROLE_NAME) {
                $ownerRoleId = (int) $row->role_id;
            }
        }

        $branches = Branch::query()
            ->orderByDesc('is_active')
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get(['id', 'name', 'shortcut_name', 'is_default', 'is_active'])
            ->map(fn (Branch $b): array => $this->branchToArray($b))
            ->values()
            ->all();

        return [
            'is_owner' => $ownerRoleId !== null,
            'owner_role_id' => $ownerRoleId,
            'branches' => $branches,
            'assignments' => $assignments,
        ];
    }

    /** In-memory key: tenant, user and the in-process RBAC generation. */
    private function memoKey(User $user): string
    {
        return TenantReferenceCache::scoped((string) $user->id).':'.RbacCacheVersion::generation();
    }

    private function fallbackBranchId(User $user): ?int
    {
        $switchable = $this->accessibleBranches($user)
            ->filter(fn (Branch $b): bool => (bool) $b->is_active)
            ->values();

        if ($switchable->isEmpty()) {
            return null;
        }

        $preferredId = $user->preferred_branch_id !== null ? (int) $user->preferred_branch_id : null;
        if ($preferredId !== null) {
            $preferred = $switchable->first(fn (Branch $b): bool => (int) $b->id === $preferredId);
            if ($preferred !== null) {
                return $preferredId;
            }
        }

        $default = $switchable->first(fn (Branch $b): bool => (bool) $b->is_default);

        return (int) ($default?->id ?? $switchable->first()->id);
    }

    /**
     * @return array{id: int, name: string, shortcut_name: string|null, is_default: bool, is_active: bool}
     */
    private function branchToArray(Branch $branch): array
    {
        return [
            'id' => (int) $branch->id,
            'name' => (string) $branch->name,
            'shortcut_name' => $branch->shortcut_name,
            'is_default' => (bool) $branch->is_default,
            'is_active' => (bool) $branch->is_active,
        ];
    }

    private function authenticatedUser(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }
}
