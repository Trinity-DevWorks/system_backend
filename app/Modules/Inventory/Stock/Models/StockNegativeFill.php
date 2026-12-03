<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Stock\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['outbound_movement_id', 'inbound_movement_id', 'quantity', 'unit_cost', 'correction', 'is_released'])]
class StockNegativeFill extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:6',
            'unit_cost' => 'decimal:6',
            'correction' => 'decimal:4',
            'is_released' => 'boolean',
        ];
    }
}
