<?php

declare(strict_types=1);

namespace Tests\Feature\Money;

use App\Modules\Accounting\Enums\AccountRole;
use App\Modules\CompanySetting\Models\CompanySetting;
use App\Modules\Inventory\Item\Models\BundleItem;
use App\Modules\Inventory\Item\Models\Item;
use App\Modules\Inventory\Item\Models\ItemUom;
use App\Modules\Inventory\Item\Support\BundleItemRules;
use App\Modules\Inventory\ItemType\Models\ItemType;
use App\Modules\Inventory\Stock\Models\InventoryLot;
use App\Modules\Inventory\Stock\Models\InventorySerial;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/** A gift box of one phone (serials) and two creams (lots): picked on the invoice or delivery note line. */
class BundleSalesTest extends MoneyTestCase
{
    private int $lotA;

    private int $lotB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant->run(function (): void {
            $phone = Item::query()->findOrFail($this->ids['item']);
            $phone->update(['name' => 'Phone', 'track_serials' => true]);
            $cream = Item::query()->findOrFail($this->ids['item2']);
            $cream->update(['name' => 'Cream', 'track_lots' => true]);

            $box = $phone->replicate(['id', 'item_code', 'name']);
            $box->forceFill([
                'name' => 'Gift box', 'item_code' => 'BOX', 'track_serials' => false, 'track_inventory' => false,
                'item_type_id' => ItemType::query()->where('code', BundleItemRules::BUNDLE_TYPE_CODE)->valueOrFail('id'),
            ])->save();
            $this->ids['box_uom'] = (int) ItemUom::query()->create([
                'item_id' => $box->id, 'uom_id' => $this->ids['uom'], 'conversion_factor' => 1, 'selling_price' => 150,
                'is_base' => true, 'is_default_sale' => true, 'is_default_purchase' => true,
            ])->id;
            BundleItem::query()->create(['bundle_item_id' => $box->id, 'child_item_id' => $phone->id, 'quantity' => 1]);
            BundleItem::query()->create(['bundle_item_id' => $box->id, 'child_item_id' => $cream->id, 'quantity' => 2]);
            $this->ids['box'] = (string) $box->id;
        });

        if ($this->dataName() === 'fifo') {
            $this->costing('fifo');
        }
        $this->createAndPost('stock/goods-receipts', [
            'warehouse_id' => $this->ids['wh_a'],
            'supplier_id' => $this->ids['supplier'],
            'received_date' => self::DATE,
            'lines' => [
                ['item_id' => $this->ids['item'], 'quantity' => 3, 'unit_cost' => 100, 'serial_numbers' => ['S1', 'S2', 'S3']],
                ['item_id' => $this->ids['item2'], 'quantity' => 3, 'unit_cost' => 5, 'lot_number' => 'LA'],
                ['item_id' => $this->ids['item2'], 'quantity' => 3, 'unit_cost' => 7, 'lot_number' => 'LB'],
            ],
        ]);
        [$this->lotA, $this->lotB] = $this->tenant->run(fn (): array => [
            (int) InventoryLot::query()->where('lot_number', 'LA')->valueOrFail('id'),
            (int) InventoryLot::query()->where('lot_number', 'LB')->valueOrFail('id'),
        ]);
    }

    /** @return array<string, array{string}> */
    public static function methods(): array
    {
        return ['moving average' => ['moving_average'], 'fifo' => ['fifo']];
    }

    public function test_a_bought_bundle_never_touches_component_stock(): void
    {
        $this->item('box', ['allow_purchase' => true]);
        $invoice = $this->purchase(1, 50, 'box');
        $this->createAndPost('purchase-debit-notes', [
            'purchase_invoice_id' => $invoice['id'],
            'type' => 'return',
            'debit_date' => self::DATE,
            'reason' => 'Damaged',
            'lines' => [['purchase_invoice_line_id' => $this->lineId($invoice), 'quantity' => 1, 'warehouse_id' => $this->ids['wh_a']]],
        ]);
        $this->assertStock(3, 300);
        $this->assertStock(6, 36, 'item2');
        $this->assertAccount(0, AccountRole::NonStockPurchase);
        $this->assertAccount(0, AccountRole::Payable);
    }

    public function test_the_screen_is_told_what_to_pick(): void
    {
        $this->send('GET', "items/{$this->ids['box']}/invoice-line-setup")->assertOk()
            ->assertJsonCount(2, 'data.bundle_components')
            ->assertJsonPath('data.bundle_components.0.name', 'Phone')
            ->assertJsonPath('data.bundle_components.0.track_serials', true)
            ->assertJsonPath('data.bundle_components.1.quantity', '2.000000')
            ->assertJsonPath('data.bundle_components.1.track_lots', true);
        $this->send('GET', "items/{$this->ids['item']}/invoice-line-setup")->assertOk()->assertJsonCount(0, 'data.bundle_components');
    }

    #[DataProvider('methods')]
    public function test_one_invoice_takes_the_goods_charges_the_customer_and_records_the_cost(string $method): void
    {
        $this->assertSame($method, $this->tenant->run(fn () => CompanySetting::singleton()->inventory_costing_method->value));
        $invoice = $this->sellBox(1, [$this->phone('S2'), $this->cream($this->lotA)]);

        $this->assertAccount(-150, AccountRole::SalesRevenue);
        $this->assertAccount(166.5, AccountRole::Receivable);
        $this->assertAccount(110, AccountRole::CostOfGoodsSold);
        $this->assertStock(2, 200);
        $this->assertStock(4, 26, 'item2');
        $this->assertSerial('S2', InventorySerial::STATUS_SOLD);
        $this->assertSame('LA', $invoice['lines'][0]['components'][1]['lot_number']);

        $this->reverse('sales-invoices', $invoice['id'])->assertOk();
        $this->assertStock(3, 300);
        $this->assertStock(6, 36, 'item2');
        $this->assertSerial('S2', InventorySerial::STATUS_IN_STOCK);
        $this->assertAccount(0, AccountRole::CostOfGoodsSold);
    }

    public function test_two_boxes_split_over_two_lots(): void
    {
        $invoice = $this->sellBox(2, [$this->phone('S1', 'S3'), $this->cream($this->lotA, 3), $this->cream($this->lotB, 1)]);
        $this->assertAccount(200 + 15 + 7, AccountRole::CostOfGoodsSold);

        // One box comes back: its phone and creams go where they came from, at what they cost.
        $note = $this->creditNote($invoice, 1, ['components' => [$this->phone('S3'), $this->cream($this->lotA, 2)]]);
        $this->assertSerial('S3', InventorySerial::STATUS_IN_STOCK);
        $this->assertSerial('S1', InventorySerial::STATUS_SOLD);
        $this->assertAccount(100 + 5 + 7, AccountRole::CostOfGoodsSold);

        // Lot A sold 3 and got 2 back: 2 more is too many.
        $this->send('POST', 'sales-credit-notes', $this->returnBody($invoice, 1, [$this->phone('S1'), $this->cream($this->lotA, 2)]))
            ->assertCreated();
        $second = $this->send('POST', 'sales-credit-notes', $this->returnBody($invoice, 1, [$this->phone('S1'), $this->cream($this->lotA, 2)]))->json('data.id');
        $this->send('POST', "sales-credit-notes/{$second}/post")->assertStatus(422)->assertJsonPath('code', 'BUNDLE_COMPONENT_LOT_OVER_RETURNED');

        $this->reverse('sales-credit-notes', $note['id'])->assertOk();
        $this->assertSerial('S3', InventorySerial::STATUS_SOLD);
    }

    public function test_a_full_return_needs_no_picking(): void
    {
        $invoice = $this->sellBox(1, [$this->phone('S1'), $this->cream($this->lotB)]);
        $this->creditNote($invoice, 1);
        $this->assertStock(3, 300);
        $this->assertStock(6, 36, 'item2');
        $this->assertSerial('S1', InventorySerial::STATUS_IN_STOCK);
        $this->assertAccount(0, AccountRole::CostOfGoodsSold);
        $this->assertAccount(0, AccountRole::Receivable);
    }

    public function test_a_return_written_off_as_waste_keeps_the_cost_out_of_stock(): void
    {
        $invoice = $this->sellBox(1, [$this->phone('S1'), $this->cream($this->lotB)]);
        $this->creditNote($invoice, 1, ['return_action' => 'waste', 'restock' => false]);
        $this->assertStock(2, 200);
        $this->assertAccount(114, AccountRole::WasteExpense);
        $this->assertAccount(0, AccountRole::CostOfGoodsSold);
    }

    public function test_returning_something_that_was_not_sold_is_refused(): void
    {
        $invoice = $this->sellBox(1, [$this->phone('S1'), $this->cream($this->lotA)]);
        $this->send('POST', 'sales-credit-notes', $this->returnBody($invoice, 1, [$this->phone('S2'), $this->cream($this->lotA)]))
            ->assertStatus(422)->assertJsonPath('code', 'STOCK_SERIAL_NOT_ON_SOURCE');
        $this->send('POST', 'sales-credit-notes', $this->returnBody($invoice, 1, [$this->phone('S1'), $this->cream($this->lotB)]))
            ->assertStatus(422)->assertJsonPath('code', 'BUNDLE_COMPONENT_LOT_NOT_SOLD');
    }

    public function test_a_draft_may_be_incomplete_but_posting_needs_every_lot_and_serial(): void
    {
        $draft = $this->send('POST', 'sales-invoices', $this->boxBody(1, [$this->cream($this->lotA)]))->assertCreated()->json('data.id');
        $this->send('POST', "sales-invoices/{$draft}/post")->assertStatus(422)->assertJsonPath('code', 'STOCK_SERIAL_COUNT_MISMATCH');

        $this->sendBox(1, [$this->phone('S1')])->assertStatus(422)->assertJsonPath('code', 'BUNDLE_COMPONENT_LOTS_INCOMPLETE');
        $this->sendBox(2, [$this->phone('S1'), $this->cream($this->lotA, 2)])->assertStatus(422);
        $this->sendBox(1, [$this->phone('S1', 'S2'), $this->cream($this->lotA)])->assertStatus(422)->assertJsonPath('code', 'STOCK_SERIAL_COUNT_MISMATCH');
        $this->sendBox(1, [$this->phone('S9'), $this->cream($this->lotA)])->assertStatus(422);
        $this->sendBox(1, [$this->phone('S1'), $this->cream($this->lotA, 2), $this->cream($this->lotB, 1)])->assertStatus(422)->assertJsonPath('code', 'BUNDLE_COMPONENT_LOTS_INCOMPLETE');
        $this->sendBox(1, [$this->phone('S1'), $this->cream($this->lotA), ['item_id' => $this->ids['box']]])->assertStatus(422)->assertJsonPath('code', 'BUNDLE_COMPONENT_UNKNOWN');
        $this->sendBox(1, [['item_id' => $this->ids['item'], 'serial_numbers' => ['S1']], ['item_id' => $this->ids['item2'], 'lot_id' => 999999]])
            ->assertStatus(422)->assertJsonPath('code', 'BUNDLE_COMPONENT_LOT_INVALID');
        $this->assertStock(3, 300);
        $this->assertAccount(0, AccountRole::SalesRevenue);
    }

    public function test_the_same_phone_is_not_sold_twice(): void
    {
        $this->sellBox(1, [$this->phone('S1'), $this->cream($this->lotA)]);
        $this->sendBox(1, [$this->phone('S1'), $this->cream($this->lotB)])->assertStatus(422);
        $this->assertStock(2, 200);
    }

    public function test_delivered_first_then_invoiced_and_returned(): void
    {
        $note = $this->createAndPost('delivery-notes', [
            'customer_id' => $this->ids['customer'],
            'warehouse_id' => $this->ids['wh_a'],
            'delivery_date' => self::DATE,
            'lines' => [['item_id' => $this->ids['box'], 'item_uom_id' => $this->ids['box_uom'], 'quantity' => 1, 'components' => [$this->phone('S3'), $this->cream($this->lotB)]]],
        ]);
        $this->assertStock(2, 200);
        $this->assertSerial('S3', InventorySerial::STATUS_SOLD);

        $draft = $this->send('POST', "delivery-notes/{$note['id']}/invoice")->assertSuccessful()->json('data');
        $invoice = $this->send('POST', "sales-invoices/{$draft['id']}/post")->assertOk()->json('data');
        // The goods left with the note: the invoice shows them and does not take them again.
        $this->assertStock(2, 200);
        $this->assertSame(['S3'], $invoice['lines'][0]['components'][0]['serial_numbers']);
        $this->assertAccount(114, AccountRole::CostOfGoodsSold);

        $this->creditNote($invoice, 1);
        $this->assertStock(3, 300);
        $this->assertSerial('S3', InventorySerial::STATUS_IN_STOCK);
        $this->assertAccount(0, AccountRole::CostOfGoodsSold);
    }

    public function test_the_invoice_prints(): void
    {
        $invoice = $this->sellBox(1, [$this->phone('S1'), $this->cream($this->lotA)]);
        $this->assertStringStartsWith('%PDF', (string) $this->send('GET', "sales-invoices/{$invoice['id']}/pdf?locale=ar")->assertOk()->getContent());
    }

    /** @return array<string, mixed> */
    private function phone(string ...$serials): array
    {
        return ['item_id' => $this->ids['item'], 'serial_numbers' => $serials];
    }

    /** @return array<string, mixed> */
    private function cream(int $lot, ?float $quantity = null): array
    {
        return ['item_id' => $this->ids['item2'], 'lot_id' => $lot, 'quantity' => $quantity];
    }

    private function boxBody(float $quantity, array $components): array
    {
        return $this->invoiceBody($quantity, 150, 'box', 'wh_a', [
            'lines' => [['item_id' => $this->ids['box'], 'quantity' => $quantity, 'unit_price' => 150, 'components' => $components]],
        ]);
    }

    private function sendBox(float $quantity, array $components): TestResponse
    {
        return $this->send('POST', 'sales-invoices/post', $this->boxBody($quantity, $components));
    }

    private function sellBox(float $quantity, array $components): array
    {
        return $this->sendBox($quantity, $components)->assertSuccessful()->json('data');
    }

    private function returnBody(array $invoice, float $quantity, array $components): array
    {
        return [
            'sales_invoice_id' => $invoice['id'],
            'type' => 'return',
            'credit_date' => now()->toDateString(),
            'reason' => 'Returned',
            'lines' => [[
                'sales_invoice_line_id' => $this->lineId($invoice), 'quantity' => $quantity, 'restock' => true, 'components' => $components,
            ]],
        ];
    }

    protected function creditNote(array $invoice, float $quantity, array $line = []): array
    {
        $body = $this->returnBody($invoice, $quantity, []);
        unset($body['lines'][0]['components']);
        $body['lines'][0] = array_merge($body['lines'][0], $line);

        return $this->createAndPost('sales-credit-notes', $body);
    }

    private function assertSerial(string $number, string $status): void
    {
        $this->assertSame($status, $this->tenant->run(fn () => InventorySerial::query()->where('serial_number', $number)->value('status')), "Serial {$number}");
    }
}
