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
 * Maintenance window for tenants, set from central. One row.
 *
 * @property bool $is_enabled
 * @property string $applies_to all | selected
 * @property list<string>|null $tenant_ids
 * @property string|null $message_en
 * @property string|null $message_ar
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 */
#[Fillable(['is_enabled', 'applies_to', 'tenant_ids', 'message_en', 'message_ar', 'starts_at', 'ends_at'])]
class PlatformMaintenance extends Model implements AuditableContract
{
    use Auditable;
    use CentralConnection;

    public const APPLIES_ALL = 'all';

    public const APPLIES_SELECTED = 'selected';

    protected $table = 'platform_maintenance';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'tenant_ids' => 'array',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public static function singleton(): self
    {
        /** @var self */
        return static::query()->firstOrCreate([], ['is_enabled' => false, 'applies_to' => self::APPLIES_ALL]);
    }
}
