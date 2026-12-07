<?php

declare(strict_types=1);

namespace App\Models\Central;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * System health email alert settings and the last known state of each check. One row.
 *
 * @property bool $is_enabled
 * @property list<string>|null $recipient_user_ids
 * @property list<string>|null $extra_emails
 * @property bool $notify_recovery
 * @property int $reminder_hours
 * @property array<string, array{status: string, since: string, alerted_at: string|null}>|null $check_states
 * @property Carbon|null $last_checked_at
 * @property Carbon|null $last_alert_at
 */
#[Fillable(['is_enabled', 'recipient_user_ids', 'extra_emails', 'notify_recovery', 'reminder_hours'])]
class PlatformHealthAlert extends Model implements AuditableContract
{
    use Auditable;
    use CentralConnection;

    protected $table = 'platform_health_alerts';

    /** @var list<string> */
    protected array $auditExclude = ['check_states', 'last_checked_at', 'last_alert_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'recipient_user_ids' => 'array',
            'extra_emails' => 'array',
            'notify_recovery' => 'boolean',
            'reminder_hours' => 'integer',
            'check_states' => 'array',
            'last_checked_at' => 'datetime',
            'last_alert_at' => 'datetime',
        ];
    }

    public static function singleton(): self
    {
        /** @var self */
        return static::query()->firstOrCreate([], ['is_enabled' => false, 'notify_recovery' => true, 'reminder_hours' => 6]);
    }
}
