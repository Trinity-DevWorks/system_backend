<?php

declare(strict_types=1);

namespace App\Services;

use App\Http\Responses\ApiResponse;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Locks an account (per email, per tenant or central) for a few minutes after repeated wrong
 * passwords. The per-IP `throttle:login` limit stays in front of it; this one stops guessing a
 * single account from many IPs. Unknown emails are counted the same way, so the answer never
 * tells whether an account exists.
 */
final class LoginLockoutService
{
    public const ERROR_CODE = 'ACCOUNT_LOCKED';

    public function __construct(
        private readonly AuditWriter $auditWriter,
    ) {}

    /**
     * The 429 response to return when the account is locked, else null.
     */
    public function lockedResponse(string $email): ?JsonResponse
    {
        // Redis hands numbers back as strings.
        $stored = Cache::get($this->lockKey($email));
        $until = is_numeric($stored) ? (int) $stored : 0;
        if ($until <= time()) {
            return null;
        }

        $minutes = max(1, (int) ceil(($until - time()) / 60));

        return ApiResponse::error(
            'Too many failed sign-in attempts. Try again in '.$minutes.' minute(s).',
            429,
            ['retry_after_minutes' => $minutes, 'params' => ['minutes' => $minutes]],
            [],
            null,
            null,
            self::ERROR_CODE,
        );
    }

    /**
     * Counts one wrong password (within the lockout window); the max-th one locks the account for
     * the full lockout time and is audited.
     */
    public function recordFailure(string $email, ?User $user, string $tags): void
    {
        $seconds = $this->lockoutMinutes() * 60;
        $key = $this->counterKey($email);
        RateLimiter::hit($key, $seconds);

        if (RateLimiter::attempts($key) >= $this->maxAttempts()) {
            RateLimiter::clear($key);
            Cache::put($this->lockKey($email), time() + $seconds, $seconds);

            $this->auditWriter->write(
                event: 'login_locked',
                auditable: $user,
                user: null,
                newValues: ['email' => $this->normalize($email), 'minutes' => $this->lockoutMinutes()],
                tags: $tags,
            );
        }
    }

    /**
     * Successful sign-in or password reset: start counting from zero.
     */
    public function clear(string $email): void
    {
        RateLimiter::clear($this->counterKey($email));
        Cache::forget($this->lockKey($email));
    }

    private function counterKey(string $email): string
    {
        return 'login-failures:'.$this->scopedEmail($email);
    }

    private function lockKey(string $email): string
    {
        return 'login-locked:'.$this->scopedEmail($email);
    }

    /** Same email in two tenants (or central) = two accounts. */
    private function scopedEmail(string $email): string
    {
        $scope = tenancy()->initialized ? 'tenant:'.(string) tenant('id') : 'central';

        return $scope.':'.sha1($this->normalize($email));
    }

    private function normalize(string $email): string
    {
        return strtolower(trim($email));
    }

    private function maxAttempts(): int
    {
        return max(1, (int) config('security.login_lockout_max_attempts', 5));
    }

    private function lockoutMinutes(): int
    {
        return max(1, (int) config('security.login_lockout_minutes', 15));
    }
}
