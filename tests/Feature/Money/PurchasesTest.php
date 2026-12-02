<?php

declare(strict_types=1);

namespace Tests\Feature\Money;

use App\Modules\Accounting\Enums\AccountRole;
use PHPUnit\Framework\Attributes\DataProvider;

/** Goods receipt, purchase invoice, supplier return and payment. */
class PurchasesTest extends MoneyTestCase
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
    public function test_receipt_then_invoice_clears_goods_received_not_invoiced(string $method): void
    {
        $this->costing($method);
        $receipt = $this->receive(10, 1);
        $invoice = $this->invoiceFor($receipt, 1);
        $this->assertStock(10, 10);
        $this->assertAccount(0, AccountRole::GoodsReceivedNotInvoiced);
        $this->assertAccount(1.1, AccountRole::VatInput);
        $this->assertAccount(-11.1, AccountRole::Payable);

        $this->reverse('purchase-invoices', $invoice['id'])->assertOk();
        $this->assertAccount(-10, AccountRole::GoodsReceivedNotInvoiced);
        $this->assertAccount(0, AccountRole::Payable);
        $this->assertStock(10, 10);
    }

    #[DataProvider('methods')]
    public function test_invoice_at_another_price_than_the_receipt(string $method): void
    {
        $this->costing($method);
        $this->invoiceFor($this->receive(10, 1), 1.5);
        $this->assertAccount(0, AccountRole::GoodsReceivedNotInvoiced);
        $this->assertAccount(-16.65, AccountRole::Payable);
    }

    #[DataProvider('methods')]
    public function test_direct_purchase_invoice_and_reversal(string $method): void
    {
        $this->costing($method);
        $invoice = $this->purchase(10, 1);
        $this->assertStock(10, 10);
        $this->assertAccount(-11.1, AccountRole::Payable);
        $this->reverse('purchase-invoices', $invoice['id'])->assertOk();
        $this->assertStock(0, 0);
        $this->assertAccount(0, AccountRole::Payable);
        $this->assertAccount(0, AccountRole::VatInput);
    }

    #[DataProvider('methods')]
    public function test_supplier_return_after_the_cost_moved(string $method): void
    {
        $this->costing($method);
        $first = $this->purchase(10, 1);
        $this->purchase(10, 3);
        $note = $this->createAndPost('purchase-debit-notes', [
            'purchase_invoice_id' => $first['id'],
            'type' => 'return',
            'debit_date' => self::DATE,
            'reason' => 'Damaged',
            'lines' => [['purchase_invoice_line_id' => $this->lineId($first), 'quantity' => 4, 'warehouse_id' => $this->ids['wh_a']]],
        ]);
        // 4 x 1.00 + VAT comes off what we owe.
        $this->assertAccount(-(44.4 - 4.44), AccountRole::Payable);
        $this->reverse('purchase-debit-notes', $note['id'])->assertOk();
        $this->assertAccount(-44.4, AccountRole::Payable);
        $this->assertStock(20, $method === 'standard' ? 20 : 40);
    }

    public function test_paying_a_supplier(): void
    {
        $invoice = $this->purchase(10, 1);
        $payment = $this->createAndPost('supplier-payments', [
            'supplier_id' => $this->ids['supplier'],
            'currency_id' => $this->ids['usd'],
            'payment_method_id' => $this->ids['cash_method'],
            'payment_date' => self::DATE,
            'amount' => 11.1,
            'allocations' => [['purchase_invoice_id' => $invoice['id'], 'amount' => 11.1]],
        ]);
        $this->assertAccount(0, AccountRole::Payable);
        $this->reverse('supplier-payments', $payment['id'])->assertOk();
        $this->assertAccount(-11.1, AccountRole::Payable);
    }

    private function invoiceFor(array $receipt, float $price): array
    {
        return $this->purchase(10, $price, 'item', [
            'goods_receipt_id' => $receipt['id'],
            'lines' => [[
                'goods_receipt_line_id' => $this->lineId($receipt),
                'item_id' => $this->ids['item'],
                'quantity' => 10,
                'unit_price' => $price,
            ]],
        ]);
    }
}
