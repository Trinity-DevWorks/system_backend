<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Central\Announcement;
use App\Services\Central\AnnouncementService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Emails a central announcement to the users it targets (once, when it goes live): queues one
 * {@see SendAnnouncementTenantEmailsJob} per target tenant, which queues small batches.
 * Not retried: a second run would email people twice.
 */
class SendAnnouncementEmailsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 80;

    public function __construct(public readonly int $announcementId) {}

    public function handle(AnnouncementService $announcements): void
    {
        $announcement = Announcement::query()->find($this->announcementId);
        if ($announcement === null || ! $announcement->is_published) {
            return;
        }

        $announcements->fanOutEmails($announcement);
    }
}
