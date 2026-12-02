<?php

declare(strict_types=1);

namespace Tests\Feature\Money;

use App\Modules\Inventory\Item\Models\Item;
use Illuminate\Testing\TestResponse;

/** The costing method is free until stock is posted with it. */
class CostingMethodLockTest extends MoneyTestCase
{
    public function test_a_new_company_can_still_change_it(): void
    {
        $this->send('GET', 'company-settings')->assertOk()->assertJsonPath('data.inventory_costing_method_locked', false);
        $this->changeCompany('fifo')->assertOk()->assertJsonPath('data.inventory_costing_method', 'fifo');
        $this->changeItem('standard')->assertOk()->assertJsonPath('data.costing_method', 'standard');
        $this->changeItem(null)->assertOk();
    }

    public function test_the_company_method_is_locked_after_the_first_movement(): void
    {
        $opening = $this->opening(10, 1);
        $this->send('GET', 'company-settings')->assertOk()->assertJsonPath('data.inventory_costing_method_locked', true);
        $this->changeCompany('fifo')->assertStatus(422)->assertJsonPath('code', 'COSTING_METHOD_LOCKED');

        // Still locked when the stock is gone: its documents can still be reversed or returned.
        $this->reverse('stock/opening-stocks', $opening['id'])->assertOk();
        $this->assertStock(0, 0);
        $this->changeCompany('fifo')->assertStatus(422);

        // Everything else on the page can still be saved.
        $this->changeCompany('moving_average', ['allow_negative_stock' => true])->assertOk()->assertJsonPath('data.allow_negative_stock', true);
    }

    public function test_the_company_method_stays_free_when_only_items_with_their_own_have_moved(): void
    {
        $this->changeItem('fifo')->assertOk();
        $this->opening(10, 1);
        $this->changeCompany('standard')->assertOk();
        $this->assertStock(10, 10);
    }

    public function test_an_item_with_movements_keeps_its_method(): void
    {
        $this->opening(10, 1);
        $this->send('GET', 'items/'.$this->ids['item'])->assertOk()->assertJsonPath('data.costing_method_locked', true);
        $this->send('GET', 'items/'.$this->ids['item2'])->assertOk()->assertJsonPath('data.costing_method_locked', false);

        $this->changeItem('fifo')->assertStatus(422)->assertJsonPath('code', 'ITEM_COSTING_METHOD_LOCKED');
        // Naming the method it already uses changes nothing.
        $this->changeItem('moving_average')->assertOk();
        $this->changeItem(null)->assertOk();
        // An item that never moved is free.
        $this->changeItem('fifo', 'item2')->assertOk();
    }

    public function test_turning_stock_tracking_off_and_on_is_not_a_way_around_it(): void
    {
        $this->changeItem('fifo')->assertOk();
        $opening = $this->opening(10, 1);
        $this->reverse('stock/opening-stocks', $opening['id'])->assertOk();

        $this->send('PUT', 'items/'.$this->ids['item'], $this->itemBody('item', ['track_inventory' => false, 'costing_method' => null]))->assertOk();
        $this->assertSame('fifo', $this->tenant->run(fn () => Item::query()->whereKey($this->ids['item'])->value('costing_method')));
    }

    private function changeCompany(string $method, array $extra = []): TestResponse
    {
        $current = $this->send('GET', 'company-settings')->assertOk()->json('data');
        $body = array_intersect_key($current, array_flip([
            'primary_currency_id', 'country', 'preferred_language', 'timezone', 'date_format', 'number_format', 'tax_enabled', 'tax_price_mode',
            'allow_negative_stock', 'price_rounding_mode', 'price_decimal_places', 'fiscal_year_start_month', 'budget_warnings_enabled', 'budget_warning_scope',
        ]));

        return $this->send('PUT', 'company-settings', [...$body, 'inventory_costing_method' => $method, ...$extra]);
    }

    private function changeItem(?string $method, string $item = 'item'): TestResponse
    {
        return $this->send('PUT', 'items/'.$this->ids[$item], $this->itemBody($item, ['costing_method' => $method]));
    }

    private function itemBody(string $item, array $extra): array
    {
        $row = $this->tenant->run(fn (): array => Item::query()->findOrFail($this->ids[$item])->only([
            'name', 'item_code', 'item_type_id', 'unit_group_id', 'base_uom_id', 'vat_group_id', 'track_inventory',
            'allow_sale', 'allow_purchase', 'allow_return', 'is_active', 'costing_method',
        ]));

        return [...$row, ...$extra];
    }
}
