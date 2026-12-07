<?php

declare(strict_types=1);

namespace App\Models\Central;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * A message from central shown inside tenants as a banner and in the "What's new" list.
 *
 * @property int $id
 * @property string|null $title_en
 * @property string|null $title_ar
 * @property string|null $body_en
 * @property string|null $body_ar
 * @property string $type info | success | warning | critical
 * @property string $audience all | plans | selected
 * @property list<int>|null $plan_ids
 * @property list<string>|null $tenant_ids
 * @property string $user_scope everyone | admins
 * @property string|null $link_url
 * @property string|null $link_label_en
 * @property string|null $link_label_ar
 * @property bool $is_dismissible
 * @property bool $is_published
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property bool $send_email
 * @property Carbon|null $emailed_at
 * @property int $email_sent_count
 * @property int $email_failed_count
 * @property string|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'title_en', 'title_ar', 'body_en', 'body_ar', 'type', 'audience', 'plan_ids', 'tenant_ids', 'user_scope',
    'link_url', 'link_label_en', 'link_label_ar', 'is_dismissible', 'is_published', 'starts_at', 'ends_at',
    'send_email', 'created_by',
])]
class Announcement extends Model implements AuditableContract
{
    use Auditable;
    use CentralConnection;

    public const TYPES = ['info', 'success', 'warning', 'critical'];

    public const AUDIENCE_ALL = 'all';

    public const AUDIENCE_PLANS = 'plans';

    public const AUDIENCE_SELECTED = 'selected';

    public const AUDIENCES = [self::AUDIENCE_ALL, self::AUDIENCE_PLANS, self::AUDIENCE_SELECTED];

    public const SCOPE_EVERYONE = 'everyone';

    public const SCOPE_ADMINS = 'admins';

    public const SCOPES = [self::SCOPE_EVERYONE, self::SCOPE_ADMINS];

    /** @var list<string> */
    protected array $auditExclude = ['emailed_at', 'email_sent_count', 'email_failed_count'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'plan_ids' => 'array',
            'tenant_ids' => 'array',
            'is_dismissible' => 'boolean',
            'is_published' => 'boolean',
            'send_email' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'emailed_at' => 'datetime',
            'email_sent_count' => 'integer',
            'email_failed_count' => 'integer',
        ];
    }

    /**
     * @return HasMany<AnnouncementRead, $this>
     */
    public function reads(): HasMany
    {
        return $this->hasMany(AnnouncementRead::class);
    }

    /** draft | scheduled | live | ended */
    public function status(?Carbon $now = null): string
    {
        $now ??= Carbon::now();
        if (! $this->is_published) {
            return 'draft';
        }
        if ($this->ends_at !== null && $this->ends_at->lte($now)) {
            return 'ended';
        }

        return $this->starts_at !== null && $this->starts_at->gt($now) ? 'scheduled' : 'live';
    }

    /** Does this announcement target the tenant (by id and plan)? */
    public function targetsTenant(string $tenantId, ?int $planId): bool
    {
        return match ($this->audience) {
            self::AUDIENCE_SELECTED => in_array($tenantId, array_map('strval', $this->tenant_ids ?? []), true),
            self::AUDIENCE_PLANS => $planId !== null && in_array($planId, array_map('intval', $this->plan_ids ?? []), true),
            default => true,
        };
    }
}
