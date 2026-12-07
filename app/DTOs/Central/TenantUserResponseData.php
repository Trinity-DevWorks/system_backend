<?php

declare(strict_types=1);

namespace App\DTOs\Central;

use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * One tenant user in the central tenant drawer (Users tab): read-only support view.
 */
readonly class TenantUserResponseData
{
    /**
     * @param  list<string>  $roles
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $email,
        public bool $isActive,
        public bool $isOwner,
        public array $roles,
        public ?string $lastLoginAt,
        public ?string $createdAt,
        public int $activeSessions,
    ) {}

    /**
     * @param  list<string>  $roles  role names across the user's branches
     * @param  string|null  $lastLoginAt  newest `login` audit time
     * @param  int  $activeSessions  devices the user is signed in on
     */
    public static function fromModel(User $user, array $roles, bool $isOwner, ?string $lastLoginAt, int $activeSessions): self
    {
        return new self(
            id: (string) $user->id,
            name: (string) $user->name,
            email: (string) $user->email,
            isActive: (bool) $user->is_active,
            isOwner: $isOwner,
            roles: $roles,
            lastLoginAt: $lastLoginAt !== null ? Carbon::parse($lastLoginAt)->toIso8601String() : null,
            createdAt: $user->created_at?->toIso8601String(),
            activeSessions: $activeSessions,
        );
    }

    /**
     * @param  list<self>  $users
     * @return list<array<string, mixed>>
     */
    public static function collectionToArray(array $users): array
    {
        return array_map(fn (self $u): array => $u->toArray(), $users);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'is_active' => $this->isActive,
            'is_owner' => $this->isOwner,
            'roles' => $this->roles,
            'last_login_at' => $this->lastLoginAt,
            'created_at' => $this->createdAt,
            'active_sessions' => $this->activeSessions,
        ];
    }
}
