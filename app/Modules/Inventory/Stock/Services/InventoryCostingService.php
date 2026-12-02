<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Stock\Services;

use App\Modules\CompanySetting\Models\CompanySetting;
use App\Modules\Inventory\Item\Models\Item;
use App\Modules\Inventory\Item\Models\ItemUom;
use App\Modules\Inventory\Stock\Enums\InventoryCostingMethod;
use App\Modules\Inventory\Stock\Enums\StockMovementType;
use App\Modules\Inventory\Stock\Models\InventoryCostLayer;
use App\Modules\Inventory\Stock\Models\StockBalance;
use App\Modules\Inventory\Stock\Models\StockMovement;
use App\Modules\Inventory\Stock\Models\StockNegativeFill;
use App\Modules\Inventory\Stock\Support\InventoryCostingMath as Math;

class InventoryCostingService
{
    public function methodFor(Item $item): InventoryCostingMethod
    {
        if (is_string($item->costing_method) && $item->costing_method !== '') {
            $itemMethod = InventoryCostingMethod::tryFrom($item->costing_method);
            if ($itemMethod !== null) {
                return $itemMethod;
            }
        }

        return CompanySetting::current()->inventory_costing_method;
    }

    /**
     * Standard catalog cost in base UOM (item UOM marked base, else the item's base_uom_id row).
     */
    public function standardUnitCost(Item $item): ?string
    {
        $query = ItemUom::query()->where('item_id', $item->id);

        $base = (clone $query)->where('is_base', true)->first()
            ?? ($item->base_uom_id !== null
                ? (clone $query)->where('uom_id', $item->base_uom_id)->first()
                : null);

        if ($base === null || $base->cost_price === null) {
            return null;
        }

        $cost = Math::unitCost($base->cost_price);

        return bccomp($cost, '0', Math::MONEY_SCALE) < 0 ? null : $cost;
    }

    /**
     * Apply valuation for a posted movement. Caller must hold the balance row lock.
     * Returns unit_cost and signed value_delta to persist on the movement, then syncs layers + balance value.
     * An inbound that fills negative stock also returns how much it filled and its cost correction.
     * `$exactValue`: the explicit value is kept under every method, even zero (a transfer brings what left its source).
     *
     * @return array{unit_cost: string, value_delta: string, cost_correction: string, negative_fill_quantity: string, below_zero: string}
     */
    public function apply(
        Item $item,
        StockBalance $balance,
        string $quantityDelta,
        ?string $documentUnitCost,
        int $movementId,
        ?string $explicitValue = null,
        bool $exactValue = false,
    ): array {
        $method = $this->methodFor($item);
        $inbound = bccomp($quantityDelta, '0', Math::QTY_SCALE) > 0;
        $qty = Math::absQty($quantityDelta);

        if ($inbound) {
            $unitCost = $this->resolveInboundUnitCost($method, $item, $balance, $documentUnitCost);
            $explicit = $this->normalizeCost($explicitValue);
            $useExplicit = $method !== InventoryCostingMethod::Standard
                && $explicit !== null
                && ($exactValue || bccomp($explicit, '0', Math::MONEY_SCALE) > 0);
            if ($exactValue && $explicit !== null && ! $useExplicit) {
                $valueDelta = Math::money($explicit);
            } elseif ($useExplicit) {
                $valueDelta = Math::money($explicit);
                $unitCost = Math::unitCostFromValue($qty, $valueDelta);
            } else {
                $valueDelta = Math::value($qty, $unitCost);
            }
            $fill = $this->applyInbound($method, $item, $balance, $qty, $unitCost, $valueDelta, $movementId);

            return [
                'unit_cost' => $unitCost,
                'value_delta' => $valueDelta,
                'cost_correction' => $fill['correction'],
                'negative_fill_quantity' => $fill['quantity'],
                'below_zero' => Math::qty(0),
            ];
        }

        $oldQty = Math::qty($balance->quantity);
        $consumed = $this->applyOutbound($method, $item, $balance, $qty, $documentUnitCost);
        $unitCost = $consumed['unit_cost'];
        $valueDelta = bcmul($consumed['value'], '-1', Math::MONEY_SCALE);

        return [
            'unit_cost' => $unitCost,
            'value_delta' => $valueDelta,
            'cost_correction' => Math::money(0),
            'negative_fill_quantity' => Math::qty(0),
            'below_zero' => bcsub($this->shortQty(bcsub($oldQty, $qty, Math::QTY_SCALE)), $this->shortQty($oldQty), Math::QTY_SCALE),
        ];
    }

    /**
     * Value-only revaluation. Caller must hold the balance row lock. Quantity is unchanged.
     *
     * @return array{unit_cost: string, value_delta: string}
     */
    public function revalue(
        Item $item,
        StockBalance $balance,
        string $newUnitCost,
        int $movementId,
    ): array {
        $newUnitCost = $this->normalizeCost($newUnitCost) ?? Math::unitCost(0);
        $qty = Math::qty($balance->quantity);
        $oldValue = Math::money($balance->inventory_value);
        $oldUnitCost = Math::unitCost($balance->unit_cost);

        if (bccomp($qty, '0', Math::QTY_SCALE) <= 0) {
            abort(422, 'Cannot revalue zero or negative on-hand quantity.', [
                'X-Error-Code' => 'STOCK_REVALUATION_NO_QTY',
                'X-Error-Params' => (string) json_encode(['item' => $item->name]),
            ]);
        }

        if (bccomp($newUnitCost, $oldUnitCost, Math::UNIT_COST_SCALE) === 0) {
            abort(422, 'New unit cost must differ from the current balance cost.', [
                'X-Error-Code' => 'STOCK_REVALUATION_NO_CHANGE',
            ]);
        }

        $newValue = Math::value($qty, $newUnitCost);
        $valueDelta = bcsub($newValue, $oldValue, Math::MONEY_SCALE);
        $method = $this->methodFor($item);

        if ($method->usesLayers()) {
            InventoryCostLayer::query()
                ->where('item_id', $item->id)
                ->where('warehouse_id', $balance->warehouse_id)
                ->when(
                    $balance->lot_id === null,
                    fn ($query) => $query->whereNull('lot_id'),
                    fn ($query) => $query->where('lot_id', $balance->lot_id),
                )
                ->delete();

            InventoryCostLayer::query()->create([
                'item_id' => $item->id,
                'warehouse_id' => $balance->warehouse_id,
                'lot_id' => $balance->lot_id,
                'source_movement_id' => $movementId,
                'quantity_remaining' => $qty,
                'unit_cost' => $newUnitCost,
            ]);
        }

        $balance->forceFill([
            'unit_cost' => $newUnitCost,
            'inventory_value' => $newValue,
        ])->save();

        return [
            'unit_cost' => $newUnitCost,
            'value_delta' => $valueDelta,
        ];
    }

    /**
     * Reverse a revaluation movement on a locked balance. The revalued units still in stock get their old cost
     * back. Returns the part that could not be taken out (already sold): a cost correction, as in unwind().
     */
    public function unwindRevalue(
        Item $item,
        StockBalance $balance,
        string $originalValueDelta,
        string $oldUnitCost,
        int $originalMovementId,
        int $reverseMovementId,
    ): string {
        $qty = Math::qty($balance->quantity);
        $oldValue = Math::money($balance->inventory_value);
        $expected = bcsub($oldValue, Math::money($originalValueDelta), Math::MONEY_SCALE);
        $restoredUnitCost = $this->normalizeCost($oldUnitCost) ?? Math::unitCost(0);

        if ($this->methodFor($item)->usesLayers()) {
            // Only the revalued units still in stock get their old cost back; later receipts keep theirs.
            $layer = InventoryCostLayer::query()
                ->where('source_movement_id', $originalMovementId)
                ->lockForUpdate()
                ->first();
            $newValue = $oldValue;
            if ($layer !== null) {
                $left = Math::qty($layer->quantity_remaining);
                $newValue = bcsub($newValue, Math::value($left, Math::unitCost($layer->unit_cost)), Math::MONEY_SCALE);
                $newValue = bcadd($newValue, Math::value($left, $restoredUnitCost), Math::MONEY_SCALE);
                $layer->update(['unit_cost' => $restoredUnitCost, 'source_movement_id' => $reverseMovementId]);
            }
        } elseif (bccomp($qty, '0', Math::QTY_SCALE) > 0 && bccomp($expected, '0', Math::MONEY_SCALE) >= 0) {
            $newValue = $expected;
        } else {
            // The revalued stock is gone: what is in stock now keeps its value.
            $newValue = $oldValue;
        }

        $this->writeBalanceValue($balance, $qty, $newValue, Math::unitCost($balance->unit_cost));

        return bcsub($expected, Math::money($balance->inventory_value), Math::MONEY_SCALE);
    }

    /**
     * Undo one posted movement's quantity and value on a locked balance row (inbound layers that were already
     * issued cannot be unwound). Stores on the reversal its cost correction: what the original's corrections
     * gave back, plus the value that could not come out of stock because it was already sold at another cost.
     */
    public function unwind(Item $item, StockBalance $balance, StockMovement $original, StockMovement $reverse): void
    {
        if (bccomp((string) $original->quantity_delta, '0', Math::QTY_SCALE) > 0) {
            $this->unwindInbound($item, $balance, $original, $reverse);
        } else {
            $this->unwindOutbound($item, $balance, $original, $reverse);
        }
    }

    private function unwindInbound(Item $item, StockBalance $balance, StockMovement $original, StockMovement $reverse): void
    {
        $method = $this->methodFor($item);
        $oldQty = Math::qty($balance->quantity);
        $oldValue = Math::money($balance->inventory_value);
        $newQty = bcsub($oldQty, Math::qty($original->quantity_delta), Math::QTY_SCALE);

        // Issues reversed in the meantime already took their fill and its correction back.
        $fills = StockNegativeFill::query()->where('inbound_movement_id', $original->id)->orderBy('id')->lockForUpdate()->get();
        $filled = Math::qty($original->negative_fill_quantity);
        $correction = Math::money($original->cost_correction);
        foreach ($fills->where('is_released', true) as $fill) {
            $filled = bcsub($filled, (string) $fill->quantity, Math::QTY_SCALE);
            $correction = bcsub($correction, (string) $fill->correction, Math::MONEY_SCALE);
        }

        if ($method->usesLayers()) {
            // The part that filled negative stock never became a layer.
            $layerQty = bcsub(Math::qty($original->quantity_delta), $filled, Math::QTY_SCALE);
            if (bccomp($layerQty, '0', Math::QTY_SCALE) > 0) {
                $this->releaseInboundLayer((int) $original->id, $layerQty, $balance, Math::unitCost($original->unit_cost));
            }
        }

        // An inbound that filled negative stock added its value less the cost correction it posted.
        $expected = bcsub($oldValue, bcsub(Math::money($original->value_delta), $correction, Math::MONEY_SCALE), Math::MONEY_SCALE);

        // The issues it covered: below zero again they are open again, otherwise the stock still here covers them.
        $open = bcsub($this->shortQty($newQty), $this->shortQty($oldQty), Math::QTY_SCALE);
        $cover = [];
        $coverQty = Math::qty(0);
        $issued = Math::money(0);
        foreach ($fills->where('is_released', false) as $fill) {
            $qty = (string) $fill->quantity;
            $back = $this->smaller($qty, $open);
            if (bccomp($back, '0', Math::QTY_SCALE) > 0) {
                $outbound = StockMovement::query()->findOrFail($fill->outbound_movement_id);
                $outbound->update(['below_zero_open' => bcadd((string) $outbound->below_zero_open, $back, Math::QTY_SCALE)]);
                $open = bcsub($open, $back, Math::QTY_SCALE);
            }
            $rest = bcsub($qty, $back, Math::QTY_SCALE);
            if (bccomp($rest, '0', Math::QTY_SCALE) > 0) {
                $cover[] = [(int) $fill->outbound_movement_id, $rest];
                $coverQty = bcadd($coverQty, $rest, Math::QTY_SCALE);
                $atIssue = bcsub(Math::value($qty, (string) $fill->unit_cost), (string) $fill->correction, Math::MONEY_SCALE);
                $issued = bcadd($issued, Math::runningSlice($atIssue, $qty, $back, $rest), Math::MONEY_SCALE);
            }
            $fill->delete();
        }
        $newCorrection = Math::money(0);
        if ($cover !== [] && $method !== InventoryCostingMethod::Standard) {
            $goods = bcadd($newQty, $coverQty, Math::QTY_SCALE);
            $cost = $method->usesLayers()
                ? $this->consumeLayers($item, $balance, $coverQty, null, Math::qty(0))['value']
                : Math::runningSlice(bcadd($expected, $issued, Math::MONEY_SCALE), $goods, Math::qty(0), $coverQty);
            $newCorrection = bcsub($cost, $issued, Math::MONEY_SCALE);
            $done = Math::qty(0);
            foreach ($cover as [$outboundId, $qty]) {
                StockNegativeFill::query()->create([
                    'outbound_movement_id' => $outboundId,
                    'inbound_movement_id' => $reverse->id,
                    'quantity' => $qty,
                    'unit_cost' => Math::unitCostFromValue($coverQty, $cost),
                    'correction' => Math::runningSlice($newCorrection, $coverQty, $done, $qty),
                ]);
                $done = bcadd($done, $qty, Math::QTY_SCALE);
            }
        }

        $newValue = $this->unwoundValue($item, $balance, $newQty, bcsub($expected, $newCorrection, Math::MONEY_SCALE), $original);
        $this->writeBalanceValue($balance, $newQty, $newValue, $this->normalizeCost((string) $original->unit_cost));

        $left = bcsub($expected, Math::money($balance->inventory_value), Math::MONEY_SCALE);
        $reverse->update([
            'negative_fill_quantity' => bcmul($filled, '-1', Math::QTY_SCALE),
            'cost_correction' => bcsub($left, $correction, Math::MONEY_SCALE),
            'below_zero_open' => $open,
        ]);
    }

    private function unwindOutbound(Item $item, StockBalance $balance, StockMovement $original, StockMovement $reverse): void
    {
        $method = $this->methodFor($item);
        $qty = Math::absQty((string) $original->quantity_delta);
        $oldQty = Math::qty($balance->quantity);
        $oldValue = Math::money($balance->inventory_value);
        $newQty = bcadd($oldQty, $qty, Math::QTY_SCALE);

        // Units an inbound has covered come back at that inbound's cost: the correction it made is given back.
        $fills = StockNegativeFill::query()->where('outbound_movement_id', $original->id)->where('is_released', false)->orderBy('id')->lockForUpdate()->get();
        $given = Math::money(0);
        foreach ($fills as $fill) {
            $given = bcadd($given, (string) $fill->correction, Math::MONEY_SCALE);
            $fill->update(['is_released' => true]);
        }
        $value = bcsub($given, Math::money($original->value_delta), Math::MONEY_SCALE);

        // The part still below zero only closes its own gap: no goods come back for it.
        $short = $this->shortQty($oldQty);
        $own = $this->smaller(Math::qty($original->below_zero_open), $short);
        $shortValue = bccomp($oldValue, '0', Math::MONEY_SCALE) < 0 ? bcmul($oldValue, '-1', Math::MONEY_SCALE) : Math::money(0);
        $ownValue = Math::runningSlice($shortValue, $short, Math::qty(0), $own);
        $goods = bcsub($qty, $own, Math::QTY_SCALE);
        $goodsValue = bcsub($value, $ownValue, Math::MONEY_SCALE);

        // Goods that come back while other issues are below zero cover those.
        $fillQty = $this->smaller(bcsub($short, $own, Math::QTY_SCALE), $goods);
        $fillCorrection = Math::money(0);
        if (bccomp($fillQty, '0', Math::QTY_SCALE) > 0) {
            $fillCorrection = bcsub(
                Math::runningSlice($goodsValue, $goods, Math::qty(0), $fillQty),
                Math::runningSlice($shortValue, $short, $own, $fillQty),
                Math::MONEY_SCALE,
            );
        }

        $expected = bcadd($oldValue, $value, Math::MONEY_SCALE);
        $newValue = bcsub($expected, $fillCorrection, Math::MONEY_SCALE);
        $newValue = $this->unwoundValue($item, $balance, $newQty, $newValue, $original);

        if ($method->usesLayers() && bccomp($newQty, '0', Math::QTY_SCALE) > 0) {
            $rest = bcsub($goods, $fillQty, Math::QTY_SCALE);
            $restValue = bcsub($goodsValue, Math::runningSlice($goodsValue, $goods, Math::qty(0), $fillQty), Math::MONEY_SCALE);
            if (bccomp($fillQty, '0', Math::QTY_SCALE) === 0 && bccomp($goods, '0', Math::QTY_SCALE) > 0) {
                foreach ($fills as $fill) {
                    $take = $this->smaller((string) $fill->quantity, $rest);
                    $this->addLayer($balance, (int) $reverse->id, $take, (string) $fill->unit_cost);
                    $rest = bcsub($rest, $take, Math::QTY_SCALE);
                    $restValue = bcsub($restValue, Math::value($take, (string) $fill->unit_cost), Math::MONEY_SCALE);
                }
            }
            $cost = $fills->isEmpty() && bccomp($own, '0', Math::QTY_SCALE) === 0 && bccomp($fillQty, '0', Math::QTY_SCALE) === 0
                ? Math::unitCost($original->unit_cost)
                : Math::unitCostFromValue($rest, bccomp($restValue, '0', Math::MONEY_SCALE) < 0 ? '0' : $restValue);
            $this->addLayer($balance, (int) $reverse->id, $rest, $cost);
        }

        $this->writeBalanceValue($balance, $newQty, $newValue, $this->normalizeCost((string) $original->unit_cost));
        $fillCorrection = bcsub($expected, Math::money($balance->inventory_value), Math::MONEY_SCALE);

        $original->update(['below_zero_open' => Math::qty(0)]);
        if (bccomp($fillQty, '0', Math::QTY_SCALE) > 0) {
            $this->coverIssues($balance, (int) $reverse->id, $fillQty, $fillCorrection, Math::unitCostFromValue($goods, $goodsValue));
        }
        $reverse->update([
            'negative_fill_quantity' => $fillQty,
            'cost_correction' => bcsub($fillCorrection, $given, Math::MONEY_SCALE),
        ]);
    }

    /** Value of what a reversal leaves in stock, when the books would put it at `$expected`. */
    private function unwoundValue(Item $item, StockBalance $balance, string $newQty, string $expected, StockMovement $original): string
    {
        if (bccomp($newQty, '0', Math::QTY_SCALE) < 0) {
            // Below zero: the value stays negative (what the missing quantity was issued at).
            return bccomp($expected, '0', Math::MONEY_SCALE) > 0
                ? bcmul(Math::value(Math::absQty($newQty), Math::unitCost($balance->unit_cost)), '-1', Math::MONEY_SCALE)
                : $expected;
        }
        if (bccomp($newQty, '0', Math::QTY_SCALE) === 0) {
            return Math::money(0);
        }
        if ($this->methodFor($item) === InventoryCostingMethod::Standard) {
            $standard = $this->standardUnitCost($item) ?? $this->normalizeCost((string) $original->unit_cost);

            return $standard !== null ? Math::value($newQty, $standard) : $expected;
        }

        // Negative: part of it was already sold at the average, so what is left keeps the average it has now.
        return bccomp($expected, '0', Math::MONEY_SCALE) < 0
            ? Math::value($newQty, Math::unitCost($balance->unit_cost))
            : $expected;
    }

    /** Note which issues below zero an inbound covered (oldest first) and each one's share of the correction. */
    private function coverIssues(StockBalance $balance, int $inboundMovementId, string $qty, string $correction, string $unitCost): void
    {
        $open = StockMovement::query()
            ->where('item_id', $balance->item_id)
            ->where('warehouse_id', $balance->warehouse_id)
            ->when(
                $balance->lot_id === null,
                fn ($query) => $query->whereNull('lot_id'),
                fn ($query) => $query->where('lot_id', $balance->lot_id),
            )
            ->where('below_zero_open', '>', 0)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $done = Math::qty(0);
        foreach ($open as $outbound) {
            $take = $this->smaller((string) $outbound->below_zero_open, bcsub($qty, $done, Math::QTY_SCALE));
            if (bccomp($take, '0', Math::QTY_SCALE) <= 0) {
                break;
            }
            StockNegativeFill::query()->create([
                'outbound_movement_id' => $outbound->id,
                'inbound_movement_id' => $inboundMovementId,
                'quantity' => $take,
                'unit_cost' => $unitCost,
                'correction' => Math::runningSlice($correction, $qty, $done, $take),
            ]);
            $outbound->update(['below_zero_open' => bcsub((string) $outbound->below_zero_open, $take, Math::QTY_SCALE)]);
            $done = bcadd($done, $take, Math::QTY_SCALE);
        }
    }

    private function addLayer(StockBalance $balance, int $movementId, string $qty, string $unitCost): void
    {
        if (bccomp($qty, '0', Math::QTY_SCALE) <= 0) {
            return;
        }
        InventoryCostLayer::query()->create([
            'item_id' => $balance->item_id,
            'warehouse_id' => $balance->warehouse_id,
            'lot_id' => $balance->lot_id,
            'source_movement_id' => $movementId,
            'quantity_remaining' => $qty,
            'unit_cost' => $unitCost,
        ]);
    }

    /** How far below zero a quantity is. */
    private function shortQty(string $qty): string
    {
        return bccomp($qty, '0', Math::QTY_SCALE) < 0 ? Math::absQty($qty) : Math::qty(0);
    }

    private function smaller(string $a, string $b): string
    {
        return bccomp($a, $b, Math::QTY_SCALE) < 0 ? $a : $b;
    }

    /**
     * How much of a receipt is still in stock, used to split a landed cost between stock and cost of sales.
     * Layered methods: what is left of the receipt's own layer (falls back to on-hand when the layer was
     * rebuilt by a revaluation). Moving average: on-hand quantity, capped at the received quantity.
     * Standard: null, the whole amount is a price variance.
     */
    public function landedCostBasis(Item $item, StockBalance $balance, ?int $sourceMovementId, string $receivedQty): ?string
    {
        $method = $this->methodFor($item);
        if ($method === InventoryCostingMethod::Standard) {
            return null;
        }

        $received = Math::qty($receivedQty);
        $onHand = Math::qty($balance->quantity);
        if (bccomp($onHand, '0', Math::QTY_SCALE) < 0) {
            $onHand = Math::qty(0);
        }

        $layer = $method->usesLayers() && $sourceMovementId !== null
            ? InventoryCostLayer::query()->where('source_movement_id', $sourceMovementId)->first()
            : null;
        $available = $layer !== null ? Math::qty($layer->quantity_remaining) : $onHand;
        if ($layer !== null && bccomp($available, $onHand, Math::QTY_SCALE) > 0) {
            $available = $onHand;
        }

        return bccomp($available, $received, Math::QTY_SCALE) < 0 ? $available : $received;
    }

    /**
     * Add (or, when negative, remove) value from stock already on hand without moving quantity.
     * Layered methods put it on the receipt's own layer when it still exists, else spread it over the
     * balance's layers by quantity. Caller must hold the balance row lock. Returns what was really added.
     */
    public function addLandedValue(Item $item, StockBalance $balance, string $amount, ?int $sourceMovementId): string
    {
        $amount = Math::money($amount);
        $qty = Math::qty($balance->quantity);
        if (bccomp($amount, '0', Math::MONEY_SCALE) === 0 || bccomp($qty, '0', Math::QTY_SCALE) <= 0) {
            return Math::money(0);
        }

        if ($this->methodFor($item)->usesLayers()) {
            $scope = InventoryCostLayer::query()
                ->where('item_id', $item->id)
                ->where('warehouse_id', $balance->warehouse_id)
                ->when(
                    $balance->lot_id === null,
                    fn ($query) => $query->whereNull('lot_id'),
                    fn ($query) => $query->where('lot_id', $balance->lot_id),
                )
                ->where('quantity_remaining', '>', 0);

            $own = $sourceMovementId !== null
                ? (clone $scope)->where('source_movement_id', $sourceMovementId)->lockForUpdate()->first()
                : null;
            $layers = $own !== null ? collect([$own]) : (clone $scope)->lockForUpdate()->get();
            $layerQty = $layers->reduce(fn (string $sum, InventoryCostLayer $l): string => bcadd($sum, Math::qty($l->quantity_remaining), Math::QTY_SCALE), '0');

            if (bccomp($layerQty, '0', Math::QTY_SCALE) > 0) {
                $perUnit = bcdiv($amount, $layerQty, Math::UNIT_COST_SCALE + 4);
                foreach ($layers as $layer) {
                    $newCost = bcadd(Math::unitCost($layer->unit_cost), $perUnit, Math::UNIT_COST_SCALE + 4);
                    $layer->update(['unit_cost' => Math::unitCost(bccomp($newCost, '0', Math::UNIT_COST_SCALE) < 0 ? '0' : $newCost)]);
                }
            }
        }

        $newValue = bcadd(Math::money($balance->inventory_value), $amount, Math::MONEY_SCALE);
        if (bccomp($newValue, '0', Math::MONEY_SCALE) < 0) {
            $newValue = Math::money(0);
        }
        $added = bcsub($newValue, Math::money($balance->inventory_value), Math::MONEY_SCALE);
        $this->writeBalanceValue($balance, $qty, $newValue);

        return $added;
    }

    private function releaseInboundLayer(int $sourceMovementId, string $qty, StockBalance $balance, string $unitCost): void
    {
        $layer = InventoryCostLayer::query()
            ->where('source_movement_id', $sourceMovementId)
            ->lockForUpdate()
            ->first();

        $remaining = Math::qty($layer->quantity_remaining ?? 0);
        $short = bcsub($qty, $remaining, Math::QTY_SCALE);
        if (bccomp($short, '0', Math::QTY_SCALE) > 0) {
            // Units that were sold and came back (reversed sale, return) sit in their own layers: same cost, same goods.
            // A revaluation since then merged every layer into one: that one gives them.
            $merged = $layer === null && StockMovement::query()
                ->where('item_id', $balance->item_id)
                ->where('warehouse_id', $balance->warehouse_id)
                ->where('type', StockMovementType::Revaluation)
                ->where('id', '>', $sourceMovementId)
                ->exists();
            $same = InventoryCostLayer::query()
                ->where('item_id', $balance->item_id)
                ->where('warehouse_id', $balance->warehouse_id)
                ->when(
                    $balance->lot_id === null,
                    fn ($query) => $query->whereNull('lot_id'),
                    fn ($query) => $query->where('lot_id', $balance->lot_id),
                )
                ->when($layer !== null, fn ($query) => $query->where('id', '>', $layer?->id))
                ->when(! $merged, fn ($query) => $query->where('unit_cost', $layer->unit_cost ?? $unitCost))
                ->where('quantity_remaining', '>', 0)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            foreach ($same as $other) {
                if (bccomp($short, '0', Math::QTY_SCALE) <= 0) {
                    break;
                }
                $has = Math::qty($other->quantity_remaining);
                $take = bccomp($has, $short, Math::QTY_SCALE) < 0 ? $has : $short;
                $other->update(['quantity_remaining' => bcsub($has, $take, Math::QTY_SCALE)]);
                $short = bcsub($short, $take, Math::QTY_SCALE);
                $remaining = bcadd($remaining, $take, Math::QTY_SCALE);
            }
        }
        if (bccomp($remaining, $qty, Math::QTY_SCALE) < 0) {
            abort(422, 'Stock from this document has already been issued and cannot be reversed.', [
                'X-Error-Code' => 'DOCUMENT_REVERSE_STOCK_CONSUMED',
            ]);
        }

        $layer?->update([
            'quantity_remaining' => bcsub($remaining, $qty, Math::QTY_SCALE),
        ]);
    }

    private function resolveInboundUnitCost(
        InventoryCostingMethod $method,
        Item $item,
        StockBalance $balance,
        ?string $documentUnitCost,
    ): string {
        $document = $this->normalizeCost($documentUnitCost);
        $standard = $this->standardUnitCost($item);
        $average = Math::unitCost($balance->unit_cost);

        return match ($method) {
            InventoryCostingMethod::Standard => $this->requireCost(
                $standard ?? $document,
                'Set a cost price on the item base UOM before receiving stock under standard costing.',
                'STOCK_STANDARD_COST_REQUIRED',
            ),
            InventoryCostingMethod::MovingAverage => $this->requireCost(
                $document ?? (bccomp($average, '0', Math::MONEY_SCALE) > 0 ? $average : null) ?? $standard,
                'Enter a unit cost for this inbound movement (or set the item cost price).',
                'STOCK_UNIT_COST_REQUIRED',
            ),
            InventoryCostingMethod::Fifo => $this->requireCost(
                $document ?? $standard,
                'Enter a unit cost for this inbound movement (or set the item cost price).',
                'STOCK_UNIT_COST_REQUIRED',
            ),
            InventoryCostingMethod::Actual => $this->requireCost(
                $document,
                'Actual costing requires a unit cost on every inbound movement.',
                'STOCK_UNIT_COST_REQUIRED',
            ),
        };
    }

    /**
     * @return array{unit_cost: string, value: string}
     */
    private function applyOutbound(
        InventoryCostingMethod $method,
        Item $item,
        StockBalance $balance,
        string $qty,
        ?string $documentUnitCost,
    ): array {
        $oldQty = Math::qty($balance->quantity);
        $oldValue = Math::money($balance->inventory_value);

        $newQty = bcsub($oldQty, $qty, Math::QTY_SCALE);

        if ($method->usesLayers()) {
            // The part going below zero has no layer: it is costed at the last known cost.
            $belowZero = bccomp($newQty, '0', Math::QTY_SCALE) < 0
                ? (bccomp($oldQty, '0', Math::QTY_SCALE) > 0 ? Math::absQty($newQty) : $qty)
                : Math::qty(0);
            $consumed = $this->consumeLayers(
                $item,
                $balance,
                $qty,
                $documentUnitCost,
                $belowZero,
            );
            $consumedValue = $consumed['value'];
            $newValue = bcsub($oldValue, $consumedValue, Math::MONEY_SCALE);
            // Layer rounding: the last units take what is left, so no fraction stays behind.
            $isLast = bccomp($newQty, '0', Math::QTY_SCALE) === 0 && bccomp($oldValue, '0', Math::MONEY_SCALE) > 0;
            $overdrawn = bccomp($newQty, '0', Math::QTY_SCALE) >= 0 && bccomp($newValue, '0', Math::MONEY_SCALE) < 0;
            if ($isLast || $overdrawn) {
                $consumedValue = $oldValue;
                $newValue = Math::money(0);
            }
            $this->writeBalanceValue(
                $balance,
                $newQty,
                $newValue,
                $consumed['last_cost'],
            );

            return [
                'unit_cost' => Math::unitCostFromValue($qty, $consumedValue),
                'value' => $consumedValue,
            ];
        }

        $unitCost = match ($method) {
            InventoryCostingMethod::Standard => $this->requireCost(
                $this->standardUnitCost($item) ?? $this->normalizeCost(Math::unitCost($balance->unit_cost)),
                'Set a cost price on the item base UOM before issuing stock under standard costing.',
                'STOCK_STANDARD_COST_REQUIRED',
            ),
            // The last known cost (kept on the balance after it reaches zero), else the item's cost price.
            default => $this->lastKnownCost($item, $balance),
        };

        $consumedValue = Math::value($qty, $unitCost);
        $newValue = bcsub($oldValue, $consumedValue, Math::MONEY_SCALE);
        // The last units take what is left, and stock on hand is never worth less than zero.
        $isLast = bccomp($newQty, '0', Math::QTY_SCALE) === 0 && bccomp($oldValue, '0', Math::MONEY_SCALE) > 0;
        $overdrawn = bccomp($newQty, '0', Math::QTY_SCALE) > 0 && bccomp($newValue, '0', Math::MONEY_SCALE) < 0;
        if ($isLast || $overdrawn) {
            $consumedValue = $oldValue;
            $unitCost = Math::unitCostFromValue($qty, $consumedValue);
            $newValue = Math::money(0);
        }
        $this->writeBalanceValue($balance, $newQty, $newValue, $unitCost);

        return [
            'unit_cost' => $unitCost,
            'value' => $consumedValue,
        ];
    }

    /**
     * @return array{correction: string, quantity: string} the cost correction and quantity that filled negative stock
     */
    private function applyInbound(
        InventoryCostingMethod $method,
        Item $item,
        StockBalance $balance,
        string $qty,
        string $unitCost,
        string $valueDelta,
        int $movementId,
    ): array {
        $oldQty = Math::qty($balance->quantity);
        $oldValue = Math::money($balance->inventory_value);
        $newQty = bcadd($oldQty, $qty, Math::QTY_SCALE);
        $noFill = ['correction' => Math::money(0), 'quantity' => Math::qty(0)];

        if (bccomp($oldQty, '0', Math::QTY_SCALE) < 0) {
            // Stock below zero was sold at the last known cost. The part of this inbound that fills it is
            // valued at the new cost; the difference is a cost correction (more or less cost of sales).
            $short = Math::absQty($oldQty);
            $fill = bccomp($qty, $short, Math::QTY_SCALE) < 0 ? $qty : $short;
            $issued = bccomp($oldValue, '0', Math::MONEY_SCALE) < 0
                ? bcdiv(bcmul(bcmul($oldValue, '-1', Math::MONEY_SCALE), $fill, 12), $short, 12)
                : bcmul($fill, Math::unitCost($balance->unit_cost), 12);
            $fillCost = bccomp($fill, $qty, Math::QTY_SCALE) === 0 ? $valueDelta : bcmul($fill, $unitCost, 12);
            $correction = Math::money(bcsub($fillCost, $issued, 12));
            $newValue = bcsub(bcadd($oldValue, $valueDelta, Math::MONEY_SCALE), $correction, Math::MONEY_SCALE);
            if (bccomp($newQty, '0', Math::QTY_SCALE) === 0) {
                // Nothing left: any rounding remainder belongs to the correction.
                $correction = bcadd($correction, $newValue, Math::MONEY_SCALE);
                $newValue = Math::money(0);
            } elseif ($method === InventoryCostingMethod::Standard && bccomp($newQty, '0', Math::QTY_SCALE) > 0) {
                $newValue = Math::value($newQty, $unitCost);
                $correction = bcsub(bcadd($oldValue, $valueDelta, Math::MONEY_SCALE), $newValue, Math::MONEY_SCALE);
            }

            if ($method->usesLayers() && bccomp($newQty, '0', Math::QTY_SCALE) > 0) {
                InventoryCostLayer::query()->create([
                    'item_id' => $item->id,
                    'warehouse_id' => $balance->warehouse_id,
                    'lot_id' => $balance->lot_id,
                    'source_movement_id' => $movementId,
                    'quantity_remaining' => $newQty,
                    'unit_cost' => $unitCost,
                ]);
            }

            // Still below zero: the rest keeps the cost it was issued at.
            $this->writeBalanceValue(
                $balance,
                $newQty,
                $newValue,
                bccomp($newQty, '0', Math::QTY_SCALE) < 0 ? Math::unitCost($balance->unit_cost) : $unitCost,
            );

            $this->coverIssues($balance, $movementId, $fill, $correction, $unitCost);

            return ['correction' => $correction, 'quantity' => $fill];
        }

        if (bccomp($oldQty, '0', Math::QTY_SCALE) === 0 && $method !== InventoryCostingMethod::Standard) {
            if ($method->usesLayers()) {
                InventoryCostLayer::query()->create([
                    'item_id' => $item->id,
                    'warehouse_id' => $balance->warehouse_id,
                    'lot_id' => $balance->lot_id,
                    'source_movement_id' => $movementId,
                    'quantity_remaining' => $qty,
                    'unit_cost' => $unitCost,
                ]);
            }
            $this->writeBalanceValue($balance, $qty, $valueDelta, $unitCost);

            return $noFill;
        }

        if ($method->usesLayers()) {
            InventoryCostLayer::query()->create([
                'item_id' => $item->id,
                'warehouse_id' => $balance->warehouse_id,
                'lot_id' => $balance->lot_id,
                'source_movement_id' => $movementId,
                'quantity_remaining' => $qty,
                'unit_cost' => $unitCost,
            ]);
            $newValue = bcadd($oldValue, $valueDelta, Math::MONEY_SCALE);
            $this->writeBalanceValue($balance, $newQty, $newValue);

            return $noFill;
        }

        if ($method === InventoryCostingMethod::MovingAverage) {
            $newValue = bcadd($oldValue, $valueDelta, Math::MONEY_SCALE);
            $this->writeBalanceValue($balance, $newQty, $newValue);

            return $noFill;
        }

        $standard = $unitCost;
        $newValue = Math::value($newQty, $standard);
        $this->writeBalanceValue($balance, $newQty, $newValue);

        // The standard cost changed since the stock came in: the difference is a cost correction.
        return [
            'correction' => bcsub(bcadd($oldValue, $valueDelta, Math::MONEY_SCALE), $newValue, Math::MONEY_SCALE),
            'quantity' => Math::qty(0),
        ];
    }

    /**
     * Take `$qty` from the balance's layers (oldest first). `$belowZero` of it may have no layer (stock going
     * negative): that part is costed at the last known cost.
     *
     * @return array{value: string, last_cost: string}
     */
    private function consumeLayers(
        Item $item,
        StockBalance $balance,
        string $qty,
        ?string $preferredUnitCost,
        string $belowZero,
    ): array {
        $warehouseId = (int) $balance->warehouse_id;
        $lotId = $balance->lot_id !== null ? (int) $balance->lot_id : null;
        $remaining = $qty;
        $consumedValue = Math::money(0);
        $lastCost = null;

        $layers = InventoryCostLayer::query()
            ->where('item_id', $item->id)
            ->where('warehouse_id', $warehouseId)
            ->when(
                $lotId === null,
                fn ($query) => $query->whereNull('lot_id'),
                fn ($query) => $query->where('lot_id', $lotId),
            )
            ->where('quantity_remaining', '>', 0)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($preferredUnitCost !== null) {
            $preferred = Math::unitCost($preferredUnitCost);
            $layers = $layers->sortBy(function (InventoryCostLayer $layer) use ($preferred): int {
                return bccomp(Math::unitCost($layer->unit_cost), $preferred, Math::UNIT_COST_SCALE) === 0 ? 0 : 1;
            })->values();
        }

        foreach ($layers as $layer) {
            if (bccomp($remaining, '0', Math::QTY_SCALE) <= 0) {
                break;
            }

            $layerQty = Math::qty($layer->quantity_remaining);
            $take = bccomp($layerQty, $remaining, Math::QTY_SCALE) <= 0 ? $layerQty : $remaining;
            $consumedValue = bcadd($consumedValue, Math::value($take, Math::unitCost($layer->unit_cost)), Math::MONEY_SCALE);
            $lastCost = Math::unitCost($layer->unit_cost);
            $left = bcsub($layerQty, $take, Math::QTY_SCALE);
            $layer->update(['quantity_remaining' => $left]);
            $remaining = bcsub($remaining, $take, Math::QTY_SCALE);
        }

        $lastCost ??= $this->lastKnownCost($item, $balance);
        if (bccomp($remaining, '0', Math::QTY_SCALE) > 0) {
            if (bccomp($remaining, Math::qty($belowZero), Math::QTY_SCALE) > 0) {
                abort(422, 'Insufficient cost layers for this issue. Recost or adjust opening stock.', [
                    'X-Error-Code' => 'STOCK_COST_LAYER_INSUFFICIENT',
                ]);
            }
            $consumedValue = bcadd($consumedValue, Math::value($remaining, $lastCost), Math::MONEY_SCALE);
        }

        return ['value' => $consumedValue, 'last_cost' => $lastCost];
    }

    /**
     * Cost of stock issued with nothing left to take it from: the balance's last cost (kept after it reaches
     * zero), else the newest layer's, else the item's cost price, else zero.
     */
    private function lastKnownCost(Item $item, StockBalance $balance): string
    {
        $cost = Math::unitCost($balance->unit_cost);
        if (bccomp($cost, '0', Math::UNIT_COST_SCALE) > 0) {
            return $cost;
        }
        $layer = InventoryCostLayer::query()
            ->where('item_id', $item->id)
            ->where('warehouse_id', $balance->warehouse_id)
            ->orderByDesc('id')
            ->value('unit_cost');
        if ($layer !== null && bccomp(Math::unitCost($layer), '0', Math::UNIT_COST_SCALE) > 0) {
            return Math::unitCost($layer);
        }

        return $this->standardUnitCost($item) ?? Math::unitCost(0);
    }

    private function writeBalanceValue(
        StockBalance $balance,
        string $qty,
        string $value,
        ?string $fallbackUnitCost = null,
    ): void {
        if (bccomp($qty, '0', Math::QTY_SCALE) < 0) {
            // Below zero the value is what the missing quantity was issued at (never above zero).
            $value = bccomp($value, '0', Math::MONEY_SCALE) > 0 ? Math::money(0) : Math::money($value);
            $unitCost = bccomp($value, '0', Math::MONEY_SCALE) < 0
                ? Math::unitCostFromValue(Math::absQty($qty), bcmul($value, '-1', Math::MONEY_SCALE))
                : ($fallbackUnitCost ?? Math::unitCost($balance->unit_cost));
        } elseif (bccomp($qty, '0', Math::QTY_SCALE) === 0) {
            // Keep the last cost: stock issued while at zero is costed at it.
            $value = Math::money(0);
            $unitCost = $fallbackUnitCost ?? Math::unitCost($balance->unit_cost);
        } else {
            $unitCost = Math::unitCostFromValue($qty, $value);
        }

        $balance->forceFill([
            'unit_cost' => $unitCost,
            'inventory_value' => $value,
        ])->save();
    }

    private function normalizeCost(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $cost = Math::unitCost($value);
        if (bccomp($cost, '0', Math::UNIT_COST_SCALE) < 0) {
            abort(422, 'Unit cost cannot be negative.', ['X-Error-Code' => 'STOCK_UNIT_COST_INVALID']);
        }

        return $cost;
    }

    private function requireCost(?string $cost, string $message, string $code): string
    {
        if ($cost === null) {
            abort(422, $message, ['X-Error-Code' => $code]);
        }

        return $cost;
    }
}
