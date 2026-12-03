<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

class Module extends Model
{
    use CentralConnection;

    protected $fillable = [
        'code',
        'name',
        'description',
        'is_core',
        'sort_order',
        'monthly_price',
        'yearly_price',
        'currency',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_core' => 'boolean',
            'sort_order' => 'integer',
            'monthly_price' => 'decimal:2',
            'yearly_price' => 'decimal:2',
        ];
    }

    /** Price for one billing period (`monthly` / `yearly`). */
    public function priceFor(string $billingCycle): string
    {
        return (string) ($billingCycle === 'yearly' ? $this->yearly_price : $this->monthly_price);
    }

    public function tenants(): BelongsToMany
    {
        return $this->belongsToMany(
            Tenant::class,
            'tenant_modules',
            'module_code',
            'tenant_id',
            'code',
            'id'
        )->withTimestamps();
    }
}
