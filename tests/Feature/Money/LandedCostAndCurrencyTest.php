<?php

declare(strict_types=1);

namespace Tests\Feature\Money;

use App\Modules\Accounting\Enums\AccountRole;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Currency\Models\Currency;
use App\Modules\Currency\Services\ExchangeRateService;
use App\Modules\Inventory\Item\Models\Item;
use App\Modules\Inventory\Item\Models\ItemUom;
use App\Modules\PaymentMethod\Models\PaymentMethod;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/** Landed costs, documents and payments in another currency, change, customer credit and cheques. */
class LandedCostAndCurrencyTest extends MoneyTestCase
{
    /** @return array<string, array{string}> */
    public static function methods(): array
    {
        return ['moving average' => ['moving_average'], 'fifo' => ['fifo'], 'standard' => ['standard']];
    }

    // ---------------------------------------------------------------- landed cost

    #[DataProvider('methods')]
    public function test_freight_is_added_to_the_goods_to_the_cent_and_taken_back(string $method): void
    {
        $this->costing($method);
        $receipt = $this->createAndPost('stock/goods-receipts', [
            'warehouse_id' => $this->ids['wh_a'], 'supplier_id' => $this->ids['supplier'], 'received_date' => self::DATE,
            'lines' => [
                ['item_id' => $this->ids['item'], 'quantity' => 7, 'unit_cost' => 1.111111],
                ['item_id' => $this->ids['item2'], 'quantity' => 3, 'unit_cost' => 3.333333],
            ],
        ]);
        $this->sell(2, 10);
        $before = $this->accountBalance(AccountRole::Inventory);
        $cogs = $this->accountBalance(AccountRole::CostOfGoodsSold);

        $landed = $this->landedCost($receipt, 10);
        $this->assertAccount(0, AccountRole::LandedCostClearing);
        $this->assertBooksHold();

        $this->reverse('stock/goods-receipts', $receipt['id'])->assertStatus(422)->assertJsonPath('code', 'DOCUMENT_HAS_LANDED_COST');

        $this->reverse('landed-costs', $landed['id'])->assertOk();
        $this->assertAccount(10, AccountRole::LandedCostClearing);
        $this->assertAccount($before, AccountRole::Inventory);
        $this->assertAccount($cogs, AccountRole::CostOfGoodsSold);
    }

    #[DataProvider('methods')]
    public function test_freight_on_goods_already_sold_goes_to_cost_of_sales(string $method): void
    {
        $this->costing($method);
        $receipt = $this->receive(4, 1);
        $this->sell(4, 10);
        $this->landedCost($receipt, 10);
        $this->assertStock(0, 0);
        $this->assertAccount(0, AccountRole::LandedCostClearing);
        if ($method !== 'standard') {
            $this->assertAccount(14, AccountRole::CostOfGoodsSold);
        }
    }

    public function test_manual_shares_must_add_up(): void
    {
        $receipt = $this->receive(4, 1);
        $line = $this->freightLine(10);
        $source = $this->send('GET', 'landed-costs/sources?type=receipts')->assertOk()->json('data.0');
        $this->assertNotNull($source);
        $response = $this->send('POST', 'landed-costs', [
            'cost_date' => self::DATE,
            'receipts' => [['source_type' => 'goods_receipt', 'source_id' => $receipt['id']]],
            'charges' => [['source_type' => 'purchase_invoice_line', 'source_line_id' => $line, 'method' => 'quantity', 'amount' => 11]],
        ]);
        $response->assertStatus(422)->assertJsonPath('code', 'LANDED_COST_CHARGE_EXCEEDS_OPEN');
    }

    // ---------------------------------------------------------------- currencies (1 USD = 3.5 EUR)

    public function test_purchase_and_sale_in_euro_settled_in_dollars(): void
    {
        $eur = $this->euro();
        $bill = $this->purchase(10, 7, 'item', ['currency_id' => $eur, 'exchange_rate' => 3.5]);
        $this->assertStock(10, 20);
        $invoice = $this->sell(5, 35, 'item', 'wh_a', ['currency_id' => $eur, 'exchange_rate' => 3.5]);
        $this->assertAccount(-50, AccountRole::SalesRevenue);
        $this->assertAccount(55.5, AccountRole::Receivable);

        $receipt = $this->createAndPost('customer-receipts', [
            'customer_id' => $this->ids['customer'], 'currency_id' => $this->ids['usd'], 'payment_method_id' => $this->ids['cash_method'],
            'payment_date' => self::DATE, 'amount' => 55.5, 'allocations' => [['sales_invoice_id' => $invoice['id'], 'amount' => 55.5]],
        ]);
        $this->assertAccount(0, AccountRole::Receivable);
        $this->createAndPost('supplier-payments', [
            'supplier_id' => $this->ids['supplier'], 'currency_id' => $this->ids['usd'], 'payment_method_id' => $this->ids['cash_method'],
            'payment_date' => self::DATE, 'amount' => 22.2, 'allocations' => [['purchase_invoice_id' => $bill['id'], 'amount' => 22.2]],
        ]);
        $this->assertAccount(0, AccountRole::Payable);

        $this->reverse('customer-receipts', $receipt['id'])->assertOk();
        $this->assertAccount(55.5, AccountRole::Receivable);
        $this->send('GET', "sales-invoices/{$invoice['id']}")->assertJsonPath('data.net_to_pay', '194.2500');
    }

    public function test_a_payment_at_another_rate_books_the_difference(): void
    {
        $eur = $this->euro();
        $this->opening(10, 1);
        $invoice = $this->sell(1, 350, 'item', 'wh_a', ['currency_id' => $eur, 'exchange_rate' => 3.5]);
        // 388.50 EUR owed, booked at 111. Paid in EUR when 1 USD = 3 EUR: worth 129.50.
        $this->createAndPost('customer-receipts', [
            'customer_id' => $this->ids['customer'], 'currency_id' => $eur, 'exchange_rate' => 3, 'payment_method_id' => $this->ids['cash_method'],
            'cash_bank_account_id' => $this->euroBox(), 'payment_date' => self::DATE, 'amount' => 388.5,
            'allocations' => [['sales_invoice_id' => $invoice['id'], 'amount' => 388.5]],
        ]);
        $this->assertAccount(0, AccountRole::Receivable);
        $this->assertAccount(-18.5, AccountRole::ExchangeGain);
    }

    public function test_a_sale_split_over_two_currencies_with_change_in_the_other(): void
    {
        $eur = $this->euro();
        $box = $this->euroBox();
        $this->opening(50, 1);
        $this->tenant->run(fn () => PaymentMethod::query()->whereKey($this->ids['cash_method'])->update(['supports_change' => true]));

        $first = $this->draft(10, 10);
        $this->pay($first, [
            ['payment_method_id' => $this->ids['cash_method'], 'cash_bank_account_id' => $this->ids['cash_box'], 'amount' => 41],
            ['payment_method_id' => $this->ids['cash_method'], 'cash_bank_account_id' => $box, 'currency_id' => $eur, 'amount' => 245],
        ])->assertOk();
        $this->send('POST', "sales-invoices/{$first}/post")->assertOk()->assertJsonPath('data.net_to_pay', '0.0000');
        $this->assertAccount(0, AccountRole::Receivable);
        $this->assertAccount(41, AccountRole::Cash);

        // 11.10 paid with 21.10: 10 USD of change handed back as 35 EUR.
        $second = $this->draft(1, 10);
        $this->pay($second, [[
            'payment_method_id' => $this->ids['cash_method'], 'cash_bank_account_id' => $this->ids['cash_box'], 'amount' => 11.1, 'tendered' => 21.1,
            'change_currency_id' => $eur, 'change_amount' => 35, 'change_cash_bank_account_id' => $box,
        ]])->assertOk();
        $this->send('POST', "sales-invoices/{$second}/post")->assertOk()->assertJsonPath('data.net_to_pay', '0.0000');
        $this->assertAccount(62.1, AccountRole::Cash);
        $this->send('GET', "cash-bank-accounts/{$box}")->assertJsonPath('data.balance', '210.0000');

        $this->reverse('sales-invoices', $second)->assertOk();
        $this->assertAccount(41, AccountRole::Cash);
        $this->send('GET', "cash-bank-accounts/{$box}")->assertJsonPath('data.balance', '245.0000');
        $this->reverse('sales-invoices', $first)->assertOk();
        $this->assertAccount(0, AccountRole::Cash);
        $this->assertAccount(0, AccountRole::Receivable);
    }

    public function test_paying_extra_becomes_credit_and_pays_the_next_invoice(): void
    {
        $this->opening(50, 1);
        $first = $this->draft(1, 10);
        $extra = [['payment_method_id' => $this->ids['cash_method'], 'amount' => 31.1]];
        $this->pay($first, $extra)->assertOk();
        $this->send('POST', "sales-invoices/{$first}/post")->assertStatus(422)->assertJsonPath('code', 'SALES_INVOICE_PAYMENTS_EXCEED_TOTAL');
        $this->send('PUT', "sales-invoices/{$first}/payments", ['keep_extra_as_credit' => true, 'payments' => $extra])->assertOk();
        $this->send('POST', "sales-invoices/{$first}/post")->assertOk();
        $this->assertAccount(-20, AccountRole::Receivable);

        $second = $this->draft(1, 10);
        $this->pay($second, [['kind' => 'credit', 'amount' => 11.1]])->assertOk();
        $this->send('POST', "sales-invoices/{$second}/post")->assertOk()->assertJsonPath('data.net_to_pay', '0.0000');
        $this->assertAccount(-8.9, AccountRole::Receivable);
        $this->reverse('sales-invoices', $second)->assertOk();
        $this->assertAccount(-20, AccountRole::Receivable);
    }

    public function test_a_credit_note_is_refunded_in_cash(): void
    {
        $this->opening(10, 1);
        $invoice = $this->sell(2, 10);
        $this->createAndPost('customer-receipts', [
            'customer_id' => $this->ids['customer'], 'currency_id' => $this->ids['usd'], 'payment_method_id' => $this->ids['cash_method'],
            'payment_date' => self::DATE, 'amount' => 22.2, 'allocations' => [['sales_invoice_id' => $invoice['id'], 'amount' => 22.2]],
        ]);
        $note = $this->creditNote($invoice, 1);
        $refund = $this->createAndPost('customer-refunds', [
            'customer_id' => $this->ids['customer'], 'currency_id' => $this->ids['usd'], 'payment_method_id' => $this->ids['cash_method'],
            'refund_date' => self::DATE, 'amount' => 11.1, 'allocations' => [['sales_credit_note_id' => $note['id'], 'amount' => 11.1]],
        ]);
        $this->assertAccount(11.1, AccountRole::Cash);
        $this->assertAccount(0, AccountRole::Receivable);
        $this->reverse('customer-refunds', $refund['id'])->assertOk();
        $this->assertAccount(22.2, AccountRole::Cash);
        $this->assertAccount(-11.1, AccountRole::Receivable);
    }

    public function test_a_cheque_clears_then_bounces(): void
    {
        $this->opening(10, 1);
        $cheque = $this->tenant->run(fn (): int => (int) PaymentMethod::query()->create([
            'code' => 'CHQ', 'name' => 'Cheque', 'type' => 'cheque', 'requires_reference' => false, 'is_active' => true,
        ])->id);
        $bank = (int) $this->send('POST', 'cash-bank-accounts', [
            'code' => 'BANK1', 'name' => 'Bank', 'type' => 'bank', 'currency_id' => $this->ids['usd'], 'account_id' => $this->roleAccount(AccountRole::Bank),
        ])->assertCreated()->json('data.id');
        $invoice = $this->draft(1, 10);
        $this->pay($invoice, [['payment_method_id' => $cheque, 'amount' => 11.1]])->assertStatus(422)->assertJsonPath('code', 'SALES_INVOICE_CHEQUE_DETAILS_REQUIRED');
        $this->pay($invoice, [['payment_method_id' => $cheque, 'amount' => 11.1, 'cheque_number' => 'C1', 'cheque_due_date' => '2026-10-15']])->assertOk();
        $this->send('POST', "sales-invoices/{$invoice}/post")->assertOk();
        $this->assertAccount(11.1, AccountRole::ChequesToCollect);
        $id = $this->send('GET', 'customer-cheques?status=in_hand')->assertOk()->json('data.data.0.id');
        $this->send('POST', "customer-cheques/{$id}/clear", ['cash_bank_account_id' => $bank, 'date' => '2026-10-15'])->assertOk();
        $this->assertAccount(0, AccountRole::ChequesToCollect);
        $this->assertAccount(11.1, AccountRole::Bank);
        $this->send('POST', "customer-cheques/{$id}/bounce")->assertOk();
        $this->assertAccount(0, AccountRole::Bank);
        $this->assertAccount(11.1, AccountRole::Receivable);
    }

    public function test_month_end_revaluation_and_undo(): void
    {
        $eur = $this->euro();
        $this->opening(10, 1);
        $this->sell(1, 350, 'item', 'wh_a', ['currency_id' => $eur, 'exchange_rate' => 3.5]);
        // 388.50 EUR booked at 111; at 4 it is worth 97.13.
        $row = $this->send('POST', 'accounting/currency-revaluations', ['date' => '2026-09-30', 'rates' => [$eur => 4]])->assertOk()->json('data');
        $this->assertEqualsWithDelta(13.87, (float) $row['loss'], 0.0051);
        // Reversed the next day: nothing stays.
        $this->assertAccount(111, AccountRole::Receivable);
        $this->assertAccount(0, AccountRole::UnrealizedExchangeLoss);
        $this->send('DELETE', 'accounting/currency-revaluations/2026-09-30')->assertOk();
        $this->assertAccount(111, AccountRole::Receivable);
    }

    // ---------------------------------------------------------------- helpers

    private function euro(): int
    {
        return $this->tenant->run(function (): int {
            $eur = Currency::query()->create(['name' => 'Euro', 'code' => 'EUR', 'iso_code' => 'EUR', 'symbol' => '€', 'is_active' => true]);
            app(ExchangeRateService::class)->setPairRate($this->ids['usd'], (int) $eur->id, '3.5');

            return $this->ids['eur'] = (int) $eur->id;
        });
    }

    /** A EUR cash box linked to the cash method. */
    private function euroBox(): int
    {
        return $this->tenant->run(function (): int {
            $cash = Account::query()->findOrFail((int) AccountMapping::query()->where('role', AccountRole::Cash->value)->value('account_id'));
            $account = Account::query()->create([
                'code' => '5319', 'name' => 'Cash EUR', 'type' => $cash->type, 'normal_balance' => $cash->normal_balance,
                'parent_id' => $cash->parent_id, 'is_group' => false, 'is_active' => true, 'currency_id' => null,
            ]);

            return $this->linkCashBank((int) $this->ids['cash_method'], (int) $this->ids['eur'], (string) $account->code);
        });
    }

    private function roleAccount(AccountRole $role): int
    {
        return $this->tenant->run(fn (): int => (int) AccountMapping::query()->where('role', $role->value)->value('account_id'));
    }

    private function draft(float $quantity, float $price): string
    {
        return (string) $this->send('POST', 'sales-invoices', $this->invoiceBody($quantity, $price))->assertCreated()->json('data.id');
    }

    private function pay(string $invoice, array $payments): TestResponse
    {
        return $this->send('PUT', "sales-invoices/{$invoice}/payments", ['payments' => $payments]);
    }

    /** A posted freight bill: its line waits on the clearing account. */
    private function freightLine(float $amount): int
    {
        $this->tenant->run(fn () => Item::query()->whereKey($this->freightItem())->update(['is_landed_cost' => true, 'track_inventory' => false, 'vat_group_id' => null]));

        return $this->lineId($this->purchase(1, $amount, 'freight'));
    }

    private function freightItem(): string
    {
        if (! isset($this->ids['freight'])) {
            $copy = Item::query()->whereKey($this->ids['item2'])->firstOrFail()->replicate();
            $copy->fill(['name' => 'Freight', 'item_code' => 'FREIGHT', 'track_inventory' => false])->save();
            $uom = ItemUom::query()->where('item_id', $this->ids['item2'])->firstOrFail()->replicate();
            $uom->forceFill(['item_id' => $copy->id])->save();
            $this->ids['freight'] = (string) $copy->id;
        }

        return (string) $this->ids['freight'];
    }

    private function landedCost(array $receipt, float $amount): array
    {
        $line = $this->freightLine($amount);

        return $this->createAndPost('landed-costs', [
            'cost_date' => self::DATE,
            'receipts' => [['source_type' => 'goods_receipt', 'source_id' => $receipt['id']]],
            'charges' => [['source_type' => 'purchase_invoice_line', 'source_line_id' => $line, 'method' => 'quantity']],
        ]);
    }
}
