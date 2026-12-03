<?php

declare(strict_types=1);

namespace Tests\Feature\Money;

use App\Modules\Accounting\Enums\AccountRole;
use App\Modules\Sales\SalesInvoice\Models\SalesInvoice;
use App\Modules\Warehouse\Models\Warehouse;
use PHPUnit\Framework\Attributes\DataProvider;

/** Selling below zero: last known cost, then a cost correction when goods arrive. */
class NegativeStockTest extends MoneyTestCase
{
    /** @return array<string, array{string}> */
    public static function methods(): array
    {
        return ['moving average' => ['moving_average'], 'fifo' => ['fifo']];
    }

    public function test_who_decides_item_then_warehouse_then_company(): void
    {
        $this->assertBlocked();
        $this->warehouseRule('allow');
        $this->sell(1);
        $this->item('item', ['negative_stock' => 'never']);
        $this->assertBlocked();
        $this->warehouseRule('block');
        $this->item('item', ['negative_stock' => 'allow']);
        $this->sell(1);
        $this->item('item', ['negative_stock' => null]);
        $this->allowNegative();
        $this->assertBlocked();
        $this->warehouseRule(null);
        $this->sell(1);
        $this->assertStock(-3, -3);
    }

    #[DataProvider('methods')]
    public function test_a_failed_post_leaves_nothing_behind(string $method): void
    {
        $this->costing($method);
        $this->assertBlocked();
        $this->assertStock(0, 0);
        $this->assertAccount(0, AccountRole::SalesRevenue);
        $this->assertSame(0, $this->tenant->run(fn (): int => SalesInvoice::query()->count()));
    }

    #[DataProvider('methods')]
    public function test_goods_receipt_corrects_the_cost(string $method): void
    {
        $this->sellFiveBelowZero($method);
        $receipt = $this->receive(10, 1.2);
        $this->assertStock(5, 6);
        $this->assertAccount(6, AccountRole::CostOfGoodsSold);
        $this->assertAccount(-12, AccountRole::GoodsReceivedNotInvoiced);

        $this->reverse('stock/goods-receipts', $receipt['id'])->assertOk();
        $this->assertStock(-5, -5);
        $this->assertAccount(5, AccountRole::CostOfGoodsSold);
    }

    #[DataProvider('methods')]
    public function test_a_receipt_that_only_fills_part_of_it(string $method): void
    {
        $this->sellFiveBelowZero($method);
        $this->receive(2, 2);
        $this->assertStock(-3, -3);
        $this->assertAccount(7, AccountRole::CostOfGoodsSold);
        $this->receive(3, 0.5);
        $this->assertStock(0, 0);
        $this->assertAccount(5.5, AccountRole::CostOfGoodsSold);
    }

    #[DataProvider('methods')]
    public function test_purchase_invoice_corrects_the_cost(string $method): void
    {
        $this->sellFiveBelowZero($method);
        $this->purchase(10, 1.2);
        $this->assertStock(5, 6);
        $this->assertAccount(6, AccountRole::CostOfGoodsSold);
    }

    #[DataProvider('methods')]
    public function test_opening_stock_adjustment_and_count_correct_the_cost(string $method): void
    {
        $this->sellFiveBelowZero($method);
        $this->opening(1, 2);
        $this->assertStock(-4, -4);
        $this->adjust(1, 2);
        $this->assertStock(-3, -3);
        $this->assertAccount(7, AccountRole::CostOfGoodsSold);
        // Counted 2: 5 units come in, 3 of them fill the hole.
        $this->countStock(2, 2);
        $this->assertStock(2, 4);
        $this->assertAccount(10, AccountRole::CostOfGoodsSold);
    }

    #[DataProvider('methods')]
    public function test_arriving_transfer_corrects_the_cost(string $method): void
    {
        $this->sellFiveBelowZero($method);
        $this->receive(10, 1.2, 'item', 'wh_b');
        $this->transfer(6, 'wh_b', 'wh_a');
        $this->assertStock(1, 1.2);
        $this->assertStock(4, 4.8, 'item', 'wh_b');
        $this->assertAccount(6, AccountRole::CostOfGoodsSold);
    }

    #[DataProvider('methods')]
    public function test_cancelling_a_transfer_puts_goods_back_into_negative_stock(string $method): void
    {
        $this->costing($method);
        $this->allowNegative();
        $this->receive(4, 2);
        $sent = $this->dispatchTransfer(4);
        // Sold at the source while they were on the way: below zero at a cost that differs from the goods'.
        $this->adjust(1, 1);
        $this->sell(3, 10);
        $this->assertStock(-2, -2);
        $this->send('POST', "stock/transfers/{$sent['id']}/cancel")->assertOk();
        $this->assertStock(2, 4);
    }

    #[DataProvider('methods')]
    public function test_a_sales_return_fills_it(string $method): void
    {
        $invoice = $this->sellFiveBelowZero($method);
        $this->creditNote($invoice, 2);
        $this->assertStock(-3, -3);
        $this->assertAccount(3, AccountRole::CostOfGoodsSold);
    }

    #[DataProvider('methods')]
    public function test_reversing_the_sale_before_goods_arrive(string $method): void
    {
        $invoice = $this->sellFiveBelowZero($method);
        $this->reverse('sales-invoices', $invoice['id'])->assertOk();
        $this->assertStock(0, 0);
        $this->assertBooksHold();

        // No phantom stock: the next receipt is the only stock there is.
        $this->receive(2, 3);
        $this->assertStock(2, 6);
        $this->sell(2, 10);
        $this->assertStock(0, 0);
    }

    #[DataProvider('methods')]
    public function test_reversing_a_sale_that_was_only_partly_below_zero(string $method): void
    {
        $this->costing($method);
        $this->allowNegative();
        $this->receive(3, 1);
        $invoice = $this->sell(8, 10);
        $this->assertStock(-5, -5);
        $this->reverse('sales-invoices', $invoice['id'])->assertOk();
        $this->assertStock(3, 3);
    }

    #[DataProvider('methods')]
    public function test_reversing_the_sale_after_goods_arrived(string $method): void
    {
        $invoice = $this->sellFiveBelowZero($method);
        $this->receive(10, 1.2);
        $this->reverse('sales-invoices', $invoice['id'])->assertOk();
        $this->assertStock(10, 12);
        $this->assertAccount(0, AccountRole::CostOfGoodsSold);
        $this->sell(10, 10);
        $this->assertStock(0, 0);
    }

    #[DataProvider('methods')]
    public function test_reversing_the_sale_and_then_the_receipt(string $method): void
    {
        $invoice = $this->sellFiveBelowZero($method);
        $receipt = $this->receive(10, 1.2);
        $this->reverse('sales-invoices', $invoice['id'])->assertOk();
        $this->reverse('stock/goods-receipts', $receipt['id'])->assertOk();
        $this->assertStock(0, 0);
        $this->assertAccount(0, AccountRole::CostOfGoodsSold);
        $this->assertAccount(0, AccountRole::GoodsReceivedNotInvoiced);
    }

    #[DataProvider('methods')]
    public function test_reversing_the_receipt_and_then_the_sale(string $method): void
    {
        $invoice = $this->sellFiveBelowZero($method);
        $receipt = $this->receive(10, 1.2);
        $this->reverse('stock/goods-receipts', $receipt['id'])->assertOk();
        $this->reverse('sales-invoices', $invoice['id'])->assertOk();
        $this->assertStock(0, 0);
        $this->assertAccount(0, AccountRole::CostOfGoodsSold);
    }

    #[DataProvider('methods')]
    public function test_a_sale_covered_by_two_receipts_then_reversed(string $method): void
    {
        $invoice = $this->sellFiveBelowZero($method);
        $first = $this->receive(2, 2);
        $this->receive(6, 3);
        // 2 at 2 and 3 at 3.
        $this->assertAccount(13, AccountRole::CostOfGoodsSold);
        $this->reverse('sales-invoices', $invoice['id'])->assertOk();
        $this->assertStock(8, 22);
        $this->assertAccount(0, AccountRole::CostOfGoodsSold);
        $this->reverse('stock/goods-receipts', $first['id'])->assertOk();
        $this->assertStock(6, 18);
        $this->assertAccount(0, AccountRole::CostOfGoodsSold);
    }

    #[DataProvider('methods')]
    public function test_goods_from_a_reversed_sale_cover_another_one(string $method): void
    {
        $this->costing($method);
        $this->allowNegative();
        $this->receive(4, 3);
        $first = $this->sell(4, 10);
        $this->sell(2, 10);
        $this->assertStock(-2, -6);
        $this->reverse('sales-invoices', $first['id'])->assertOk();
        $this->assertStock(2, 6);
        $this->assertAccount(6, AccountRole::CostOfGoodsSold);
    }

    #[DataProvider('methods')]
    public function test_a_return_after_the_sale_was_covered(string $method): void
    {
        $invoice = $this->sellFiveBelowZero($method);
        $this->receive(10, 1.2);
        $this->creditNote($invoice, 2);
        $this->assertStock(7, 8.4);
        $this->assertAccount(3.6, AccountRole::CostOfGoodsSold);
    }

    #[DataProvider('methods')]
    public function test_reversing_one_of_two_sales_below_zero(string $method): void
    {
        $first = $this->sellFiveBelowZero($method);
        $this->sell(2, 10);
        $this->reverse('sales-invoices', $first['id'])->assertOk();
        $this->assertStock(-2, -2);
        $this->receive(5, 2);
        $this->assertStock(3, 6);
    }

    #[DataProvider('methods')]
    public function test_reversing_a_receipt_after_its_goods_were_sold_again(string $method): void
    {
        $this->sellFiveBelowZero($method);
        $receipt = $this->receive(10, 1.2);
        $this->sell(5, 10);
        // Layers may refuse it (stock already used); either way the books must hold.
        $this->reverse('stock/goods-receipts', $receipt['id']);
    }

    #[DataProvider('methods')]
    public function test_later_stock_covers_the_sale_when_the_first_receipt_is_reversed(string $method): void
    {
        $this->sellFiveBelowZero($method);
        $first = $this->receive(5, 1.2);
        $this->receive(8, 3);
        $this->reverse('stock/goods-receipts', $first['id'])->assertOk();
        // The sale is now covered by 5 of the 8 that cost 3.
        $this->assertStock(3, 9);
        $this->assertAccount(15, AccountRole::CostOfGoodsSold);
    }

    public function test_lots_and_serials_never_go_negative(): void
    {
        $this->allowNegative();
        foreach (['track_serials', 'track_lots'] as $tracking) {
            $this->item('item', ['track_serials' => false, 'track_lots' => false, $tracking => true, 'negative_stock' => 'allow']);
            $this->send('POST', 'sales-invoices/post', $this->invoiceBody(1, 10))->assertStatus(422);
        }
        $this->assertStock(0, 0);
    }

    /** Stock -5, sold at 1.00. */
    private function sellFiveBelowZero(string $method): array
    {
        $this->costing($method);
        $this->allowNegative();
        $invoice = $this->sell(5, 10);
        $this->assertStock(-5, -5);
        $this->assertAccount(5, AccountRole::CostOfGoodsSold);

        return $invoice;
    }

    private function assertBlocked(): void
    {
        $this->send('POST', 'sales-invoices/post', $this->invoiceBody(1, 10))
            ->assertStatus(422)
            ->assertJsonPath('code', 'STOCK_INSUFFICIENT')
            ->assertJsonPath('data.params.item', 'ITEM-1')
            ->assertJsonPath('data.params.warehouse', 'Warehouse A');
    }

    private function warehouseRule(?string $rule): void
    {
        $this->tenant->run(fn () => Warehouse::query()->whereKey($this->ids['wh_a'])->update(['negative_stock' => $rule]));
    }
}
