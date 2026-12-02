<?php

declare(strict_types=1);

namespace Tests\Feature\Money;

use App\Modules\Accounting\Enums\AccountRole;
use App\Modules\Inventory\Item\Models\Item;
use App\Modules\Inventory\Item\Models\Recipe;
use App\Modules\Inventory\Item\Models\RecipeItem;
use App\Modules\Inventory\Item\Support\RecipeRules;
use App\Modules\Inventory\ItemType\Models\ItemType;
use PHPUnit\Framework\Attributes\DataProvider;

/** Opening stock, adjustments, counts, transfers and production. */
class StockDocumentsTest extends MoneyTestCase
{
    /** @return array<string, array{string}> */
    public static function methods(): array
    {
        return [
            'moving average' => ['moving_average'],
            'fifo' => ['fifo'],
            'standard' => ['standard'],
        ];
    }

    #[DataProvider('methods')]
    public function test_opening_stock_and_its_reversal(string $method): void
    {
        $this->costing($method);
        $opening = $this->opening(10, 1);
        $this->assertStock(10, 10);
        $this->assertAccount(-10, AccountRole::OpeningBalanceEquity);
        $this->reverse('stock/opening-stocks', $opening['id'])->assertOk();
        $this->assertStock(0, 0);
        $this->assertAccount(0, AccountRole::OpeningBalanceEquity);
    }

    #[DataProvider('methods')]
    public function test_adjustments_and_their_reversals(string $method): void
    {
        $this->costing($method);
        $this->opening(10, 1);
        $out = $this->adjust(-3);
        $this->assertStock(7, 7);
        $this->assertAccount(3, AccountRole::InventoryShortage);
        $in = $this->adjust(2, 1);
        $this->assertStock(9, 9);
        $this->reverse('stock/adjustments', $out['id'])->assertOk();
        $this->reverse('stock/adjustments', $in['id'])->assertOk();
        $this->assertStock(10, 10);
        $this->assertAccount(0, AccountRole::InventoryShortage);
        $this->assertAccount(0, AccountRole::InventorySurplus);
    }

    #[DataProvider('methods')]
    public function test_counts_up_and_down_and_reversal(string $method): void
    {
        $this->costing($method);
        $this->opening(10, 1);
        $down = $this->countStock(8);
        $this->assertStock(8, 8);
        $this->reverse('stock/stock-counts', $down['id'])->assertOk();
        $this->assertStock(10, 10);
        $this->countStock(12, 1);
        $this->assertStock(12, 12);
    }

    #[DataProvider('methods')]
    public function test_transfer_moves_value_between_warehouses(string $method): void
    {
        $this->costing($method);
        $this->receive(10, 1);
        $this->receive(10, 3);
        $this->transfer(15);
        $left = ['moving_average' => 10, 'fifo' => 15, 'actual' => 15, 'standard' => 5][$method];
        $total = $method === 'standard' ? 20 : 40;
        $this->assertStock(5, $left);
        $this->assertStock(15, $total - $left, 'item', 'wh_b');
        $this->assertAccount(0, AccountRole::CostOfGoodsSold);
    }

    #[DataProvider('methods')]
    public function test_production_uses_ingredients_and_values_the_output(string $method): void
    {
        $this->costing($method);
        $this->makeRecipe();
        $this->opening(10, 1);
        $production = $this->produce(2);
        // 2 made from 3 each: 6 ingredients used.
        $this->assertStock(4, 4);
        if ($method !== 'standard') {
            $this->assertStock(2, 6, 'item2');
        }
        $this->reverse('stock/productions', $production['id'])->assertOk();
        $this->assertStock(10, 10);
        $this->assertStock(0, 0, 'item2');
    }

    #[DataProvider('methods')]
    public function test_production_fills_negative_stock(string $method): void
    {
        $this->costing($method);
        $this->allowNegative();
        $this->makeRecipe();
        $this->opening(10, 1);
        $this->sell(1, 10, 'item2');
        $production = $this->produce(2);
        if ($method !== 'standard') {
            $this->assertStock(1, 3, 'item2');
            // Sold at 1.00 (cost price), really cost 3.00.
            $this->assertAccount(3, AccountRole::CostOfGoodsSold);
        }
        $this->reverse('stock/productions', $production['id'])->assertOk();
        $this->assertStock(-1, -1, 'item2');
        $this->assertAccount(1, AccountRole::CostOfGoodsSold);
    }

    private function produce(float $quantity): array
    {
        return $this->createAndPost('stock/productions', [
            'warehouse_id' => $this->ids['wh_a'],
            'item_id' => $this->ids['item2'],
            'quantity' => $quantity,
            'production_date' => self::DATE,
        ]);
    }

    /** item2 is produced from 3 x item. */
    private function makeRecipe(): void
    {
        $this->tenant->run(function (): void {
            Item::query()->whereKey($this->ids['item2'])->firstOrFail()
                ->update(['item_type_id' => ItemType::query()->where('code', RecipeRules::PRODUCE_TYPE_CODE)->valueOrFail('id')]);
            $recipe = Recipe::query()->create(['item_id' => $this->ids['item2'], 'yield_quantity' => 1, 'uom_id' => $this->ids['uom']]);
            RecipeItem::query()->create(['recipe_id' => $recipe->id, 'item_id' => $this->ids['item'], 'quantity' => 3, 'uom_id' => $this->ids['uom']]);
        });
    }
}
