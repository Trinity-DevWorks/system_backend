<?php

declare(strict_types=1);

namespace App\Models\Central;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * One tenant user's state for one announcement.
 *
 * @property int $announcement_id
 * @property string $tenant_id
 * @property string $user_id
 * @property Carbon|null $seen_at
 * @property Carbon|null $read_at
 * @property Carbon|null $dismissed_at
 */
#[Fillable(['announcement_id', 'tenant_id', 'user_id', 'seen_at', 'read_at', 'dismissed_at'])]
class AnnouncementRead extends Model
{
    use CentralConnection;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'seen_at' => 'datetime',
            'read_at' => 'datetime',
            'dismissed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Announcement, $this>
     */
    public function announcement(): BelongsTo
    {
        return $this->belongsTo(Announcement::class);
    }
}
