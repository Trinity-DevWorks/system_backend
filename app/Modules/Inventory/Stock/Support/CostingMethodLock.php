<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Stock\Support;

use App\Modules\CompanySetting\Models\CompanySetting;
use App\Modules\Inventory\Item\Models\Item;
use App\Modules\Inventory\Stock\Enums\InventoryCostingMethod;
use App\Modules\Inventory\Stock\Models\StockMovement;
use Illuminate\Support\Facades\DB;

/**
 * Stock already posted was valued with its costing method (FIFO layers, average, standard): changing the method
 * afterwards would leave it without the data the new one needs. The method is free until the first movement.
 */
final class CostingMethodLock
{
    /** The company method is used by every item without its own: locked once one of those has moved. */
    public static function company(): bool
    {
        return DB::table('stock_movements as m')
            ->join('items as i', 'i.id', '=', 'm.item_id')
            ->whereNull('i.costing_method')
            ->exists();
    }

    public static function item(Item $item): bool
    {
        return StockMovement::query()->where('item_id', $item->id)->exists();
    }

    public static function assertCompanyCanChange(InventoryCostingMethod $from, InventoryCostingMethod $to): void
    {
        if ($from !== $to && self::company()) {
            abort(422, 'The costing method cannot change after stock has been posted.', [
                'X-Error-Code' => 'COSTING_METHOD_LOCKED',
            ]);
        }
    }

    /** True when the item would be valued another way from now on, and it already has stock movements. */
    public static function blocksItemChange(Item $item, ?string $newMethod): bool
    {
        return self::effective($item->costing_method) !== self::effective($newMethod) && self::item($item);
    }

    private static function effective(?string $method): InventoryCostingMethod
    {
        return InventoryCostingMethod::tryFrom((string) $method) ?? CompanySetting::current()->inventory_costing_method;
    }
}
