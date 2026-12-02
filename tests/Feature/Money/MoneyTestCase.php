<?php

declare(strict_types=1);

namespace Tests\Feature\Money;

use App\Jobs\BootstrapTenantItemTypes;
use App\Jobs\BootstrapTenantUnitCatalog;
use App\Modules\Accounting\Enums\AccountRole;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\CompanySetting\Models\CompanySetting;
use App\Modules\CompanySetting\Services\CompanySettingService;
use App\Modules\Currency\Models\Currency;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Item\Models\Item;
use App\Modules\Inventory\Item\Models\ItemUom;
use App\Modules\Inventory\ItemType\Models\ItemType;
use App\Modules\Inventory\Stock\Models\StockAdjustmentReason;
use App\Modules\Inventory\Stock\Models\StockBalance;
use App\Modules\Inventory\UnitGroup\Models\UnitGroup;
use App\Modules\Inventory\UnitOfMeasurement\Models\UnitOfMeasurement;
use App\Modules\PaymentMethod\Models\PaymentMethod;
use App\Modules\Supplier\Models\Supplier;
use App\Modules\VatGroup\Models\VatGroup;
use App\Modules\Warehouse\Enums\WarehouseType;
use App\Modules\Warehouse\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithTenant;
use Tests\Support\TenantSnapshot;
use Tests\TestCase;

/**
 * Posts real documents through the API and checks stock, stock value and the journal together.
 *
 * All money tests share one company: it is built once per run and reset before each test, so a test costs a
 * fraction of a second. After every test the books must hold (see assertBooksHold).
 */
abstract class MoneyTestCase extends TestCase
{
    use InteractsWithTenant;
    use RefreshDatabase;

    protected const DATE = '2026-09-01';

    /** @var array{token: string, ids: array<string, int|string>}|null */
    private static ?array $company = null;

    protected string $token;

    /** @var array<string, int|string> */
    protected array $ids = [];

    /** Set to false in a test that leaves goods in transit or similar on purpose. */
    protected bool $checkBooks = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTenant('money_tests');
        if (self::$company === null) {
            // Seeded once, then part of what every test is reset to.
            BootstrapTenantItemTypes::dispatchSync($this->tenant);
            BootstrapTenantUnitCatalog::dispatchSync($this->tenant);
            $token = $this->tenantBearerToken();
            $ids = $this->tenant->run(fn (): array => $this->seedCompany());
            TenantSnapshot::capture('money_tests', (string) $this->tenantUser->id);
            self::$company = ['token' => $token, 'ids' => $ids];
        }
        $this->token = self::$company['token'];
        $this->ids = self::$company['ids'];
    }

    protected function tearDown(): void
    {
        $this->tearDownTenant();

        parent::tearDown();
    }

    /** Runs after the test body: whatever it posted, the books must still hold. */
    protected function assertPostConditions(): void
    {
        parent::assertPostConditions();

        if ($this->checkBooks) {
            $this->assertBooksHold();
        }
    }

    // ---------------------------------------------------------------- settings

    protected function costing(string $method): void
    {
        $this->tenant->run(function () use ($method): void {
            CompanySetting::singleton()->update(['inventory_costing_method' => $method]);
            app(CompanySettingService::class)->forgetCache();
        });
    }

    protected function company(array $values): void
    {
        $this->tenant->run(function () use ($values): void {
            CompanySetting::singleton()->update($values);
            app(CompanySettingService::class)->forgetCache();
        });
    }

    protected function allowNegative(): void
    {
        $this->company(['allow_negative_stock' => true]);
    }

    protected function item(string $key, array $values): void
    {
        $this->tenant->run(fn () => Item::query()->whereKey($this->ids[$key])->firstOrFail()->update($values));
    }

    // ---------------------------------------------------------------- documents

    protected function send(string $method, string $path, array $body = []): TestResponse
    {
        // Each request starts outside the tenant, as in production.
        if (tenancy()->initialized) {
            tenancy()->end();
        }
        $this->app['auth']->forgetGuards();

        return $this->asTenantRequest($this->token)->json($method, $this->tenantUrl($path), $body);
    }

    /** Creates a document and posts it. */
    protected function createAndPost(string $path, array $body, string $action = 'post'): array
    {
        $id = $this->send('POST', $path, $body)->assertCreated()->json('data.id');

        return $this->send('POST', "{$path}/{$id}/{$action}")->assertOk()->json('data');
    }

    protected function reverse(string $path, string $id): TestResponse
    {
        return $this->send('POST', "{$path}/{$id}/reverse");
    }

    protected function opening(float $quantity, float $cost, string $item = 'item', string $warehouse = 'wh_a'): array
    {
        return $this->createAndPost('stock/opening-stocks', [
            'warehouse_id' => $this->ids[$warehouse],
            'opening_date' => self::DATE,
            'lines' => [['item_id' => $this->ids[$item], 'quantity' => $quantity, 'unit_cost' => $cost]],
        ]);
    }

    protected function receive(float $quantity, float $cost, string $item = 'item', string $warehouse = 'wh_a'): array
    {
        return $this->createAndPost('stock/goods-receipts', [
            'warehouse_id' => $this->ids[$warehouse],
            'supplier_id' => $this->ids['supplier'],
            'received_date' => self::DATE,
            'lines' => [['item_id' => $this->ids[$item], 'quantity' => $quantity, 'unit_cost' => $cost]],
        ]);
    }

    protected function adjust(float $quantity, ?float $cost = null, string $item = 'item', string $warehouse = 'wh_a'): array
    {
        return $this->createAndPost('stock/adjustments', [
            'warehouse_id' => $this->ids[$warehouse],
            'stock_adjustment_reason_id' => $this->ids[$quantity > 0 ? 'reason_in' : 'reason_out'],
            'adjustment_date' => self::DATE,
            'lines' => [['item_id' => $this->ids[$item], 'quantity' => $quantity, 'unit_cost' => $cost]],
        ]);
    }

    protected function invoiceBody(float $quantity, float $price, string $item = 'item', string $warehouse = 'wh_a', array $overrides = []): array
    {
        return array_merge([
            'customer_id' => $this->ids['customer'],
            'warehouse_id' => $this->ids[$warehouse],
            'currency_id' => $this->ids['usd'],
            'invoice_date' => self::DATE,
            'lines' => [['item_id' => $this->ids[$item], 'quantity' => $quantity, 'unit_price' => $price]],
        ], $overrides);
    }

    /** A posted sales invoice. */
    protected function sell(float $quantity, float $price = 10, string $item = 'item', string $warehouse = 'wh_a', array $overrides = []): array
    {
        return $this->send('POST', 'sales-invoices/post', $this->invoiceBody($quantity, $price, $item, $warehouse, $overrides))
            ->assertSuccessful()
            ->json('data');
    }

    /** A posted return of goods from an invoice. */
    protected function creditNote(array $invoice, float $quantity, array $line = []): array
    {
        return $this->createAndPost('sales-credit-notes', [
            'sales_invoice_id' => $invoice['id'],
            'type' => 'return',
            'credit_date' => self::DATE,
            'reason' => 'Returned',
            'lines' => [array_merge([
                'sales_invoice_line_id' => $this->lineId($invoice),
                'quantity' => $quantity,
                'restock' => true,
            ], $line)],
        ]);
    }

    protected function dispatchTransfer(float $quantity, string $from = 'wh_a', string $to = 'wh_b', string $item = 'item'): array
    {
        return $this->createAndPost('stock/transfers', [
            'from_warehouse_id' => $this->ids[$from],
            'to_warehouse_id' => $this->ids[$to],
            'lines' => [['item_id' => $this->ids[$item], 'quantity' => $quantity]],
        ], 'dispatch');
    }

    protected function transfer(float $quantity, string $from = 'wh_a', string $to = 'wh_b', string $item = 'item'): array
    {
        $sent = $this->dispatchTransfer($quantity, $from, $to, $item);

        return $this->send('POST', "stock/transfers/{$sent['id']}/receive", [
            'lines' => [['stock_transfer_line_id' => $this->lineId($sent), 'quantity' => $quantity]],
        ])->assertOk()->json('data');
    }

    protected function countStock(float $counted, ?float $cost = null, string $item = 'item', string $warehouse = 'wh_a'): array
    {
        return $this->createAndPost('stock/stock-counts', [
            'warehouse_id' => $this->ids[$warehouse],
            'count_date' => self::DATE,
            'lines' => [['item_id' => $this->ids[$item], 'counted_quantity' => $counted, 'unit_cost' => $cost]],
        ]);
    }

    protected function purchase(float $quantity, float $price, string $item = 'item', array $overrides = []): array
    {
        return $this->createAndPost('purchase-invoices', array_merge([
            'supplier_id' => $this->ids['supplier'],
            'warehouse_id' => $this->ids['wh_a'],
            'currency_id' => $this->ids['usd'],
            'invoice_date' => self::DATE,
            'lines' => [['item_id' => $this->ids[$item], 'quantity' => $quantity, 'unit_price' => $price]],
        ], $overrides));
    }

    protected function lineId(array $document): int
    {
        return (int) ($document['lines'][0]['id'] ?? 0);
    }

    // ---------------------------------------------------------------- checks

    /** Quantity and value on hand for one item in one warehouse. */
    protected function assertStock(float $quantity, float $value, string $item = 'item', string $warehouse = 'wh_a'): void
    {
        $row = $this->tenant->run(fn () => StockBalance::query()
            ->where('item_id', $this->ids[$item])
            ->where('warehouse_id', $this->ids[$warehouse])
            ->selectRaw('COALESCE(SUM(quantity),0) q, COALESCE(SUM(inventory_value),0) v')
            ->toBase()->first());

        $this->assertEqualsWithDelta($quantity, (float) $row->q, 0.000001, "{$item} quantity in {$warehouse}");
        $this->assertEqualsWithDelta($value, (float) $row->v, 0.0001, "{$item} value in {$warehouse}");
    }

    /** Balance of the account behind a role (debit positive). */
    protected function assertAccount(float $expected, AccountRole $role): void
    {
        $this->assertEqualsWithDelta($expected, $this->accountBalance($role), 0.0001, "Balance of {$role->value}");
    }

    protected function accountBalance(AccountRole $role): float
    {
        return $this->tenant->run(function () use ($role): float {
            $accountId = (int) AccountMapping::query()->where('role', $role->value)->value('account_id');

            return (float) DB::table('journal_entry_lines as l')
                ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
                ->where('e.status', '!=', 'draft')
                ->where('l.account_id', $accountId)
                ->selectRaw('COALESCE(SUM(l.debit - l.credit), 0) AS b')
                ->value('b');
        });
    }

    /**
     * What must always be true, whatever was posted:
     * every journal entry balances, stock value equals the Inventory account, the customer and supplier ledgers
     * equal their control accounts in every currency, and FIFO layers add up to the stock on hand.
     */
    protected function assertBooksHold(): void
    {
        $this->tenant->run(function (): void {
            $unbalanced = DB::table('journal_entry_lines')
                ->groupBy('journal_entry_id')
                ->havingRaw('SUM(debit) <> SUM(credit)')
                ->pluck('journal_entry_id')->all();
            $this->assertSame([], $unbalanced, 'Unbalanced journal entries');

            $layers = DB::table('inventory_cost_layers')
                ->groupBy('item_id', 'warehouse_id')
                ->selectRaw('item_id, warehouse_id, SUM(quantity_remaining) q, SUM(quantity_remaining * unit_cost) v')
                ->get()->keyBy(fn (object $r): string => $r->item_id.'|'.$r->warehouse_id);
            $balances = DB::table('stock_balances')
                ->groupBy('item_id', 'warehouse_id')
                ->selectRaw('item_id, warehouse_id, SUM(quantity) q, SUM(inventory_value) v')
                ->get();
            $usesLayers = in_array(CompanySetting::singleton()->inventory_costing_method->value, ['fifo', 'actual'], true);
            foreach ($balances as $b) {
                if (! $usesLayers) {
                    break;
                }
                $layer = $layers->get($b->item_id.'|'.$b->warehouse_id);
                $this->assertEqualsWithDelta(max(0, (float) $b->q), (float) ($layer->q ?? 0), 0.000001, 'Cost layers quantity = stock on hand');
                if ((float) $b->q >= 0) {
                    $this->assertEqualsWithDelta((float) $b->v, (float) ($layer->v ?? 0), 0.05, 'Cost layers value = stock value');
                }
            }
        });

        $sums = $this->tenant->run(fn (): array => [
            'stock' => (float) DB::table('stock_balances')->sum('inventory_value'),
        ]);
        $this->assertEqualsWithDelta($sums['stock'], $this->accountBalance(AccountRole::Inventory), 0.0001, 'Stock value = Inventory account');
        foreach (['customer' => AccountRole::Receivable, 'supplier' => AccountRole::Payable] as $party => $role) {
            $ledger = $this->tenant->run(fn (): array => DB::table("{$party}_ledger_entries")->groupBy('currency_id')
                ->selectRaw('currency_id, SUM(debit - credit) b')->pluck('b', 'currency_id')->all());
            foreach ($ledger as $currencyId => $balance) {
                // The supplier ledger may be kept debit- or credit-positive: only the size has to match.
                $account = $this->accountInCurrency($role, (int) $currencyId);
                $this->assertEqualsWithDelta(abs((float) $balance), abs($account), 0.0001, ucfirst($party)." ledger = {$role->value} account (currency {$currencyId})");
            }
        }
    }

    private function accountInCurrency(AccountRole $role, int $currencyId): float
    {
        $primary = $currencyId === $this->ids['usd'];

        return $this->tenant->run(fn (): float => (float) DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('e.status', '!=', 'draft')
            ->where('l.account_id', (int) AccountMapping::query()->where('role', $role->value)->value('account_id'))
            ->when(
                $primary,
                fn ($q) => $q->where(fn ($w) => $w->whereNull('l.currency_id')->orWhere('l.currency_id', $currencyId)),
                fn ($q) => $q->where('l.currency_id', $currencyId),
            )
            ->selectRaw('COALESCE(SUM('.($primary ? 'l.debit - l.credit' : 'l.amount_currency').'), 0) b')
            ->value('b'));
    }

    // ---------------------------------------------------------------- company

    /** @return array<string, int|string> */
    private function seedCompany(): array
    {
        $usd = Currency::query()->create(['name' => 'US Dollar', 'code' => 'USD', 'iso_code' => 'USD', 'symbol' => '$', 'is_active' => true]);
        CompanySetting::singleton()->update([
            'primary_currency_id' => $usd->id,
            'tax_enabled' => true,
            'tax_price_mode' => 'exclusive',
            'allow_negative_stock' => false,
            'inventory_costing_method' => 'moving_average',
        ]);
        app(CompanySettingService::class)->forgetCache();

        $vat = VatGroup::query()->create(['abrv' => 'VAT11', 'name' => 'VAT 11', 'percentage' => 11, 'is_default' => true, 'is_active' => true]);
        $unitGroup = (int) UnitGroup::query()->where('code', 'COUNT')->valueOrFail('id');
        $uom = (int) UnitOfMeasurement::query()->where('code', 'EA')->valueOrFail('id');
        $type = (int) ItemType::query()->where('code', 'INVENTORY')->valueOrFail('id');
        $item = fn (string $code): string => $this->makeItem($code, $type, $unitGroup, $uom, (int) $vat->id);

        $cash = PaymentMethod::query()->create(['code' => 'CASH', 'name' => 'Cash', 'type' => 'cash', 'requires_reference' => false, 'is_active' => true]);
        $cashAccount = (string) Account::query()->whereKey(AccountMapping::query()->where('role', AccountRole::Cash->value)->value('account_id'))->value('code');

        return [
            'usd' => (int) $usd->id,
            'vat' => (int) $vat->id,
            'uom' => $uom,
            'wh_a' => $this->makeWarehouse('A', true),
            'wh_b' => $this->makeWarehouse('B', false),
            'item' => $item('ITEM-1'),
            'item2' => $item('ITEM-2'),
            'customer' => (string) Customer::query()->create(['name' => 'Customer', 'type' => 'individual', 'status' => 'active'])->id,
            'supplier' => (string) Supplier::query()->create(['name' => 'Supplier', 'is_active' => true, 'is_vat_registered' => true, 'vat_number' => 'VAT-1'])->id,
            'reason_in' => (int) StockAdjustmentReason::query()->create(['code' => 'TIN', 'name' => 'In', 'direction' => 'increase', 'is_active' => true])->id,
            'reason_out' => (int) StockAdjustmentReason::query()->create(['code' => 'TOUT', 'name' => 'Out', 'direction' => 'decrease', 'is_active' => true])->id,
            'cash_method' => (int) $cash->id,
            'cash_box' => $this->linkCashBank((int) $cash->id, (int) $usd->id, $cashAccount),
        ];
    }

    private function makeWarehouse(string $code, bool $default): int
    {
        return (int) Warehouse::query()->create([
            'name' => 'Warehouse '.$code,
            'shortcut_name' => 'WH-'.$code,
            'type' => WarehouseType::Central,
            'manager_id' => $this->tenantUser->id,
            'is_active' => true,
            'is_default' => $default,
            'is_default_sales' => $default,
            'is_default_production' => $default,
            'is_default_purchase' => $default,
            'is_default_storage' => $default,
        ])->id;
    }

    private function makeItem(string $code, int $typeId, int $unitGroupId, int $uomId, int $vatId): string
    {
        $item = Item::query()->create([
            'name' => $code,
            'item_code' => $code,
            'item_type_id' => $typeId,
            'unit_group_id' => $unitGroupId,
            'base_uom_id' => $uomId,
            'vat_group_id' => $vatId,
            'track_inventory' => true,
            'allow_sale' => true,
            'allow_purchase' => true,
            'allow_return' => true,
            'is_active' => true,
        ]);
        ItemUom::query()->create([
            'item_id' => $item->id,
            'uom_id' => $uomId,
            'conversion_factor' => 1,
            'selling_price' => 10,
            'cost_price' => 1,
            'is_base' => true,
            'is_default_sale' => true,
            'is_default_purchase' => true,
        ]);

        return (string) $item->id;
    }
}
