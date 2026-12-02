<?php

namespace App\Modules\Inventory\Item\Services;

use App\Modules\CompanySetting\Support\PriceMath;
use App\Modules\Currency\Models\Currency;
use App\Modules\Inventory\Item\Models\Item;
use App\Modules\Inventory\Item\Models\ItemBarcode;
use App\Modules\Inventory\Item\Models\ItemUom;
use App\Modules\Inventory\PriceChange\Enums\PriceField;
use App\Modules\Inventory\PriceChange\Services\PriceHistoryRecorder;
use App\Modules\Inventory\UnitOfMeasurement\Models\UnitOfMeasurement;
use App\Support\CostVisibility;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ItemUomService
{
    public function __construct(private readonly PriceHistoryRecorder $history) {}

    /** Stored scale for item_uoms.conversion_factor (decimal 24,12). */
    private const CONVERSION_SCALE = 12;

    /** Extra digits used while dividing so round-trips stay stable. */
    private const CONVERSION_CALC_SCALE = 24;

    /**
     * Snap near-integer noise from truncated legacy 6-dp factors (e.g. 12.000048 → 12).
     */
    private const CONVERSION_INTEGER_SNAP = '0.0001';

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Item $item, array $data): ItemUom
    {
        return DB::transaction(function () use ($item, $data): ItemUom {
            $item->refresh();
            $uom = UnitOfMeasurement::query()->findOrFail((int) $data['uom_id']);

            if (Currency::getPrimary() === null) {
                abort(422, 'Set a primary currency before adding item unit prices.', ['X-Error-Code' => 'PRIMARY_CURRENCY_REQUIRED']);
            }

            $this->assertUomInItemUnitGroup($item, $uom);

            if (ItemUom::query()
                ->where('item_id', $item->id)
                ->where('uom_id', $uom->id)
                ->exists()) {
                abort(422, 'This unit already exists for the item.', ['X-Error-Code' => 'ITEM_UOM_ALREADY_EXISTS']);
            }

            $hasBase = $this->itemHasBase($item);

            if (! $hasBase) {
                $isBase = true;
            } else {
                $isBase = (bool) ($data['is_base'] ?? false);
                if ($isBase) {
                    abort(422, 'Item already has a base unit. Edit the existing base unit row instead.', ['X-Error-Code' => 'ITEM_BASE_UOM_ALREADY_SET']);
                }
            }

            $conversionFactor = $isBase
                ? $this->identityConversionFactor()
                : $this->normalizeConversionFactor($data['conversion_factor']);

            if ($isBase) {
                $this->assertBaseConversionFactor($conversionFactor);
            }

            $row = ItemUom::query()->create([
                'item_id' => $item->id,
                'uom_id' => $uom->id,
                'conversion_factor' => $conversionFactor,
                'selling_price' => $this->normalizeOptionalPrice($data['selling_price'] ?? null),
                'cost_price' => CostVisibility::allowed() ? $this->normalizeOptionalPrice($data['cost_price'] ?? null) : null,
                'is_base' => $isBase,
                'is_default_sale' => (bool) ($data['is_default_sale'] ?? $isBase),
                'is_default_purchase' => (bool) ($data['is_default_purchase'] ?? $isBase),
            ]);

            if (array_key_exists('barcode', $data)) {
                $this->saveUnitBarcode($item, $row, $data['barcode']);
            }

            if ($row->is_base) {
                $this->syncItemBaseUom($item, $uom);
                $this->clearOtherBaseFlags($item->id, $row->id);
            }
            if ($row->is_default_sale) {
                $this->clearOtherDefaultSaleFlags($item->id, $row->id);
            }
            if ($row->is_default_purchase) {
                $this->clearOtherDefaultPurchaseFlags($item->id, $row->id);
            }

            $this->history->recordItemUom($row, null, PriceHistoryRecorder::contextFrom($data));

            return $row->load(['uom']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Item $item, ItemUom $itemUom, array $data): ItemUom
    {
        if ((string) $itemUom->item_id !== (string) $item->id) {
            abort(404);
        }

        return DB::transaction(function () use ($item, $itemUom, $data): ItemUom {
            $item->refresh();
            $before = [];
            foreach (PriceField::itemUomValues() as $field) {
                $before[$field] = $itemUom->getAttribute($field);
            }

            $isBase = array_key_exists('is_base', $data) ? (bool) $data['is_base'] : (bool) $itemUom->is_base;
            $conversionFactor = array_key_exists('conversion_factor', $data)
                ? $this->normalizeConversionFactor($data['conversion_factor'])
                : $this->conversionFactorToString($itemUom->conversion_factor);

            $uom = UnitOfMeasurement::query()->findOrFail((int) $itemUom->uom_id);
            $needsRebase = $isBase && (
                ! $itemUom->is_base
                || ($item->base_uom_id !== null && (int) $item->base_uom_id !== (int) $uom->id)
            );

            if ($isBase) {
                if ($needsRebase) {
                    // Rebase from the row's stored factor (physical size vs current base), then force identity.
                    $this->rebaseItemUomsToNewBase($item, $itemUom);
                    $conversionFactor = $this->identityConversionFactor();
                    $itemUom->refresh();
                } else {
                    $this->assertBaseConversionFactor($conversionFactor);
                    $this->syncItemBaseUom($item, $uom);
                    $conversionFactor = $this->identityConversionFactor();
                }
            } elseif ($itemUom->is_base && array_key_exists('is_base', $data) && ! $data['is_base']) {
                abort(422, 'Base unit of measurement cannot be detached.', ['X-Error-Code' => 'ITEM_BASE_UOM_DETACH_FORBIDDEN']);
            }

            $itemUom->update([
                'conversion_factor' => $conversionFactor,
                'selling_price' => array_key_exists('selling_price', $data)
                    ? $this->normalizeOptionalPrice($data['selling_price'])
                    : $itemUom->selling_price,
                // A role that cannot see costs cannot change them either (its form never had the value).
                'cost_price' => array_key_exists('cost_price', $data) && CostVisibility::allowed()
                    ? $this->normalizeOptionalPrice($data['cost_price'])
                    : $itemUom->cost_price,
                'is_base' => $isBase,
                'is_default_sale' => array_key_exists('is_default_sale', $data)
                    ? (bool) $data['is_default_sale']
                    : $itemUom->is_default_sale,
                'is_default_purchase' => array_key_exists('is_default_purchase', $data)
                    ? (bool) $data['is_default_purchase']
                    : $itemUom->is_default_purchase,
            ]);

            if (array_key_exists('barcode', $data)) {
                $this->saveUnitBarcode($item, $itemUom, $data['barcode']);
            }

            $itemUom->refresh();

            if ($itemUom->is_base) {
                $this->clearOtherBaseFlags($item->id, $itemUom->id);
            }
            if ($itemUom->is_default_sale) {
                $this->clearOtherDefaultSaleFlags($item->id, $itemUom->id);
            }
            if ($itemUom->is_default_purchase) {
                $this->clearOtherDefaultPurchaseFlags($item->id, $itemUom->id);
            }

            $this->history->recordItemUom($itemUom, $before, PriceHistoryRecorder::contextFrom($data));

            return $itemUom->load(['uom']);
        });
    }

    public function delete(Item $item, ItemUom $itemUom): void
    {
        if ((string) $itemUom->item_id !== (string) $item->id) {
            abort(404);
        }

        if ($itemUom->is_base) {
            abort(422, 'Cannot delete the base unit of measurement row.', ['X-Error-Code' => 'ITEM_BASE_UOM_DELETE_FORBIDDEN']);
        }

        $itemUom->delete();
    }

    /**
     * @return Collection<int, ItemUom>
     */
    public function listForItem(Item $item): Collection
    {
        return ItemUom::query()
            ->where('item_id', $item->id)
            ->with(['uom:id,code,name,unit_group_id', 'primaryBarcode:id,item_uom_id,barcode,is_primary'])
            ->orderByDesc('is_base')
            ->orderBy('id')
            ->get();
    }

    private function itemHasBase(Item $item): bool
    {
        if ($item->base_uom_id !== null) {
            return true;
        }

        return ItemUom::query()
            ->where('item_id', $item->id)
            ->where('is_base', true)
            ->exists();
    }

    private function syncItemBaseUom(Item $item, UnitOfMeasurement $uom): void
    {
        $this->assertUomInItemUnitGroup($item, $uom);
        $item->update(['base_uom_id' => $uom->id]);
    }

    /**
     * Promote an existing item-UOM row to base and rescale every conversion factor so
     * physical quantities stay equivalent: new_factor = old_factor / old_factor_of_new_base.
     */
    private function rebaseItemUomsToNewBase(Item $item, ItemUom $newBaseRow): void
    {
        $uom = UnitOfMeasurement::query()->findOrFail((int) $newBaseRow->uom_id);
        $this->assertUomInItemUnitGroup($item, $uom);

        $divisor = $this->conversionFactorToString($newBaseRow->conversion_factor);
        if (bccomp($divisor, '0', self::CONVERSION_CALC_SCALE) !== 1) {
            abort(422, 'Cannot change base unit: the new base conversion factor must be greater than zero.', [
                'X-Error-Code' => 'ITEM_BASE_UOM_REBASE_INVALID_FACTOR',
            ]);
        }

        $rows = ItemUom::query()
            ->where('item_id', $item->id)
            ->lockForUpdate()
            ->get();

        foreach ($rows as $row) {
            if ((int) $row->id === (int) $newBaseRow->id) {
                $row->update([
                    'conversion_factor' => $this->identityConversionFactor(),
                    'is_base' => true,
                ]);

                continue;
            }

            $oldFactor = $this->conversionFactorToString($row->conversion_factor);
            $row->update([
                'conversion_factor' => $this->divideConversionFactors($oldFactor, $divisor),
                'is_base' => false,
            ]);
        }

        $item->update(['base_uom_id' => $uom->id]);
    }

    private function identityConversionFactor(): string
    {
        return bcadd('1', '0', self::CONVERSION_SCALE);
    }

    private function normalizeConversionFactor(mixed $value): string
    {
        return $this->finalizeConversionFactor($this->conversionFactorToString($value));
    }

    private function conversionFactorToString(mixed $value): string
    {
        if ($value === null || $value === '') {
            return $this->identityConversionFactor();
        }

        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '' || ! is_numeric($trimmed)) {
                abort(422, 'Conversion factor must be a positive number.', [
                    'X-Error-Code' => 'ITEM_BASE_UOM_REBASE_INVALID_FACTOR',
                ]);
            }

            return $trimmed;
        }

        if (is_int($value)) {
            return (string) $value;
        }

        if (is_float($value)) {
            // Avoid scientific notation; keep enough digits for decimal:12 storage.
            return rtrim(rtrim(sprintf('%.14F', $value), '0'), '.') ?: '0';
        }

        $asString = trim((string) $value);
        if ($asString === '' || ! is_numeric($asString)) {
            abort(422, 'Conversion factor must be a positive number.', [
                'X-Error-Code' => 'ITEM_BASE_UOM_REBASE_INVALID_FACTOR',
            ]);
        }

        return $asString;
    }

    private function divideConversionFactors(string $numerator, string $denominator): string
    {
        $quotient = bcdiv($numerator, $denominator, self::CONVERSION_CALC_SCALE);

        return $this->finalizeConversionFactor($quotient);
    }

    /**
     * Round half-up to storage scale, then snap tiny integer noise from prior 6-dp truncation.
     */
    private function finalizeConversionFactor(string $value): string
    {
        $rounded = $this->bcRoundHalfUp($value, self::CONVERSION_SCALE);
        $nearestInt = $this->bcRoundHalfUp($rounded, 0);
        $distance = $this->bcAbs(bcsub($rounded, $nearestInt, self::CONVERSION_CALC_SCALE));

        if (bccomp($distance, self::CONVERSION_INTEGER_SNAP, self::CONVERSION_CALC_SCALE) <= 0
            && bccomp($nearestInt, '0', 0) === 1) {
            return bcadd($nearestInt, '0', self::CONVERSION_SCALE);
        }

        return $rounded;
    }

    private function bcRoundHalfUp(string $value, int $scale): string
    {
        if (bccomp($value, '0', self::CONVERSION_CALC_SCALE) < 0) {
            return bcmul(
                $this->bcRoundHalfUp(bcmul($value, '-1', self::CONVERSION_CALC_SCALE), $scale),
                '-1',
                $scale
            );
        }

        $half = $scale > 0
            ? '0.'.str_repeat('0', $scale).'5'
            : '0.5';

        return bcadd($value, $half, $scale);
    }

    private function bcAbs(string $value): string
    {
        return bccomp($value, '0', self::CONVERSION_CALC_SCALE) < 0
            ? bcmul($value, '-1', self::CONVERSION_CALC_SCALE)
            : $value;
    }

    private function assertBaseConversionFactor(string $conversionFactor): void
    {
        if (bccomp($conversionFactor, '1', self::CONVERSION_SCALE) !== 0) {
            abort(422, 'Base unit conversion factor must be 1.', ['X-Error-Code' => 'ITEM_BASE_UOM_INVALID_CONVERSION']);
        }
    }

    private function assertUomInItemUnitGroup(Item $item, UnitOfMeasurement $uom): void
    {
        if ($item->unit_group_id === null) {
            abort(422, 'Item unit group is missing.', ['X-Error-Code' => 'ITEM_UNIT_GROUP_REQUIRED']);
        }

        if ((int) $uom->unit_group_id !== (int) $item->unit_group_id) {
            abort(422, 'Unit of measurement must belong to the item unit group.', ['X-Error-Code' => 'ITEM_UOM_UNIT_GROUP_MISMATCH']);
        }
    }

    private function clearOtherBaseFlags(string $itemId, int $exceptId): void
    {
        ItemUom::query()
            ->where('item_id', $itemId)
            ->where('id', '!=', $exceptId)
            ->update(['is_base' => false]);
    }

    private function clearOtherDefaultSaleFlags(string $itemId, int $exceptId): void
    {
        ItemUom::query()
            ->where('item_id', $itemId)
            ->where('id', '!=', $exceptId)
            ->update(['is_default_sale' => false]);
    }

    private function clearOtherDefaultPurchaseFlags(string $itemId, int $exceptId): void
    {
        ItemUom::query()
            ->where('item_id', $itemId)
            ->where('id', '!=', $exceptId)
            ->update(['is_default_purchase' => false]);
    }

    /**
     * The barcode typed on the unit row is the unit's barcode in item_barcodes: set, changed, or (empty) removed.
     */
    private function saveUnitBarcode(Item $item, ItemUom $itemUom, mixed $value): void
    {
        $barcode = $this->normalizeBarcode($value);
        $current = ItemBarcode::query()->where('item_uom_id', $itemUom->id)->orderByDesc('is_primary')->orderBy('id')->first();
        if ($barcode === null) {
            $current?->delete();

            return;
        }
        if ($current !== null) {
            if ($current->barcode !== $barcode) {
                $current->update(['barcode' => $barcode]);
            }

            return;
        }
        ItemBarcode::query()->create([
            'item_id' => $item->id,
            'item_uom_id' => $itemUom->id,
            'barcode' => $barcode,
            // The item's first barcode is its primary one.
            'is_primary' => ! ItemBarcode::query()->where('item_id', $item->id)->exists(),
        ]);
    }

    private function normalizeBarcode(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $normalized = trim((string) $value);

        return $normalized === '' ? null : $normalized;
    }

    private function normalizeOptionalPrice(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return PriceMath::normalize($value);
    }
}
