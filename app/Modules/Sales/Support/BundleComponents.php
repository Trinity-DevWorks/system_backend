<?php

declare(strict_types=1);

namespace App\Modules\Sales\Support;

use App\Modules\Inventory\Item\Models\BundleItem;
use App\Modules\Inventory\Item\Models\Item;
use App\Modules\Inventory\Stock\Models\InventoryLot;
use App\Modules\Inventory\Stock\Services\InventorySerialService;
use App\Support\Decimal;

/**
 * A bundle has no stock of its own: selling, delivering or returning it moves its components. Components that track
 * lots or serials are picked on the document line and kept in its `components` column, one row per lot:
 * `{item_id, name, lot_id, lot_number, quantity (base units), serial_numbers}`.
 */
final class BundleComponents
{
    /**
     * Components that move stock, with the base quantity in one bundle.
     *
     * @return list<array{item: Item, quantity: string}>
     */
    public static function stocked(Item $bundle): array
    {
        $out = [];
        foreach (BundleItem::query()->where('bundle_item_id', $bundle->id)->with('childItem')->orderBy('id')->get() as $row) {
            $child = $row->childItem;
            if (! $child instanceof Item || ! $child->track_inventory) {
                continue;
            }
            $id = (string) $child->id;
            $out[$id] = ['item' => $child, 'quantity' => Decimal::add($out[$id]['quantity'] ?? '0', $row->quantity, 6)];
        }

        return array_values($out);
    }

    public static function assertHasComponents(Item $bundle): void
    {
        if (! BundleItem::query()->where('bundle_item_id', $bundle->id)->exists()) {
            abort(422, 'Bundle has no components.', ['X-Error-Code' => 'SALES_INVOICE_BUNDLE_EMPTY']);
        }
    }

    /**
     * What the screens ask for: the components with lots or serials.
     *
     * @return list<array{item_id: string, item_code: ?string, name: string, quantity: string, track_lots: bool, track_serials: bool}>
     */
    public static function toPick(Item $bundle): array
    {
        $out = [];
        foreach (self::stocked($bundle) as $component) {
            $item = $component['item'];
            if (self::isTracked($item)) {
                $out[] = [
                    'item_id' => (string) $item->id,
                    'item_code' => $item->item_code,
                    'name' => (string) $item->name,
                    'quantity' => $component['quantity'],
                    'track_lots' => (bool) $item->track_lots,
                    'track_serials' => (bool) $item->track_serials,
                ];
            }
        }

        return $out;
    }

    /**
     * Picked lots and serials for a draft line (null when nothing has to be picked). A draft may be incomplete;
     * posting needs everything (see `resolve`).
     *
     * @return list<array<string, mixed>>|null
     */
    public static function forLine(Item $bundle, mixed $input, string $baseQuantity, int $lineNumber): ?array
    {
        $byItem = [];
        foreach (is_array($input) ? $input : [] as $row) {
            if (is_array($row)) {
                $byItem[(string) ($row['item_id'] ?? '')][] = $row;
            }
        }

        $out = [];
        $any = false;
        foreach (self::stocked($bundle) as $component) {
            $item = $component['item'];
            $rows = $byItem[(string) $item->id] ?? [];
            unset($byItem[(string) $item->id]);
            if (! self::isTracked($item)) {
                continue;
            }
            $any = true;
            $needed = Decimal::mul($baseQuantity, $component['quantity'], 6);
            array_push($out, ...($item->track_lots
                ? self::lotRows($bundle, $item, $rows, $needed, $lineNumber)
                : [self::row($item, null, $needed, self::serials($item, $rows[0]['serial_numbers'] ?? null, $needed, $lineNumber))]));
        }
        if ($byItem !== []) {
            abort(422, sprintf('Line %d: "%s" has a component that is not part of it.', $lineNumber, $bundle->name), [
                'X-Error-Code' => 'BUNDLE_COMPONENT_UNKNOWN',
                'X-Error-Params' => (string) json_encode(['line' => $lineNumber, 'bundle' => $bundle->name]),
            ]);
        }

        return $any ? $out : null;
    }

    /**
     * Every component movement of a line at posting, with its lot and serials. Lots must cover the full quantity;
     * serials are checked when the movement is posted.
     *
     * @param  list<array<string, mixed>>|null  $picked
     * @return list<array{item: Item, quantity: string, lot_id: ?int, serial_numbers: list<string>|null}>
     */
    public static function resolve(Item $bundle, ?array $picked, string $baseQuantity): array
    {
        $out = [];
        foreach (self::stocked($bundle) as $component) {
            $item = $component['item'];
            $needed = Decimal::mul($baseQuantity, $component['quantity'], 6);
            $rows = array_values(array_filter($picked ?? [], fn (array $row): bool => (string) ($row['item_id'] ?? '') === (string) $item->id));

            if (! $item->track_lots) {
                $out[] = [
                    'item' => $item,
                    'quantity' => $needed,
                    'lot_id' => null,
                    'serial_numbers' => $item->track_serials ? array_values((array) ($rows[0]['serial_numbers'] ?? [])) : null,
                ];

                continue;
            }

            $rows = array_values(array_filter($rows, fn (array $row): bool => ($row['lot_id'] ?? null) !== null));
            $total = '0';
            foreach ($rows as $row) {
                $quantity = count($rows) === 1 ? $needed : Decimal::round($row['quantity'] ?? '0', 6);
                $total = Decimal::add($total, $quantity, 6);
                $out[] = [
                    'item' => $item,
                    'quantity' => $quantity,
                    'lot_id' => (int) $row['lot_id'],
                    'serial_numbers' => $item->track_serials ? array_values((array) ($row['serial_numbers'] ?? [])) : null,
                ];
            }
            if (Decimal::cmp($total, $needed, 6) !== 0) {
                self::failLots($bundle, $item, $needed, $total);
            }
        }

        return $out;
    }

    /**
     * Lots and serials coming back on a return line: only what was sold on the source line. Nothing chosen on a
     * full return, or only one lot sold, means the same ones.
     *
     * @param  list<array<string, mixed>>|null  $sold
     * @return list<array<string, mixed>>|null
     */
    public static function forReturn(Item $bundle, ?array $sold, mixed $input, string $baseQuantity, string $soldBaseQuantity): ?array
    {
        $sold ??= [];
        if (! is_array($input)) {
            $full = Decimal::cmp($baseQuantity, $soldBaseQuantity, 6) === 0;
            $input = $full ? $sold : array_map(fn (array $row): array => [...$row, 'serial_numbers' => []], array_filter(
                $sold,
                fn (array $row): bool => count(array_filter($sold, fn (array $other): bool => $other['item_id'] === $row['item_id'])) === 1,
            ));
        }
        $chosen = self::forLine($bundle, $input, $baseQuantity, 1);

        foreach ($chosen ?? [] as $row) {
            $source = array_filter($sold, fn (array $s): bool => (string) $s['item_id'] === $row['item_id'] && ($s['lot_id'] ?? null) === $row['lot_id']);
            if ($row['lot_id'] !== null && $source === []) {
                abort(422, sprintf('Lot %s of "%s" was not sold on this invoice line.', $row['lot_number'], $row['name']), [
                    'X-Error-Code' => 'BUNDLE_COMPONENT_LOT_NOT_SOLD',
                    'X-Error-Params' => (string) json_encode(['lot' => $row['lot_number'], 'item' => $row['name']]),
                ]);
            }
            $serials = array_merge([], ...array_map(fn (array $s): array => (array) ($s['serial_numbers'] ?? []), array_values($source)));
            InventorySerialService::assertSubset($serials, (array) $row['serial_numbers'], (string) $row['name']);
        }

        return $chosen;
    }

    private static function isTracked(Item $item): bool
    {
        return $item->track_lots || $item->track_serials;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private static function lotRows(Item $bundle, Item $item, array $rows, string $needed, int $lineNumber): array
    {
        $rows = array_values(array_filter($rows, fn (array $row): bool => ($row['lot_id'] ?? null) !== null && $row['lot_id'] !== ''));
        $out = [];
        $total = '0';
        foreach ($rows as $row) {
            $lot = InventoryLot::query()->find((int) $row['lot_id']);
            if ($lot === null || (string) $lot->item_id !== (string) $item->id || isset($out[$lot->id])) {
                abort(422, sprintf('Line %d: choose valid lots for "%s".', $lineNumber, $item->name), [
                    'X-Error-Code' => 'BUNDLE_COMPONENT_LOT_INVALID',
                    'X-Error-Params' => (string) json_encode(['line' => $lineNumber, 'item' => $item->name]),
                ]);
            }
            $quantity = count($rows) === 1 ? $needed : Decimal::round($row['quantity'] ?? '0', 6);
            $total = Decimal::add($total, $quantity, 6);
            $out[$lot->id] = self::row($item, $lot, $quantity, self::serials($item, $row['serial_numbers'] ?? null, $quantity, $lineNumber));
        }
        if (Decimal::cmp($total, $needed, 6) > 0) {
            self::failLots($bundle, $item, $needed, $total);
        }

        return array_values($out);
    }

    /** @return list<string> */
    private static function serials(Item $item, mixed $input, string $quantity, int $lineNumber): array
    {
        return app(InventorySerialService::class)->forLine($item, $input, $quantity, $lineNumber) ?? [];
    }

    /**
     * @param  list<string>  $serials
     * @return array{item_id: string, name: string, lot_id: ?int, lot_number: ?string, quantity: string, serial_numbers: list<string>}
     */
    private static function row(Item $item, ?InventoryLot $lot, string $quantity, array $serials): array
    {
        return [
            'item_id' => (string) $item->id,
            'name' => (string) $item->name,
            'lot_id' => $lot !== null ? (int) $lot->id : null,
            'lot_number' => $lot?->lot_number,
            'quantity' => $quantity,
            'serial_numbers' => $serials,
        ];
    }

    private static function trim(string $quantity): string
    {
        return str_contains($quantity, '.') ? rtrim(rtrim($quantity, '0'), '.') : $quantity;
    }

    private static function failLots(Item $bundle, Item $item, string $needed, string $picked): never
    {
        abort(422, sprintf('Choose lots for %s of "%s" in "%s" (%s chosen).', self::trim($needed), $item->name, $bundle->name, self::trim($picked)), [
            'X-Error-Code' => 'BUNDLE_COMPONENT_LOTS_INCOMPLETE',
            'X-Error-Params' => (string) json_encode([
                'item' => $item->name, 'bundle' => $bundle->name, 'needed' => self::trim($needed), 'picked' => self::trim($picked),
            ]),
        ]);
    }
}
