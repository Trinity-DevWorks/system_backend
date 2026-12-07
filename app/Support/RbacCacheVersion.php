<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Version stamps for everything cached about "who may do what": permission matrices and branch access.
 *
 * Cached entries put the current version in their key. Changing roles, permissions, branches or a user's
 * branch assignments bumps the version, so old entries are simply never read again (no waiting for a TTL).
 * `generation()` changes in this process on every bump, so in-memory copies made earlier in the same
 * request or job are dropped too.
 *
 * Inside a database transaction the new version is written after the commit. Writing it earlier would let
 * another request rebuild the cache from the old rows under the new version, and keep that stale copy.
 */
final class RbacCacheVersion
{
    private const GLOBAL_KEY = 'rbac.invalidate.global';

    private const USER_KEY = 'rbac.invalidate.user.';

    private static int $generation = 0;

    /** Bumps made in this process whose new version is not written yet (transaction still open). */
    private static int $pending = 0;

    /** "<global>:<user>" stamp for one user, read from the shared cache. */
    public static function forUser(int|string $userId): string
    {
        $global = (string) Cache::get(TenantReferenceCache::scoped(self::GLOBAL_KEY), '0');
        $user = (string) Cache::get(TenantReferenceCache::scoped(self::USER_KEY.$userId), '0');

        return $global.':'.$user;
    }

    /** Everyone in this tenant: roles, permissions or branches changed. */
    public static function bumpAll(): void
    {
        self::bump(self::GLOBAL_KEY);
    }

    /** One user: their roles or branch assignments changed. */
    public static function bumpUser(int|string $userId): void
    {
        self::bump(self::USER_KEY.$userId);
    }

    private static function bump(string $key): void
    {
        $scopedKey = TenantReferenceCache::scoped($key);
        self::$generation++;
        self::$pending++;
        DB::afterCommit(static function () use ($scopedKey): void {
            Cache::forever($scopedKey, (string) hrtime(true));
            self::$generation++;
            self::$pending = max(0, self::$pending - 1);
        });
    }

    /**
     * True between a bump and its commit: the shared cache still holds the old version, so callers
     * must read the database directly (it already sees this transaction's changes).
     */
    public static function hasPendingBump(): bool
    {
        return self::$pending > 0;
    }

    /** New request or job: forget pending bumps left by a rolled-back transaction. */
    public static function resetPending(): void
    {
        self::$pending = 0;
    }

    /** Changes on every bump in this process; in-memory copies keyed by it go stale at once. */
    public static function generation(): int
    {
        return self::$generation;
    }
}
