<?php

declare(strict_types=1);

namespace Tests\Feature\Money;

use App\Models\User;
use App\Modules\Accounting\Enums\AccountRole;
use App\Modules\Branch\Models\Branch;
use App\Modules\Inventory\Item\Models\ItemUom;
use App\Modules\Rbac\Models\Permission;
use App\Modules\Rbac\Models\Role;
use App\Modules\Rbac\Models\RolePermission;
use App\Modules\Supplier\Models\Supplier;
use App\Services\PermissionService;

/** Who sees cost prices, and suppliers that cannot charge VAT. */
class CostAndVatRulesTest extends MoneyTestCase
{
    public function test_only_roles_allowed_see_cost_prices_and_they_are_kept_on_save(): void
    {
        $this->signInAs(['sales_invoices' => ['can_view' => true, 'can_add' => true], 'items' => ['can_view' => true, 'can_edit' => true]]);
        $this->send('GET', "items/{$this->ids['item']}/invoice-line-setup")->assertOk()->assertJsonPath('data.item_uoms.0.cost_price', null);
        $uoms = $this->send('GET', "items/{$this->ids['item']}/item-uoms")->assertOk()->json('data');
        $this->assertNull($uoms[0]['cost_price']);

        // Saving the unit without the cost does not wipe it.
        $this->send('PUT', "items/{$this->ids['item']}/item-uoms/{$uoms[0]['id']}", ['selling_price' => 12, 'cost_price' => null])->assertOk();
        $this->assertSame('1.000000', $this->tenant->run(fn () => (string) ItemUom::query()->whereKey($uoms[0]['id'])->value('cost_price')));

        $this->signInAs(['sales_invoices' => ['can_view' => true, 'can_add' => true], 'cost_prices' => ['can_view' => true]]);
        $this->send('GET', "items/{$this->ids['item']}/invoice-line-setup")->assertOk()->assertJsonPath('data.item_uoms.0.cost_price', '1.000000');
    }

    public function test_a_supplier_that_is_not_vat_registered_charges_no_vat(): void
    {
        $this->tenant->run(fn () => Supplier::query()->whereKey($this->ids['supplier'])->update(['is_vat_registered' => false, 'vat_number' => null]));
        $invoice = $this->purchase(10, 1);
        $this->assertSame('10.0000', $invoice['grand_total']);
        $this->assertAccount(0, AccountRole::VatInput);
        $this->assertAccount(-10, AccountRole::Payable);

        $this->tenant->run(fn () => Supplier::query()->whereKey($this->ids['supplier'])->update(['is_vat_registered' => true, 'vat_number' => 'VAT-1']));
        $this->assertSame('11.1000', $this->purchase(10, 1)['grand_total']);
    }

    /**
     * @param  array<string, array<string, bool>>  $grants
     */
    private function signInAs(array $grants): void
    {
        $this->token = $this->tenant->run(function () use ($grants): string {
            $role = Role::query()->create(['name' => 'Rules '.count(Role::query()->get()), 'is_active' => true]);
            foreach ($grants as $resource => $flags) {
                RolePermission::query()->create([
                    'role_id' => $role->id,
                    'permission_id' => (int) Permission::query()->where('resource_key', $resource)->valueOrFail('id'),
                    ...$flags,
                ]);
            }
            $user = User::factory()->create(['is_active' => true]);
            $user->branches()->attach(Branch::query()->where('is_default', true)->value('id'), ['role_id' => $role->id]);
            app(PermissionService::class)->invalidateCacheForAllUsers();

            return $user->createToken('rules')->plainTextToken;
        });
    }
}
