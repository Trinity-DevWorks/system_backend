<?php

declare(strict_types=1);

namespace Tests\Feature\Money;

use App\Models\User;
use App\Modules\Branch\Models\Branch;
use App\Modules\Lookup\Support\LookupAccess;
use App\Modules\Rbac\Models\Permission;
use App\Modules\Rbac\Models\Role;
use App\Modules\Rbac\Models\RolePermission;
use App\Services\PermissionService;

/** A form's dropdowns: a role that may use a document can fill its form, and sees nothing more than that. */
class LookupTest extends MoneyTestCase
{
    protected bool $checkBooks = false;

    private int $users = 0;

    private string $userId = '';

    public function test_each_role_reads_exactly_the_lookups_its_documents_use(): void
    {
        $definitions = LookupAccess::definitions();
        $resources = [];
        foreach ($definitions as $definition) {
            $resources = [...$resources, $definition['resource'], ...$definition['used_by']];
        }
        $problems = $this->tenant->run(function () use ($definitions, $resources): array {
            $problems = [];
            $permissions = app(PermissionService::class);
            foreach (array_unique($resources) as $resource) {
                $role = Role::query()->create(['name' => 'Only '.$resource, 'is_active' => true]);
                RolePermission::query()->create([
                    'role_id' => $role->id,
                    'permission_id' => (int) Permission::query()->where('resource_key', $resource)->valueOrFail('id'),
                    'can_view' => true,
                    'can_add' => true,
                ]);
                $user = User::factory()->create(['email' => "only-{$resource}@test.local", 'is_active' => true]);
                $user->branches()->attach(Branch::query()->where('is_default', true)->value('id'), ['role_id' => $role->id]);
                $permissions->invalidateCacheForUser($user);
                foreach ($definitions as $name => $definition) {
                    $allowed = $definition['resource'] === $resource || in_array($resource, $definition['used_by'], true);
                    $access = LookupAccess::access($name, $user);
                    if (($access !== null) !== $allowed) {
                        $problems[] = "{$resource} → {$name}: ".($access ?? 'refused');
                    }
                }
            }

            return $problems;
        });
        // Over HTTP, for the busiest form: every lookup it uses answers, every other one is refused.
        $this->signInAs(['sales_invoices' => ['can_add' => true]]);
        foreach ($definitions as $name => $definition) {
            $allowed = in_array('sales_invoices', $definition['used_by'], true);
            $status = $this->send('GET', $this->path($name, $definition))->getStatusCode();
            if ($status !== ($allowed ? 200 : 403)) {
                $problems[] = "sales_invoices over HTTP → {$name}: {$status}";
            }
        }
        $this->assertSame([], $problems);
    }

    public function test_a_cashier_fills_an_invoice_without_the_lists_themselves(): void
    {
        $this->signInAs(['sales_invoices' => ['can_view' => true, 'can_add' => true]]);
        $boxes = $this->send('GET', 'lookups/cash-bank-accounts')->assertOk()->json('data');
        $this->assertNotEmpty($boxes);
        $this->assertArrayNotHasKey('balance', $boxes[0]);
        $this->assertArrayNotHasKey('opening_balance', $boxes[0]);
        $this->send('GET', 'lookups/warehouses')->assertOk()->assertJsonMissingPath('data.0.manager_id');
        $this->send('GET', 'lookups/invoice-items?context=sale')->assertOk();
        $this->send('GET', "items/{$this->ids['item']}/invoice-line-setup")->assertOk();
        $this->send('GET', "lookups/customer/{$this->ids['customer']}")->assertOk()->assertJsonPath('data.id', $this->ids['customer']);
        // The lists themselves stay closed.
        $this->send('GET', 'warehouses')->assertForbidden();
        $this->send('GET', 'cash-bank-accounts?section=names')->assertForbidden();
        $this->send('GET', "customers/{$this->ids['customer']}")->assertForbidden();
        $this->send('GET', "lookups/supplier/{$this->ids['supplier']}")->assertForbidden();
    }

    public function test_the_list_page_role_keeps_every_field(): void
    {
        $this->signInAs(['cash_bank_accounts' => ['can_view' => true]]);
        $this->assertArrayHasKey('balance', $this->send('GET', 'lookups/cash-bank-accounts')->assertOk()->json('data.0'));
    }

    public function test_a_role_without_permissions_reads_no_lookup(): void
    {
        $this->signInAs([]);
        foreach (LookupAccess::definitions() as $name => $definition) {
            $this->send('GET', $this->path($name, $definition))->assertForbidden();
        }
        $this->send('GET', 'lookups/nothing')->assertNotFound();
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function path(string $name, array $definition): string
    {
        return match ($name) {
            'customer' => "lookups/customer/{$this->ids['customer']}",
            'supplier' => "lookups/supplier/{$this->ids['supplier']}",
            'invoice-items' => 'lookups/invoice-items?context=sale',
            default => "lookups/{$name}",
        };
    }

    /**
     * @param  array<string, array<string, bool>>  $grants  resource => flags
     */
    private function signInAs(array $grants): void
    {
        $n = ++$this->users;
        $this->token = $this->tenant->run(function () use ($grants, $n): string {
            $role = Role::query()->create(['name' => 'Lookup '.$n, 'is_active' => true]);
            foreach ($grants as $resource => $flags) {
                RolePermission::query()->create([
                    'role_id' => $role->id,
                    'permission_id' => (int) Permission::query()->where('resource_key', $resource)->valueOrFail('id'),
                    ...$flags,
                ]);
            }
            $user = User::factory()->create(['name' => 'Lookup '.$n, 'email' => "lookup{$n}@test.local", 'is_active' => true]);
            $user->branches()->attach(Branch::query()->where('is_default', true)->value('id'), ['role_id' => $role->id]);
            app(PermissionService::class)->invalidateCacheForAllUsers();

            $this->userId = (string) $user->id;

            return $user->createToken('lookup')->plainTextToken;
        });
    }
}
