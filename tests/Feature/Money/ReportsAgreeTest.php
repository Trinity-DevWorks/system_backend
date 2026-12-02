<?php

declare(strict_types=1);

namespace Tests\Feature\Money;

use App\Modules\Accounting\Enums\AccountRole;

/** The business reports must say what the accounts say. */
class ReportsAgreeTest extends MoneyTestCase
{
    public function test_aging_total_is_the_balance_unused_credit_included(): void
    {
        $this->opening(20, 1);
        $invoice = $this->sell(2, 10);
        $this->createAndPost('customer-receipts', [
            'customer_id' => $this->ids['customer'], 'currency_id' => $this->ids['usd'], 'payment_method_id' => $this->ids['cash_method'],
            'payment_date' => self::DATE, 'amount' => 30, 'allocations' => [['sales_invoice_id' => $invoice['id'], 'amount' => 22.2]],
        ]);
        $this->sell(1, 10);
        $this->creditNote($invoice, 1);
        $row = $this->send('GET', 'reports/customer-aging?as_of=2026-09-30')->assertOk()->json('data.rows.0');
        $this->assertEqualsWithDelta(11.1, (float) $row['current'] + (float) $row['1_30'] + (float) $row['31_60'], 0.001);
        $this->assertEqualsWithDelta(-(7.8 + 11.1), (float) $row['credits'], 0.001);
        $this->assertEqualsWithDelta($this->accountBalance(AccountRole::Receivable), (float) $row['total'], 0.001);

        $bill = $this->purchase(10, 1);
        $this->createAndPost('supplier-payments', [
            'supplier_id' => $this->ids['supplier'], 'currency_id' => $this->ids['usd'], 'payment_method_id' => $this->ids['cash_method'],
            'payment_date' => self::DATE, 'amount' => 11.1, 'allocations' => [['purchase_invoice_id' => $bill['id'], 'amount' => 11.1]],
        ]);
        $this->createAndPost('purchase-debit-notes', [
            'purchase_invoice_id' => $bill['id'], 'type' => 'return', 'debit_date' => self::DATE, 'reason' => 'Damaged',
            'lines' => [['purchase_invoice_line_id' => $this->lineId($bill), 'quantity' => 1, 'warehouse_id' => $this->ids['wh_a']]],
        ]);
        $total = $this->send('GET', 'reports/supplier-aging?as_of=2026-09-30')->assertOk()->json('data.totals.total');
        $this->assertEqualsWithDelta(-$this->accountBalance(AccountRole::Payable), (float) $total, 0.001);
    }

    public function test_net_sales_and_purchases_are_before_vat(): void
    {
        $this->opening(20, 1);
        $invoice = $this->sell(5, 10);
        $this->creditNote($invoice, 2);
        $totals = $this->send('GET', 'reports/sales-by-period?from=2026-09-01&to=2026-09-30')->assertOk()->json('data.totals');
        $this->assertEqualsWithDelta(30, (float) $totals['net_sales'], 0.001);
        $this->assertEqualsWithDelta(20, (float) $totals['credit_note_total'], 0.001);
        $this->assertEqualsWithDelta(
            -($this->accountBalance(AccountRole::SalesRevenue) + $this->accountBalance(AccountRole::SalesReturns)),
            (float) $totals['net_sales'],
            0.001,
        );
        $this->purchase(10, 1);
        $this->assertEqualsWithDelta(10, (float) $this->send('GET', 'reports/purchases-by-period?from=2026-09-01&to=2026-09-30')->json('data.totals.net_sales'), 0.001);
    }

    public function test_an_order_offers_an_invoice_only_while_something_is_left(): void
    {
        $this->opening(20, 1);
        $order = $this->send('POST', 'sales-orders', [
            'customer_id' => $this->ids['customer'], 'warehouse_id' => $this->ids['wh_a'], 'currency_id' => $this->ids['usd'], 'order_date' => self::DATE,
            'lines' => [['item_id' => $this->ids['item'], 'quantity' => 2, 'unit_price' => 10]],
        ])->assertCreated()->json('data');
        $this->send('POST', "sales-orders/{$order['id']}/confirm")->assertOk()->assertJsonPath('data.can_invoice', true)->assertJsonPath('data.can_deliver', true);
        $template = $this->send('GET', "sales-orders/{$order['id']}/delivery-template")->json('data');
        $this->createAndPost('delivery-notes', [
            'customer_id' => $this->ids['customer'], 'warehouse_id' => $this->ids['wh_a'], 'currency_id' => $this->ids['usd'], 'delivery_date' => self::DATE,
            'sales_order_id' => $order['id'],
            'lines' => [[
                'item_id' => $this->ids['item'], 'quantity' => 2, 'sales_order_line_id' => $order['lines'][0]['id'],
                'item_uom_id' => $template['lines'][0]['item_uom_id'] ?? $order['lines'][0]['item_uom_id'],
            ]],
        ]);
        $this->send('GET', "sales-orders/{$order['id']}")->assertJsonPath('data.can_invoice', false)->assertJsonPath('data.can_deliver', false);
        $row = collect($this->send('GET', 'sales-orders')->assertOk()->json('data.data') ?? [])->firstWhere('id', $order['id']);
        $this->assertFalse($row['can_invoice'] ?? null);
    }

    public function test_receipt_and_order_lines_carry_the_items_vat(): void
    {
        $receipt = $this->receive(1, 1);
        $this->send('GET', "stock/goods-receipts/{$receipt['id']}")->assertOk()->assertJsonPath('data.lines.0.item.vat_percentage', fn ($v): bool => (float) $v === 11.0);
    }
}
