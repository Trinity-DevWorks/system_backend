<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Modules\Lookup\Support\LookupAccess;
use App\Services\PermissionService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * `check.lookup:<resource_key>`: a read a document line needs (an item's units and prices, a barcode). Allowed
 * with View on the resource itself, or to any user of a document that looks it up (LookupAccess).
 */
class CheckLookupAccess
{
    public function __construct(private readonly PermissionService $permissionService) {}

    public function handle(Request $request, Closure $next, string $resourceKey): mixed
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return new JsonResponse(['message' => 'Unauthenticated.'], 401);
        }

        if ($this->permissionService->userHas($resourceKey, 'view', $user)) {
            return $next($request);
        }

        $usedBy = $resourceKey === 'items' ? LookupAccess::itemsUsedBy() : (LookupAccess::definitions()[str_replace('_', '-', $resourceKey)]['used_by'] ?? []);
        if (! LookupAccess::usesAny($usedBy, $user)) {
            return new JsonResponse(['message' => 'Forbidden.'], 403);
        }

        return $next($request);
    }
}
