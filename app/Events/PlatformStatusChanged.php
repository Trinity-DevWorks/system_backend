<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * "Something platform-wide changed": maintenance and / or announcements. Sent on the public
 * `platform` channel to every open tenant app, which then re-fetches its own status. The event
 * carries no content (what a tenant sees depends on the tenant and the user), so a public channel
 * is safe. Sent right away, not queued, so a stuck queue never delays a maintenance notice.
 */
class PlatformStatusChanged implements ShouldBroadcastNow
{
    use Dispatchable;

    public const CHANNEL = 'platform';

    public const SCOPE_MAINTENANCE = 'maintenance';

    public const SCOPE_ANNOUNCEMENTS = 'announcements';

    /**
     * @param  list<string>  $scopes
     */
    public function __construct(public readonly array $scopes) {}

    public function broadcastOn(): Channel
    {
        return new Channel(self::CHANNEL);
    }

    public function broadcastAs(): string
    {
        return 'status.changed';
    }

    /**
     * @return array{scopes: list<string>, at: int}
     */
    public function broadcastWith(): array
    {
        return ['scopes' => $this->scopes, 'at' => time()];
    }
}
