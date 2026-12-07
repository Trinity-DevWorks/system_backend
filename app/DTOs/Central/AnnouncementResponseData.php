<?php

declare(strict_types=1);

namespace App\DTOs\Central;

use App\Models\Central\Announcement;

readonly class AnnouncementResponseData
{
    /**
     * @param  list<int>  $planIds
     * @param  list<string>  $tenantIds
     */
    public function __construct(
        public int $id,
        public ?string $titleEn,
        public ?string $titleAr,
        public ?string $bodyEn,
        public ?string $bodyAr,
        public string $type,
        public string $audience,
        public array $planIds,
        public array $tenantIds,
        public string $userScope,
        public ?string $linkUrl,
        public ?string $linkLabelEn,
        public ?string $linkLabelAr,
        public bool $isDismissible,
        public bool $isPublished,
        public ?string $startsAt,
        public ?string $endsAt,
        public string $status,
        public bool $sendEmail,
        public ?string $emailedAt,
        public int $emailSentCount,
        public int $emailFailedCount,
        public int $seenCount,
        public int $readCount,
        public int $dismissedCount,
        public ?string $createdAt,
        public ?string $updatedAt,
    ) {}

    public static function fromModel(Announcement $a): self
    {
        return new self(
            id: (int) $a->id,
            titleEn: $a->title_en,
            titleAr: $a->title_ar,
            bodyEn: $a->body_en,
            bodyAr: $a->body_ar,
            type: $a->type,
            audience: $a->audience,
            planIds: array_values(array_map('intval', $a->plan_ids ?? [])),
            tenantIds: array_values(array_map('strval', $a->tenant_ids ?? [])),
            userScope: $a->user_scope,
            linkUrl: $a->link_url,
            linkLabelEn: $a->link_label_en,
            linkLabelAr: $a->link_label_ar,
            isDismissible: $a->is_dismissible,
            isPublished: $a->is_published,
            startsAt: $a->starts_at?->toIso8601String(),
            endsAt: $a->ends_at?->toIso8601String(),
            status: $a->status(),
            sendEmail: $a->send_email,
            emailedAt: $a->emailed_at?->toIso8601String(),
            emailSentCount: $a->email_sent_count,
            emailFailedCount: $a->email_failed_count,
            seenCount: (int) ($a->getAttribute('seen_count') ?? 0),
            readCount: (int) ($a->getAttribute('read_count') ?? 0),
            dismissedCount: (int) ($a->getAttribute('dismissed_count') ?? 0),
            createdAt: $a->created_at?->toIso8601String(),
            updatedAt: $a->updated_at?->toIso8601String(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'title_en' => $this->titleEn,
            'title_ar' => $this->titleAr,
            'body_en' => $this->bodyEn,
            'body_ar' => $this->bodyAr,
            'type' => $this->type,
            'audience' => $this->audience,
            'plan_ids' => $this->planIds,
            'tenant_ids' => $this->tenantIds,
            'user_scope' => $this->userScope,
            'link_url' => $this->linkUrl,
            'link_label_en' => $this->linkLabelEn,
            'link_label_ar' => $this->linkLabelAr,
            'is_dismissible' => $this->isDismissible,
            'is_published' => $this->isPublished,
            'starts_at' => $this->startsAt,
            'ends_at' => $this->endsAt,
            'status' => $this->status,
            'send_email' => $this->sendEmail,
            'emailed_at' => $this->emailedAt,
            'email_sent_count' => $this->emailSentCount,
            'email_failed_count' => $this->emailFailedCount,
            'seen_count' => $this->seenCount,
            'read_count' => $this->readCount,
            'dismissed_count' => $this->dismissedCount,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
        ];
    }
}
