<?php

declare(strict_types=1);

namespace App\Services\Central;

use App\Events\PlatformStatusChanged;
use App\Jobs\SendAnnouncementEmailBatchJob;
use App\Jobs\SendAnnouncementEmailsJob;
use App\Jobs\SendAnnouncementTenantEmailsJob;
use App\Models\Central\Announcement;
use App\Models\Central\AnnouncementRead;
use App\Models\Tenant;
use App\Models\User;
use App\Support\FrontendUrl;
use App\Support\ListPagination;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;

/**
 * Central announcements: managed from central, read by tenant users (banner + "What's new" list).
 *
 * The tenant side runs on every page load, so the published announcements are cached under one
 * global key and cleared whenever central saves one. Per-user state (seen / read / closed) lives in
 * the central `announcement_reads` table.
 */
final class AnnouncementService
{
    private const CACHE_KEY = 'central.announcements.published';

    private const CACHE_SECONDS = 300;

    /** The "What's new" list shows announcements that started in the last N days. */
    public const FEED_DAYS = 180;

    /** At most this many entries in the "What's new" list. */
    public const FEED_LIMIT = 50;

    private const ADMIN_ROLES = ['Owner', 'Admin'];

    public function __construct(
        private readonly PlatformEmailService $platformEmail,
    ) {}

    // ---------------------------------------------------------------- central

    /**
     * @return LengthAwarePaginator<int, Announcement>
     */
    public function paginate(?string $search, ?string $status, int $perPage): LengthAwarePaginator
    {
        $now = Carbon::now();
        $query = Announcement::query()
            ->withCount([
                'reads as seen_count' => fn ($q) => $q->whereNotNull('seen_at'),
                'reads as read_count' => fn ($q) => $q->whereNotNull('read_at'),
                'reads as dismissed_count' => fn ($q) => $q->whereNotNull('dismissed_at'),
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id');
        ListPagination::applySearch($query, $search, ['title_en', 'title_ar', 'body_en', 'body_ar']);

        match ($status) {
            'draft' => $query->where('is_published', false),
            'scheduled' => $query->where('is_published', true)->where('starts_at', '>', $now),
            'live' => $query->where('is_published', true)
                ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $now)),
            'ended' => $query->where('is_published', true)->where('ends_at', '<=', $now),
            default => null,
        };

        return $query->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $data  validated StoreAnnouncementRequest
     */
    public function create(array $data, ?string $createdBy): Announcement
    {
        $announcement = Announcement::query()->create([...$this->attributes($data), 'created_by' => $createdBy]);
        $this->saved();

        // Reload for the database defaults (email counters) and the claimed `emailed_at`.
        return $this->withCounts($announcement->refresh());
    }

    /**
     * @param  array<string, mixed>  $data  validated StoreAnnouncementRequest
     */
    public function update(Announcement $announcement, array $data): Announcement
    {
        $announcement->update($this->attributes($data));
        $this->saved();

        return $this->withCounts($announcement->refresh());
    }

    public function setPublished(Announcement $announcement, bool $published): Announcement
    {
        $announcement->update(['is_published' => $published]);
        $this->saved();

        return $this->withCounts($announcement->refresh());
    }

    public function delete(Announcement $announcement): void
    {
        $announcement->delete();
        Cache::forget(self::CACHE_KEY);
        $this->notifyTenants();
    }

    public function withCounts(Announcement $announcement): Announcement
    {
        return $announcement->loadCount([
            'reads as seen_count' => fn ($q) => $q->whereNotNull('seen_at'),
            'reads as read_count' => fn ($q) => $q->whereNotNull('read_at'),
            'reads as dismissed_count' => fn ($q) => $q->whereNotNull('dismissed_at'),
        ]);
    }

    /**
     * Who saw / read / closed it, in total and per tenant.
     *
     * @return array<string, mixed>
     */
    public function stats(Announcement $announcement): array
    {
        $rows = AnnouncementRead::query()
            ->where('announcement_id', $announcement->id)
            ->groupBy('tenant_id')
            ->selectRaw('tenant_id, count(seen_at) as seen, count(read_at) as read, count(dismissed_at) as dismissed')
            ->orderByRaw('count(seen_at) desc')
            ->get();

        $names = Tenant::query()->whereIn('id', $rows->pluck('tenant_id'))->get()
            ->mapWithKeys(fn (Tenant $t): array => [(string) $t->id => (string) ($t->getAttribute('name') ?? $t->id)]);

        $tenants = $rows->map(fn ($r): array => [
            'tenant_id' => (string) $r->tenant_id,
            'tenant_name' => $names->get((string) $r->tenant_id, (string) $r->tenant_id),
            'seen' => (int) $r->seen,
            'read' => (int) $r->read,
            'dismissed' => (int) $r->dismissed,
        ])->values()->all();

        return [
            'seen' => array_sum(array_column($tenants, 'seen')),
            'read' => array_sum(array_column($tenants, 'read')),
            'dismissed' => array_sum(array_column($tenants, 'dismissed')),
            'target_tenants' => $this->targetTenants($announcement)->count(),
            'email' => [
                'enabled' => $announcement->send_email,
                'emailed_at' => $announcement->emailed_at?->toIso8601String(),
                'sent' => $announcement->email_sent_count,
                'failed' => $announcement->email_failed_count,
            ],
            'tenants' => $tenants,
        ];
    }

    /**
     * Active tenants the announcement is meant for.
     *
     * @return LazyCollection<int, Tenant>
     */
    public function targetTenants(Announcement $announcement): LazyCollection
    {
        return Tenant::query()
            ->where('status', 'active')
            ->when($announcement->audience === Announcement::AUDIENCE_SELECTED, fn ($q) => $q->whereIn('id', array_map('strval', $announcement->tenant_ids ?? [])))
            ->when($announcement->audience === Announcement::AUDIENCE_PLANS, fn ($q) => $q->whereIn('plan_id', array_map('intval', $announcement->plan_ids ?? [])))
            ->cursor();
    }

    /**
     * Queues the email copy of every announcement that is live and not emailed yet. Called after a
     * save and every minute by the scheduler (for announcements that start later).
     */
    public function dispatchDueEmails(): int
    {
        $now = Carbon::now();
        $due = Announcement::query()
            ->where('is_published', true)
            ->where('send_email', true)
            ->whereNull('emailed_at')
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $now))
            ->pluck('id');

        $count = 0;
        foreach ($due as $id) {
            // Claim it first so two schedulers / saves never send twice.
            $claimed = Announcement::query()->whereKey($id)->whereNull('emailed_at')->update(['emailed_at' => $now]);
            if ($claimed === 1) {
                SendAnnouncementEmailsJob::dispatch((int) $id);
                $count++;
            }
        }

        return $count;
    }

    /** Emails per queued batch: each send opens its own SMTP connection (1–3 s), so 10 stay well within the 80 s job timeout. */
    public const EMAIL_BATCH_SIZE = 10;

    /**
     * Step 1 of the email copy (queued job): one job per target tenant, so tenants are emailed in
     * parallel and one slow tenant does not hold up the rest. Counters start from zero.
     */
    public function fanOutEmails(Announcement $announcement): int
    {
        $announcement->forceFill(['email_sent_count' => 0, 'email_failed_count' => 0])->saveQuietly();

        $count = 0;
        foreach ($this->targetTenants($announcement) as $tenant) {
            SendAnnouncementTenantEmailsJob::dispatch((int) $announcement->id, (string) $tenant->id);
            $count++;
        }

        return $count;
    }

    /**
     * Step 2 (per tenant): the tenant's recipients, split into batches of {@see EMAIL_BATCH_SIZE}.
     */
    public function queueTenantEmails(Announcement $announcement, Tenant $tenant): int
    {
        $host = (string) ($tenant->domains()->value('domain') ?? '');
        [$locale, $emails] = $tenant->run(fn (): array => [
            User::passwordResetLocale(),
            $this->recipients($announcement)->pluck('email')->map(fn ($e): string => (string) $e)->filter()->unique()->values()->all(),
        ]);

        $batches = array_chunk($emails, self::EMAIL_BATCH_SIZE);
        foreach ($batches as $batch) {
            SendAnnouncementEmailBatchJob::dispatch((int) $announcement->id, $host, (string) $locale, $batch);
        }

        return count($emails);
    }

    /**
     * Step 3 (per batch): sends and adds to the announcement's counters (atomic, batches run in parallel).
     *
     * @param  list<string>  $emails
     */
    public function sendEmailBatch(Announcement $announcement, string $host, string $locale, array $emails): void
    {
        $sent = 0;
        $failed = 0;
        foreach ($emails as $email) {
            $ok = $this->platformEmail->sendAnnouncement(
                to: $email,
                title: $this->localized($announcement, 'title', $locale),
                body: $this->localized($announcement, 'body', $locale),
                linkText: $this->localized($announcement, 'link_label', $locale),
                linkUrl: $this->absoluteLink($announcement->link_url, $host),
                locale: $locale,
            );
            $ok ? $sent++ : $failed++;
        }

        Announcement::query()->whereKey($announcement->id)->update([
            'email_sent_count' => DB::raw('email_sent_count + '.$sent),
            'email_failed_count' => DB::raw('email_failed_count + '.$failed),
        ]);
    }

    /**
     * Read rows of announcements that left the "What's new" list long ago (older than the audit
     * retention): they are no longer shown and only kept stats. Deleted in chunks (announcements:prune).
     */
    public function pruneReads(?int $days = null): int
    {
        $days ??= max(self::FEED_DAYS, (int) config('audit.retention_days', 730));
        $cutoff = Carbon::now()->subDays($days);

        $old = Announcement::query()
            ->where(fn ($q) => $q->where('ends_at', '<', $cutoff)
                ->orWhere(fn ($q) => $q->whereNull('ends_at')->whereRaw('coalesce(starts_at, created_at) < ?', [$cutoff])))
            ->pluck('id');

        $total = 0;
        foreach ($old->chunk(100) as $ids) {
            do {
                $rowIds = AnnouncementRead::query()->whereIn('announcement_id', $ids)->limit(5000)->pluck('id');
                $deleted = $rowIds->isEmpty() ? 0 : AnnouncementRead::query()->whereIn('id', $rowIds)->delete();
                $total += $deleted;
            } while ($deleted === 5000);
        }

        return $total;
    }

    // ---------------------------------------------------------------- tenant

    /**
     * The "What's new" list for the signed-in tenant user (newest first), with their own state.
     * The banner shows the ones that are live and not closed.
     *
     * @return array{items: list<array<string, mixed>>, unread: int}
     */
    public function feedForUser(Tenant $tenant, string $userId): array
    {
        $now = Carbon::now();
        $visible = $this->visibleFor($tenant, $userId, $now);
        if ($visible->isEmpty()) {
            return ['items' => [], 'unread' => 0];
        }

        $state = AnnouncementRead::query()
            ->where('tenant_id', (string) $tenant->id)
            ->where('user_id', $userId)
            ->whereIn('announcement_id', $visible->pluck('id'))
            ->get()
            ->keyBy('announcement_id');

        $items = $visible->map(function (Announcement $a) use ($state, $now): array {
            /** @var AnnouncementRead|null $row */
            $row = $state->get($a->id);

            return [
                'id' => $a->id,
                'type' => $a->type,
                'title_en' => $a->title_en,
                'title_ar' => $a->title_ar,
                'body_en' => $a->body_en,
                'body_ar' => $a->body_ar,
                'link_url' => $a->link_url,
                'link_label_en' => $a->link_label_en,
                'link_label_ar' => $a->link_label_ar,
                'is_dismissible' => $a->is_dismissible,
                'starts_at' => ($a->starts_at ?? $a->created_at)?->toIso8601String(),
                'ends_at' => $a->ends_at?->toIso8601String(),
                'is_live' => $a->status($now) === 'live',
                'seen' => $row?->seen_at !== null,
                'read' => $row?->read_at !== null,
                'dismissed' => $row?->dismissed_at !== null,
            ];
        })->values()->all();

        return [
            'items' => $items,
            'unread' => count(array_filter($items, fn (array $i): bool => ! $i['read'])),
        ];
    }

    /**
     * Records seen / read / dismissed for announcements this user can see. Others are ignored.
     *
     * @param  list<int>  $ids
     */
    public function mark(Tenant $tenant, string $userId, array $ids, string $what): void
    {
        $column = match ($what) {
            'seen' => 'seen_at',
            'read' => 'read_at',
            'dismissed' => 'dismissed_at',
        };

        $visible = $this->visibleFor($tenant, $userId, Carbon::now())->keyBy('id');
        $ids = array_values(array_filter(array_unique(array_map('intval', $ids)), function (int $id) use ($visible, $what): bool {
            $a = $visible->get($id);

            // A banner that cannot be closed stays open.
            return $a instanceof Announcement && ($what !== 'dismissed' || $a->is_dismissible);
        }));
        if ($ids === []) {
            return;
        }

        $now = Carbon::now();
        $values = [$column => $now];
        // Reading or closing it also means it was seen.
        if ($column !== 'seen_at') {
            $values['seen_at'] = $now;
        }

        DB::connection((new AnnouncementRead)->getConnectionName())->transaction(function () use ($ids, $tenant, $userId, $values): void {
            foreach ($ids as $id) {
                $row = AnnouncementRead::query()->firstOrNew([
                    'announcement_id' => $id,
                    'tenant_id' => (string) $tenant->id,
                    'user_id' => $userId,
                ]);
                // Keep the first time.
                foreach ($values as $col => $value) {
                    if ($row->getAttribute($col) === null) {
                        $row->setAttribute($col, $value);
                    }
                }
                if ($row->isDirty() || ! $row->exists) {
                    $row->save();
                }
            }
        });
    }

    // ---------------------------------------------------------------- internals

    /**
     * Published announcements that already started and fit this tenant and user, newest first.
     *
     * @return Collection<int, Announcement>
     */
    private function visibleFor(Tenant $tenant, string $userId, Carbon $now): Collection
    {
        $planId = $tenant->plan_id !== null ? (int) $tenant->plan_id : null;
        $candidates = $this->published()
            ->filter(fn (Announcement $a): bool => ($a->starts_at === null || $a->starts_at->lte($now))
                && $a->targetsTenant((string) $tenant->id, $planId))
            ->values();

        if ($candidates->contains(fn (Announcement $a): bool => $a->user_scope === Announcement::SCOPE_ADMINS)
            && ! $this->isTenantAdmin($userId)) {
            $candidates = $candidates->reject(fn (Announcement $a): bool => $a->user_scope === Announcement::SCOPE_ADMINS)->values();
        }

        return $candidates->take(self::FEED_LIMIT);
    }

    /**
     * Published announcements started within the feed window (or starting later), from cache.
     *
     * @return Collection<int, Announcement>
     */
    private function published(): Collection
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, function (): array {
            $since = Carbon::now()->subDays(self::FEED_DAYS);

            return Announcement::query()
                ->where('is_published', true)
                ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '>=', $since)->orWhere('created_at', '>=', $since))
                ->orderByRaw('coalesce(starts_at, created_at) desc')
                ->orderByDesc('id')
                ->limit(200)
                ->get()
                ->map(fn (Announcement $a): array => $a->getAttributes())
                ->all();
        });

        $model = new Announcement;

        return collect($rows)->map(fn (array $attributes): Announcement => $model->newFromBuilder($attributes));
    }

    /** Owner or Admin role on any branch of the current tenant. */
    private function isTenantAdmin(string $userId): bool
    {
        return DB::table('branch_user')
            ->join('roles', 'roles.id', '=', 'branch_user.role_id')
            ->where('branch_user.user_id', $userId)
            ->whereIn('roles.name', self::ADMIN_ROLES)
            ->exists();
    }

    /**
     * Active users of the current tenant who should get the email.
     *
     * @return Collection<int, User>
     */
    private function recipients(Announcement $announcement): Collection
    {
        return User::query()
            ->where('is_active', true)
            ->whereNotNull('email')
            ->when($announcement->user_scope === Announcement::SCOPE_ADMINS, fn ($q) => $q->whereIn(
                'id',
                DB::table('branch_user')
                    ->join('roles', 'roles.id', '=', 'branch_user.role_id')
                    ->whereIn('roles.name', self::ADMIN_ROLES)
                    ->select('branch_user.user_id'),
            ))
            ->get(['id', 'name', 'email']);
    }

    private function localized(Announcement $a, string $field, string $locale): string
    {
        $primary = $a->getAttribute("{$field}_{$locale}");
        $fallback = $a->getAttribute($field.'_'.($locale === 'ar' ? 'en' : 'ar'));

        return trim((string) ($primary ?: $fallback ?: ''));
    }

    /** Paths ("/sales/invoices") open in the tenant's own app. */
    private function absoluteLink(?string $link, string $host): string
    {
        if ($link === null || $link === '') {
            return $host !== '' ? FrontendUrl::baseForHost($host) : '';
        }
        if (str_starts_with($link, '/')) {
            return $host !== '' ? FrontendUrl::baseForHost($host).$link : '';
        }

        return $link;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        $audience = (string) $data['audience'];

        return [
            'title_en' => $this->clean($data['title_en'] ?? null),
            'title_ar' => $this->clean($data['title_ar'] ?? null),
            'body_en' => $this->clean($data['body_en'] ?? null),
            'body_ar' => $this->clean($data['body_ar'] ?? null),
            'type' => (string) $data['type'],
            'audience' => $audience,
            'plan_ids' => $audience === Announcement::AUDIENCE_PLANS
                ? array_values(array_unique(array_map('intval', $data['plan_ids'] ?? [])))
                : null,
            'tenant_ids' => $audience === Announcement::AUDIENCE_SELECTED
                ? array_values(array_unique(array_map('strval', $data['tenant_ids'] ?? [])))
                : null,
            'user_scope' => (string) ($data['user_scope'] ?? Announcement::SCOPE_EVERYONE),
            'link_url' => $this->clean($data['link_url'] ?? null),
            'link_label_en' => $this->clean($data['link_label_en'] ?? null),
            'link_label_ar' => $this->clean($data['link_label_ar'] ?? null),
            'is_dismissible' => (bool) ($data['is_dismissible'] ?? true),
            'is_published' => (bool) ($data['is_published'] ?? false),
            'starts_at' => $data['starts_at'] ?? null,
            'ends_at' => $data['ends_at'] ?? null,
            'send_email' => (bool) ($data['send_email'] ?? false),
        ];
    }

    private function saved(): void
    {
        Cache::forget(self::CACHE_KEY);
        $this->dispatchDueEmails();
        $this->notifyTenants();
    }

    /** Open tenant apps re-fetch their announcements (Reverb push; resolved lazily to avoid a cycle). */
    private function notifyTenants(): void
    {
        app(PlatformStatusBroadcaster::class)->changed([PlatformStatusChanged::SCOPE_ANNOUNCEMENTS]);
    }

    /**
     * The announcements live right now (`id:updated_at`), for the realtime tick: a change means
     * one started, ended or was edited.
     *
     * @return list<string>
     */
    public function liveFingerprint(): array
    {
        $now = Carbon::now();

        return $this->published()
            ->filter(fn (Announcement $a): bool => $a->status($now) === 'live')
            ->map(fn (Announcement $a): string => $a->id.':'.$a->updated_at?->getTimestamp())
            ->sort()
            ->values()
            ->all();
    }

    private function clean(mixed $value): ?string
    {
        $text = is_string($value) ? trim($value) : '';

        return $text === '' ? null : $text;
    }
}
