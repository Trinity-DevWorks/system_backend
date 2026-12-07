<?php

declare(strict_types=1);

namespace App\Services\Central;

use App\Events\PlatformStatusChanged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Tells open tenant apps (over Reverb) that maintenance or announcements changed, so they stop
 * polling for it. Two triggers:
 *  - a central save (maintenance settings, an announcement) → {@see changed()};
 *  - time passing (a maintenance window or an announcement starts / ends) → {@see tick()}, every
 *    minute from the scheduler, which compares a fingerprint of what tenants see now with the last one.
 *
 * Broadcasting is best effort: if Reverb is down the save still succeeds, and the apps' fallback
 * polling (only active while their socket is disconnected) catches up.
 */
final class PlatformStatusBroadcaster
{
    private const FINGERPRINT_KEY = 'platform.status.fingerprint';

    public function __construct(
        private readonly PlatformMaintenanceService $maintenance,
        private readonly AnnouncementService $announcements,
    ) {}

    /**
     * @param  list<string>  $scopes
     */
    public function changed(array $scopes): void
    {
        // Remember the new state so the next tick does not announce the same change again.
        Cache::forever(self::FINGERPRINT_KEY, $this->fingerprint());
        $this->send($scopes);
    }

    /**
     * Scheduler (every minute): announce changes that come from time passing.
     *
     * @return list<string> scopes that changed
     */
    public function tick(): array
    {
        $now = $this->fingerprint();
        $before = Cache::get(self::FINGERPRINT_KEY);
        Cache::forever(self::FINGERPRINT_KEY, $now);

        if (! is_array($before)) {
            return [];
        }

        $scopes = [];
        foreach ([PlatformStatusChanged::SCOPE_MAINTENANCE, PlatformStatusChanged::SCOPE_ANNOUNCEMENTS] as $scope) {
            if (($before[$scope] ?? null) !== $now[$scope]) {
                $scopes[] = $scope;
            }
        }
        if ($scopes !== []) {
            $this->send($scopes);
        }

        return $scopes;
    }

    /**
     * What tenants see right now, in short: the maintenance state and the live announcements.
     *
     * @return array{maintenance: string, announcements: string}
     */
    private function fingerprint(): array
    {
        $m = $this->maintenance->get();
        $payload = $this->maintenance->payload($m);

        return [
            PlatformStatusChanged::SCOPE_MAINTENANCE => sha1(json_encode([
                $payload['state'], $payload['applies_to'], $payload['tenant_ids'], $payload['starts_at'], $payload['ends_at'],
                $payload['message_en'], $payload['message_ar'],
            ]) ?: ''),
            PlatformStatusChanged::SCOPE_ANNOUNCEMENTS => sha1(implode(',', $this->announcements->liveFingerprint())),
        ];
    }

    /**
     * @param  list<string>  $scopes
     */
    private function send(array $scopes): void
    {
        try {
            broadcast(new PlatformStatusChanged($scopes));
        } catch (\Throwable $e) {
            Log::warning('Platform status broadcast failed (apps will catch up by polling).', ['error' => $e->getMessage()]);
        }
    }
}
