<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Support\UserAgentInfo;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * One signed-in device (a Sanctum token) on the Active sessions list. Same shape on central and tenant.
 */
readonly class UserSessionResponseData
{
    public function __construct(
        public int $id,
        public ?string $browser,
        public ?string $os,
        public string $device,
        public ?string $ipAddress,
        public ?string $signedInAt,
        public ?string $lastActiveAt,
        public ?string $expiresAt,
        public bool $isCurrent,
    ) {}

    public static function fromModel(PersonalAccessToken $token, ?int $currentTokenId): self
    {
        $agent = UserAgentInfo::parse($token->getAttribute('user_agent'));
        $ip = $token->getAttribute('ip_address');

        return new self(
            id: (int) $token->id,
            browser: $agent['browser'],
            os: $agent['os'],
            device: $agent['device'],
            ipAddress: is_string($ip) ? $ip : null,
            signedInAt: $token->created_at?->toIso8601String(),
            // A token that was never used after sign-in was last active when it was created.
            lastActiveAt: ($token->last_used_at ?? $token->created_at)?->toIso8601String(),
            expiresAt: $token->expires_at?->toIso8601String(),
            isCurrent: $currentTokenId !== null && (int) $token->id === $currentTokenId,
        );
    }

    /**
     * @param  list<self>  $sessions
     * @return list<array<string, mixed>>
     */
    public static function collectionToArray(array $sessions): array
    {
        return array_map(fn (self $s): array => $s->toArray(), $sessions);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'browser' => $this->browser,
            'os' => $this->os,
            'device' => $this->device,
            'ip_address' => $this->ipAddress,
            'signed_in_at' => $this->signedInAt,
            'last_active_at' => $this->lastActiveAt,
            'expires_at' => $this->expiresAt,
            'is_current' => $this->isCurrent,
        ];
    }
}
