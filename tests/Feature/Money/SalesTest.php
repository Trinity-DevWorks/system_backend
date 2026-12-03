<?php

declare(strict_types=1);

namespace Tests\Feature\Money;

use App\Modules\Accounting\Enums\AccountRole;
use App\Modules\Inventory\Item\Models\ItemUom;
use App\Modules\Sales\PriceList\Models\PriceList;
use App\Modules\Sales\PriceList\Models\PriceListItem;

/** Payments, discounts, VAT modes and printing. */
class SalesTest extends MoneyTestCase
{
    public function test_paid_at_the_counter_then_reversed(): void
    {
        $this->opening(10, 1);
        $invoice = $this->sell(2, 10, 'item', 'wh_a', ['payments' => [['payment_method_id' => $this->ids['cash_method'], 'amount' => 22.2]]]);
        $this->assertAccount(0, AccountRole::Receivable);
        $this->assertAccount(22.2, AccountRole::Cash);
        $this->reverse('sales-invoices', $invoice['id'])->assertOk();
        $this->assertAccount(0, AccountRole::Cash);
        $this->assertAccount(0, AccountRole::Receivable);
        $this->assertStock(10, 10);
    }

    public function test_paid_later_by_receipt_then_reversed(): void
    {
        $this->opening(10, 1);
        $invoice = $this->sell(2, 10);
        $receipt = $this->createAndPost('customer-receipts', [
            'customer_id' => $this->ids['customer'],
            'currency_id' => $this->ids['usd'],
            'payment_method_id' => $this->ids['cash_method'],
            'payment_date' => self::DATE,
            'amount' => 22.2,
            'allocations' => [['sales_invoice_id' => $invoice['id'], 'amount' => 22.2]],
        ]);
        $this->assertAccount(0, AccountRole::Receivable);
        $this->reverse('sales-invoices', $invoice['id'])->assertStatus(422)->assertJsonPath('code', 'SALES_INVOICE_HAS_PAYMENTS');
        $this->reverse('customer-receipts', $receipt['id'])->assertOk();
        $this->assertAccount(22.2, AccountRole::Receivable);
        $this->reverse('sales-invoices', $invoice['id'])->assertOk();
        $this->assertAccount(0, AccountRole::Receivable);
    }

    public function test_overpaying_keeps_credit_that_pays_the_next_invoice(): void
    {
        $this->opening(10, 1);
        $first = $this->sell(2, 10, 'item', 'wh_a', [
            'payments' => [
                ['payment_method_id' => $this->ids['cash_method'], 'amount' => 20],
                ['payment_method_id' => $this->ids['cash_method'], 'amount' => 13.3],
            ],
            'keep_extra_as_credit' => true,
        ]);
        $this->assertAccount(33.3, AccountRole::Cash);
        $this->assertAccount(-11.1, AccountRole::Receivable);

        $second = $this->sell(1, 10, 'item', 'wh_a', ['payments' => [['kind' => 'credit', 'amount' => 11.1]]]);
        $this->assertAccount(0, AccountRole::Receivable);
        $this->send('GET', "sales-invoices/{$second['id']}")->assertOk()->assertJsonPath('data.net_to_pay', '0.0000');

        // Taking the first one back opens the second again.
        $this->reverse('sales-invoices', $first['id'])->assertOk();
        $this->assertAccount(0, AccountRole::Cash);
        $this->assertAccount(11.1, AccountRole::Receivable);
        $this->reverse('sales-invoices', $second['id'])->assertOk();
        $this->assertAccount(0, AccountRole::Receivable);
    }

    public function test_bill_and_line_discounts_with_cents(): void
    {
        $this->opening(10, 1);
        $this->sell(3, 9.99, 'item', 'wh_a', [
            'header_discount_type' => 'percent',
            'header_discount_value' => 7.5,
            'lines' => [
                ['item_id' => $this->ids['item'], 'quantity' => 3, 'unit_price' => 9.99, 'discount_percent' => 12.5],
                ['item_id' => $this->ids['item'], 'quantity' => 1, 'unit_price' => 0.33],
            ],
        ]);
        $this->assertStock(6, 6);
    }

    public function test_inclusive_prices_take_the_vat_out(): void
    {
        $this->company(['tax_price_mode' => 'inclusive']);
        $this->opening(10, 1);
        $invoice = $this->sell(1, 11.1);
        $this->assertAccount(11.1, AccountRole::Receivable);
        $this->assertAccount(-10, AccountRole::SalesRevenue);
        $this->assertAccount(-1.1, AccountRole::VatOutput);

        // Changing the company setting later does not change this document or its return.
        $this->company(['tax_price_mode' => 'exclusive']);
        $this->send('GET', "sales-invoices/{$invoice['id']}")->assertOk()->assertJsonPath('data.prices_include_tax', true);
        $this->creditNote($invoice, 1);
        $this->assertAccount(0, AccountRole::Receivable);
        $this->assertAccount(0, AccountRole::VatOutput);
    }

    public function test_the_document_takes_its_mode_from_the_price_list(): void
    {
        $this->opening(10, 1);
        $this->tenant->run(function (): void {
            $list = PriceList::query()->create([
                'code' => 'RETAIL', 'name' => 'Retail', 'currency_id' => $this->ids['usd'],
                'is_default' => true, 'is_active' => true, 'prices_include_tax' => true,
            ]);
            $uom = (int) ItemUom::query()->where('item_id', $this->ids['item'])->value('id');
            PriceListItem::query()->create([
                'price_list_id' => $list->id, 'item_id' => $this->ids['item'], 'item_uom_id' => $uom, 'min_quantity' => 0, 'price' => 11.1,
            ]);
        });
        $invoice = $this->sell(1, 11.1);
        $this->send('GET', "sales-invoices/{$invoice['id']}")->assertOk()->assertJsonPath('data.prices_include_tax', true);
        $this->assertAccount(11.1, AccountRole::Receivable);
        $this->assertAccount(-10, AccountRole::SalesRevenue);
    }

    public function test_many_small_inclusive_lines_still_balance(): void
    {
        $this->company(['tax_price_mode' => 'inclusive']);
        $this->opening(100, 0.333333);
        $lines = [];
        foreach ([0.05, 0.07, 1.99, 3.33, 0.01] as $price) {
            $lines[] = ['item_id' => $this->ids['item'], 'quantity' => 3, 'unit_price' => $price];
        }
        $invoice = $this->sell(1, 1, 'item', 'wh_a', ['lines' => $lines, 'header_discount_type' => 'amount', 'header_discount_value' => 0.5]);
        $this->reverse('sales-invoices', $invoice['id'])->assertOk();
        $this->assertStock(100, 33.33);
    }

    public function test_invoice_prints_in_both_languages_and_as_a_receipt(): void
    {
        $this->opening(10, 1);
        $invoice = $this->sell(1, 10);
        foreach (['?locale=en', '?locale=ar', '?locale=ar&template=receipt'] as $query) {
            $response = $this->send('GET', "sales-invoices/{$invoice['id']}/pdf{$query}")->assertOk();
            $this->assertStringStartsWith('%PDF', (string) $response->getContent());
        }
    }

    public function test_a_new_company_can_sign_in(): void
    {
        $this->tenant->run(fn () => $this->tenantUser->forceFill(['password' => bcrypt('secret-pass-1')])->save());
        $this->token = '';
        $this->send('POST', 'auth/login', ['email' => 'owner@test.local', 'password' => 'secret-pass-1'])->assertOk();
    }
}
