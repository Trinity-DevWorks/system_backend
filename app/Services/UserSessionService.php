<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\UserSessionResponseData;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Active sessions: every sign-in is a Sanctum token, saved with the IP and browser it came from.
 * Lists, signs out one / all / all-but-this, and expires sessions left unused for
 * `security.session_idle_days`. Works on whichever database is current (central or a tenant).
 */
final class UserSessionService
{
    public function __construct(
        private readonly AuditWriter $auditWriter,
    ) {}

    /**
     * Creates the sign-in token with where it came from, and drops the user's dead ones.
     */
    public function issue(User $user, string $name, ?CarbonInterface $expiresAt, Request $request): string
    {
        $this->deadTokens($user)->delete();

        $new = $user->createToken($name, ['*'], $expiresAt);
        $new->accessToken->forceFill([
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 497),
        ])->save();

        return $new->plainTextToken;
    }

    /**
     * @return list<UserSessionResponseData>
     */
    public function list(User $user, ?int $currentTokenId): array
    {
        $sessions = $this->activeTokens($user)
            ->orderByRaw('coalesce(last_used_at, created_at) desc')
            ->get()
            ->map(fn (PersonalAccessToken $t): UserSessionResponseData => UserSessionResponseData::fromModel($t, $currentTokenId))
            ->all();

        // This device first.
        usort($sessions, fn (UserSessionResponseData $a, UserSessionResponseData $b): int => (int) $b->isCurrent <=> (int) $a->isCurrent);

        return $sessions;
    }

    /**
     * Signs out one device of the user. 404 when the session is not theirs (or already gone).
     */
    public function revoke(User $user, int $sessionId): void
    {
        $token = $user->tokens()->whereKey($sessionId)->first();
        if (! $token instanceof PersonalAccessToken) {
            abort(404, 'Session not found.', ['X-Error-Code' => 'SESSION_NOT_FOUND']);
        }

        $agent = (string) $token->getAttribute('user_agent');
        $ip = $token->getAttribute('ip_address');
        $token->delete();

        $this->audit('session_revoked', $user, ['session_id' => $sessionId, 'ip_address' => $ip, 'user_agent' => Str::limit($agent, 200)]);
    }

    /**
     * "Sign out all other devices": keeps only the session making the request.
     */
    public function revokeOthers(User $user, int $currentTokenId): int
    {
        $count = $this->revokeAll($user, $currentTokenId);
        $this->audit('sessions_revoked', $user, ['count' => $count, 'kept_current' => true]);

        return $count;
    }

    /**
     * Admin "Sign out everywhere" for another user (or themselves: then this session ends too).
     */
    public function signOutEverywhere(User $user): int
    {
        $count = $this->revokeAll($user);
        $this->audit('sessions_revoked', $user, ['count' => $count, 'kept_current' => false]);

        return $count;
    }

    /**
     * Deletes the user's sessions without auditing (callers audit their own action: password
     * change, deactivation, central support). `$exceptTokenId` keeps that one signed in.
     */
    public function revokeAll(User $user, ?int $exceptTokenId = null): int
    {
        return $user->tokens()
            ->when($exceptTokenId !== null, fn ($q) => $q->whereKeyNot($exceptTokenId))
            ->delete();
    }

    /**
     * Signed-in device count per user id, for every user in the current database (one query).
     *
     * @return array<string, int>
     */
    public function activeCountsByUser(): array
    {
        return PersonalAccessToken::query()
            ->where('tokenable_type', (new User)->getMorphClass())
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->whereRaw('coalesce(last_used_at, created_at) >= ?', [self::idleCutoff()])
            ->groupBy('tokenable_id')
            ->selectRaw('tokenable_id, count(*) as total')
            ->pluck('total', 'tokenable_id')
            ->mapWithKeys(fn ($total, $id): array => [(string) $id => (int) $total])
            ->all();
    }

    /**
     * Expired, or unused for longer than the idle limit. Used by Sanctum on every request.
     */
    public static function isDead(PersonalAccessToken $token): bool
    {
        if ($token->expires_at !== null && $token->expires_at->isPast()) {
            return true;
        }

        $lastActive = $token->last_used_at ?? $token->created_at;

        return $lastActive !== null && $lastActive->lt(self::idleCutoff());
    }

    /**
     * Deletes every dead session in the current database (scheduled daily).
     */
    public function pruneDead(): int
    {
        return PersonalAccessToken::query()
            ->where(fn (Builder $q) => $this->whereDead($q))
            ->delete();
    }

    /**
     * @return MorphMany<PersonalAccessToken, User>
     */
    private function activeTokens(User $user)
    {
        return $user->tokens()
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->whereRaw('coalesce(last_used_at, created_at) >= ?', [self::idleCutoff()]);
    }

    /**
     * @return MorphMany<PersonalAccessToken, User>
     */
    private function deadTokens(User $user)
    {
        return $user->tokens()->where(fn ($q) => $this->whereDead($q));
    }

    /**
     * @param  Builder<PersonalAccessToken>  $q
     * @return Builder<PersonalAccessToken>
     */
    private function whereDead($q)
    {
        return $q->where('expires_at', '<=', now())
            ->orWhereRaw('coalesce(last_used_at, created_at) < ?', [self::idleCutoff()]);
    }

    private static function idleCutoff(): CarbonInterface
    {
        return now()->subDays(max(1, (int) config('security.session_idle_days', 30)));
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function audit(string $event, User $user, array $values): void
    {
        $this->auditWriter->write(
            event: $event,
            auditable: $user,
            newValues: ['email' => (string) $user->email, ...$values],
            tags: tenancy()->initialized ? 'auth,security' : 'auth,security,central',
        );
    }
}
