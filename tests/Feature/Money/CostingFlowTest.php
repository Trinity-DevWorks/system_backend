<?php

declare(strict_types=1);

namespace Tests\Feature\Money;

use App\Modules\Accounting\Enums\AccountRole;
use App\Modules\Inventory\Item\Models\ItemUom;
use PHPUnit\Framework\Attributes\DataProvider;

/** The everyday flow, for every costing method. */
class CostingFlowTest extends MoneyTestCase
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

    /** FIFO and actual share the same code, so the rest of the tests run FIFO only. */
    public static function allMethods(): array
    {
        return [...self::methods(), 'actual' => ['actual']];
    }

    #[DataProvider('allMethods')]
    public function test_receive_sell_return_and_reverse(string $method): void
    {
        $this->costing($method);

        // Cost 1.00 = the item's cost price, so every method gives the same numbers.
        $receipt = $this->receive(10, 1);
        $this->assertStock(10, 10);
        $this->assertAccount(-10, AccountRole::GoodsReceivedNotInvoiced);

        $invoice = $this->sell(4, 10);
        $this->assertStock(6, 6);
        $this->assertAccount(4, AccountRole::CostOfGoodsSold);
        $this->assertAccount(-40, AccountRole::SalesRevenue);
        $this->assertAccount(-4.4, AccountRole::VatOutput);
        $this->assertAccount(44.4, AccountRole::Receivable);

        $note = $this->creditNote($invoice, 1);
        $this->assertStock(7, 7);
        $this->assertAccount(3, AccountRole::CostOfGoodsSold);
        $this->assertAccount(33.3, AccountRole::Receivable);

        $this->reverse('sales-credit-notes', $note['id'])->assertOk();
        $this->assertStock(6, 6);
        $this->reverse('sales-invoices', $invoice['id'])->assertOk();
        $this->assertStock(10, 10);
        $this->reverse('stock/goods-receipts', $receipt['id'])->assertOk();
        $this->assertStock(0, 0);

        foreach ([
            AccountRole::Inventory, AccountRole::CostOfGoodsSold, AccountRole::SalesRevenue, AccountRole::SalesReturns,
            AccountRole::VatOutput, AccountRole::Receivable, AccountRole::GoodsReceivedNotInvoiced,
        ] as $role) {
            $this->assertAccount(0, $role);
        }
    }

    #[DataProvider('methods')]
    public function test_receipts_at_different_costs(string $method): void
    {
        $this->costing($method);
        $this->receive(10, 1);
        $this->receive(10, 3);
        $this->sell(15, 10);

        // Average: 15 x 2.00. FIFO: 10 x 1.00 + 5 x 3.00. Standard: the item's cost price.
        match ($method) {
            'moving_average' => $this->assertStock(5, 10),
            'fifo', 'actual' => $this->assertStock(5, 15),
            default => $this->assertStock(5, 5),
        };
    }

    #[DataProvider('methods')]
    public function test_reversing_a_receipt_after_part_of_the_stock_was_sold(string $method): void
    {
        $this->costing($method);
        $this->receive(10, 1);
        $second = $this->receive(10, 3);
        $this->sell(8, 10);

        // 12 left; taking back 10 that came at 3.00 must not leave stock and the Inventory account apart.
        $this->reverse('stock/goods-receipts', $second['id'])->assertOk();
        if ($method === 'moving_average') {
            // The 8 sold took 16.00 at the average; the 2 left keep that average.
            $this->assertStock(2, 4);
            $this->assertAccount(6, AccountRole::CostOfGoodsSold);
        }
    }

    #[DataProvider('methods')]
    public function test_reversing_a_receipt_when_the_rest_is_exactly_gone(string $method): void
    {
        $this->costing($method);
        $first = $this->receive(10, 1);
        $this->receive(10, 3);
        $this->sell(10, 10);

        // Average: nothing is left after it, so nothing may be left in the Inventory account. FIFO refuses: it was sold.
        $response = $this->reverse('stock/goods-receipts', $first['id']);
        if (in_array($method, ['fifo', 'actual'], true)) {
            $response->assertStatus(422)->assertJsonPath('code', 'DOCUMENT_REVERSE_STOCK_CONSUMED');
            $this->assertStock(10, 30);
        } else {
            $response->assertOk();
            $this->assertStock(0, 0);
        }
    }

    public function test_changing_the_standard_cost_between_receipts(): void
    {
        $this->costing('standard');
        $this->receive(10, 1);
        $this->tenant->run(fn () => ItemUom::query()->where('item_id', $this->ids['item'])->update(['cost_price' => 2]));
        $this->receive(5, 2);
        $this->assertStock(15, 30);
        $this->sell(15, 10);
        $this->assertStock(0, 0);
    }

    #[DataProvider('methods')]
    public function test_reversing_a_revaluation_after_more_stock_came_in_and_some_was_sold(string $method): void
    {
        $this->costing($method);
        $this->receive(10, 1);
        $revaluation = $this->createAndPost('stock/revaluations', [
            'warehouse_id' => $this->ids['wh_a'],
            'revaluation_date' => self::DATE,
            'lines' => [['item_id' => $this->ids['item'], 'new_unit_cost' => 2]],
        ]);
        if ($method !== 'standard') {
            $this->assertStock(10, 20);
        }
        $this->receive(5, 3);
        $this->sell(12, 10);
        $this->reverse('stock/revaluations', $revaluation['id'])->assertOk();
    }

    #[DataProvider('methods')]
    public function test_reversing_a_sale_that_used_two_receipts_restores_its_cost(string $method): void
    {
        $this->costing($method);
        $this->receive(10, 1);
        $this->receive(10, 3);
        $invoice = $this->sell(15, 10);
        $this->reverse('sales-invoices', $invoice['id'])->assertOk();

        $this->assertStock(20, $method === 'standard' ? 20 : 40);
        $this->assertAccount(0, AccountRole::CostOfGoodsSold);
    }

    #[DataProvider('methods')]
    public function test_thirds_never_lose_a_cent(string $method): void
    {
        $this->costing($method);
        $this->receive(3, 3.333333);
        $this->receive(7, 1.111111);
        $invoice = $this->sell(3, 10);
        $this->sell(3, 10);
        $this->creditNote($invoice, 1);
        $this->sell(5, 10);

        $this->assertStock(0, 0);
    }
}
