<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Purchasing\DTOs;

use App\Modules\Inventory\Item\Models\Item;
use App\Modules\Inventory\Purchasing\Models\PurchaseOrderLine;
use Illuminate\Support\Collection;

readonly class PurchaseOrderLineResponseData
{
    public static function fromModel(PurchaseOrderLine $line, ?string $orderExchangeRate = null): array
    {
        $line->loadMissing([
            'item:id,item_code,name,is_active,allow_purchase,track_inventory,track_lots,track_serials,vat_group_id',
            'item.vatGroup:id,percentage',
            'itemUom:id,uom_id,conversion_factor',
            'itemUom.uom:id,code,name',
        ]);

        $orderedQty = (string) $line->quantity;
        $receivedQty = (string) $line->received_quantity;
        $openQty = bcsub($orderedQty, $receivedQty, 6);
        if (bccomp($openQty, '0', 6) < 0) {
            $openQty = '0.000000';
        }

        return [
            'id' => $line->id,
            'purchase_order_id' => $line->purchase_order_id,
            'item_id' => $line->item_id,
            'quantity' => $orderedQty,
            'base_quantity' => (string) $line->base_quantity,
            'received_quantity' => $receivedQty,
            'received_base_quantity' => (string) $line->received_base_quantity,
            'open_quantity' => $openQty,
            'item_uom_id' => $line->item_uom_id,
            'unit_price' => $line->unit_price !== null ? (string) $line->unit_price : null,
            'discount_percent' => (string) $line->discount_percent,
            'discount_amount' => (string) $line->discount_amount,
            'tax_rate' => (string) $line->tax_rate,
            'line_subtotal' => (string) $line->line_subtotal,
            'tax_amount' => (string) $line->tax_amount,
            'line_total' => $line->unit_price !== null ? (string) $line->line_total : null,
            // Default goods receipt cost (net, converted to the primary currency at the order rate).
            'primary_unit_cost' => $line->primaryUnitCost($orderExchangeRate),
            'notes' => $line->notes,
            'item' => self::itemBrief($line->item),
            'item_uom' => $line->itemUom ? [
                'id' => $line->itemUom->id,
                'conversion_factor' => (string) $line->itemUom->conversion_factor,
                'uom' => $line->itemUom->uom ? [
                    'id' => $line->itemUom->uom->id,
                    'code' => $line->itemUom->uom->code,
                    'name' => $line->itemUom->uom->name,
                ] : null,
            ] : null,
            'created_at' => (string) $line->created_at,
            'updated_at' => (string) $line->updated_at,
        ];
    }

    /**
     * @param  Collection<int, PurchaseOrderLine>  $lines
     * @return array<int, array<string, mixed>>
     */
    public static function collectionToArray(Collection $lines, ?string $orderExchangeRate = null): array
    {
        return $lines
            ->map(fn (PurchaseOrderLine $line): array => self::fromModel($line, $orderExchangeRate))
            ->values()
            ->all();
    }

    /**
     * @return array{id:string,item_code:?string,name:string,is_active:bool,allow_purchase:bool,track_inventory:bool,track_lots:bool,track_serials:bool}|null
     */
    private static function itemBrief(?Item $item): ?array
    {
        if (! $item) {
            return null;
        }

        return [
            'id' => $item->id,
            'item_code' => $item->item_code,
            'name' => $item->name,
            'is_active' => (bool) $item->is_active,
            'allow_purchase' => (bool) $item->allow_purchase,
            'track_inventory' => (bool) $item->track_inventory,
            'track_lots' => (bool) $item->track_lots,
            'track_serials' => (bool) $item->track_serials,
            'vat_percentage' => $item->vatGroup !== null ? (string) $item->vatGroup->percentage : null,
        ];
    }
}
