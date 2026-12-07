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
 * Sends one batch (at most AnnouncementService::EMAIL_BATCH_SIZE) of an announcement's emails.
 * Not retried: failures are counted per address, and a retry would email the others twice.
 */
class SendAnnouncementEmailBatchJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 80;

    /**
     * @param  list<string>  $emails
     */
    public function __construct(
        public readonly int $announcementId,
        public readonly string $host,
        public readonly string $locale,
        public readonly array $emails,
    ) {}

    public function handle(AnnouncementService $announcements): void
    {
        $announcement = Announcement::query()->find($this->announcementId);
        if ($announcement === null || ! $announcement->is_published) {
            return;
        }

        $announcements->sendEmailBatch($announcement, $this->host, $this->locale, $this->emails);
    }
}
