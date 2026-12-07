<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\DTOs\UserSessionResponseData;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use App\Services\UserSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Active sessions, same endpoints on central and tenant hosts:
 * `auth/sessions*` for the signed-in user, `users/{user}/sessions*` for admins.
 */
class UserSessionController extends Controller
{
    public function __construct(
        private readonly UserSessionService $sessions,
    ) {}

    public function mine(Request $request): JsonResponse
    {
        return $this->listFor($this->me($request), $request);
    }

    public function revokeMine(Request $request, int $session): JsonResponse
    {
        $user = $this->me($request);
        if ($session === $this->currentTokenId($request)) {
            abort(422, 'Use sign out to end this session.', ['X-Error-Code' => 'SESSION_IS_CURRENT']);
        }
        $this->sessions->revoke($user, $session);

        return $this->listFor($user, $request, 'Session signed out.');
    }

    public function revokeOthers(Request $request): JsonResponse
    {
        $user = $this->me($request);
        $current = $this->currentTokenId($request);
        if ($current === null) {
            abort(422, 'No current session.', ['X-Error-Code' => 'SESSION_NOT_FOUND']);
        }
        $this->sessions->revokeOthers($user, $current);

        return $this->listFor($user, $request, 'Other sessions signed out.');
    }

    public function index(Request $request, User $user): JsonResponse
    {
        return $this->listFor($user, $request);
    }

    public function revoke(Request $request, User $user, int $session): JsonResponse
    {
        $this->sessions->revoke($user, $session);

        return $this->listFor($user, $request, 'Session signed out.');
    }

    public function revokeAll(Request $request, User $user): JsonResponse
    {
        $this->sessions->signOutEverywhere($user);

        return $this->listFor($user, $request, 'Signed out everywhere.');
    }

    private function listFor(User $user, Request $request, string $message = 'Sessions fetched successfully.'): JsonResponse
    {
        // The current token only counts as "this device" when it belongs to this user.
        $me = $request->user();
        $current = $me instanceof User && (string) $me->id === (string) $user->id ? $this->currentTokenId($request) : null;

        return ApiResponse::success(
            UserSessionResponseData::collectionToArray($this->sessions->list($user, $current)),
            $message
        );
    }

    private function me(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    private function currentTokenId(Request $request): ?int
    {
        $user = $request->user();
        $token = $user instanceof User ? $user->currentAccessToken() : null;

        return $token instanceof PersonalAccessToken ? (int) $token->id : null;
    }
}
