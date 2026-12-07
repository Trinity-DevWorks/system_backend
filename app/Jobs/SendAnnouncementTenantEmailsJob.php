<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Central\Announcement;
use App\Models\Tenant;
use App\Services\Central\AnnouncementService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * One tenant's part of an announcement email: finds the recipients and queues batches.
 * Safe to retry (it only queues; nothing is sent here).
 */
class SendAnnouncementTenantEmailsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public int $timeout = 80;

    public function __construct(public readonly int $announcementId, public readonly string $tenantId) {}

    public function handle(AnnouncementService $announcements): void
    {
        $announcement = Announcement::query()->find($this->announcementId);
        $tenant = Tenant::query()->find($this->tenantId);
        if ($announcement === null || $tenant === null || ! $announcement->is_published) {
            return;
        }

        $announcements->queueTenantEmails($announcement, $tenant);
    }
}
