<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use App\Services\PermissionService;

/**
 * Item cost prices are shown only to roles with View on `cost_prices` (Owner and Admin have it). A cashier who
 * sells does not need to see what the goods cost. Work done without a signed-in user (jobs, console) sees them.
 */
final class CostVisibility
{
    public static function allowed(): bool
    {
        $user = request()->user();
        if (! $user instanceof User) {
            return true;
        }

        return app(PermissionService::class)->userHas('cost_prices', 'view', $user);
    }

    public static function show(mixed $cost): ?string
    {
        return $cost !== null && self::allowed() ? (string) $cost : null;
    }
}
