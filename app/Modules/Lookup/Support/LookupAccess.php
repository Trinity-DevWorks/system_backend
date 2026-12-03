<?php

declare(strict_types=1);

namespace App\Modules\Lookup\Support;

use App\Models\User;
use App\Modules\Accounting\Http\Controllers\AccountController;
use App\Modules\Branch\Http\Controllers\BranchController;
use App\Modules\Brand\Http\Controllers\BrandController;
use App\Modules\Category\Http\Controllers\CategoryController;
use App\Modules\Currency\Http\Controllers\CurrencyController;
use App\Modules\Customer\Http\Controllers\CustomerController;
use App\Modules\Customer\Http\Controllers\CustomerGroupController;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Item\Http\Controllers\ItemController;
use App\Modules\Inventory\ItemVariant\Http\Controllers\ItemVariantController;
use App\Modules\Inventory\Stock\Http\Controllers\StockAdjustmentReasonController;
use App\Modules\Inventory\UnitGroup\Http\Controllers\UnitGroupController;
use App\Modules\Inventory\UnitOfMeasurement\Http\Controllers\UnitOfMeasurementController;
use App\Modules\PaymentMethod\Http\Controllers\PaymentMethodController;
use App\Modules\PaymentTerm\Http\Controllers\PaymentTermController;
use App\Modules\Rbac\Http\Controllers\RoleController;
use App\Modules\Rbac\Http\Controllers\UserController;
use App\Modules\Sales\PriceList\Http\Controllers\PriceListController;
use App\Modules\Salesman\Http\Controllers\SalesmanController;
use App\Modules\Supplier\Http\Controllers\SupplierController;
use App\Modules\Supplier\Http\Controllers\SupplierGroupController;
use App\Modules\Supplier\Models\Supplier;
use App\Modules\Treasury\Http\Controllers\CashBankAccountController;
use App\Modules\VatGroup\Http\Controllers\VatGroupController;
use App\Modules\Warehouse\Http\Controllers\WarehouseController;
use App\Services\PermissionService;

/**
 * What a form may look up. A dropdown needs its list even when the role cannot open that list's own page:
 * a cashier who may add invoices must be able to pick a warehouse. Each lookup names its own resource (whose
 * View gives the full rows, as the list page has them) and the documents whose users may look it up (they
 * get the same rows without balances, contact details and other details the form does not show).
 */
final class LookupAccess
{
    private const SALES = ['sales_invoices', 'sales_orders', 'sales_quotations', 'delivery_notes', 'sales_credit_notes', 'customer_receipts', 'customer_refunds', 'customer_cheques'];

    private const PURCHASING = ['purchase_invoices', 'purchase_debit_notes', 'supplier_payments', 'supplier_refunds', 'landed_costs', 'stock'];

    private const TREASURY = ['treasury_transfers', 'expense_vouchers', 'recurring_entries', 'deferral_schedules'];

    private const ACCOUNTING = ['journal_entries', 'recurring_entries', 'deferral_schedules', 'fixed_assets', 'fixed_asset_categories', 'budgets', 'currency_revaluations', 'account_mappings', 'vat_settlements'];

    private const ITEM_SETUP = ['items', 'price_changes', 'price_lists', 'scale_labels', 'scale_exports', 'scale_barcode_formats'];

    private const REPORTS = ['business_reports', 'accounting_reports'];

    /** Keys a lookup never returns to a role that only uses it in a form. */
    private const PRIVATE_KEYS = [
        'balance', 'balance_primary', 'opening_balance', 'opening_date', 'debit', 'credit', 'iban', 'account_number',
        'commission_type', 'commission_value', 'target_amount', 'hire_date', 'permissions', 'notes', 'address', 'email',
        'manager_id', 'manager_name', 'acceptable_amount_overdue',
    ];

    /**
     * name => [own resource, controller, method, fixed query, documents that may use it]
     *
     * @return array<string, array{resource: string, controller: class-string, method: string, query: array<string, string>, used_by: list<string>, model: class-string|null}>
     */
    public static function definitions(): array
    {
        $names = ['section' => 'names'];
        $sales = self::SALES;
        $purchasing = self::PURCHASING;

        return [
            'warehouses' => self::def('warehouses', WarehouseController::class, $names, [...$sales, ...$purchasing, 'stock', 'users', 'salesmen', 'items', ...self::REPORTS, 'price_changes', 'scale_exports']),
            'currencies' => self::def('currencies', CurrencyController::class, $names, [...$sales, ...$purchasing, ...self::TREASURY, ...self::ACCOUNTING, 'customers', 'suppliers', 'price_lists', 'cash_bank_accounts', 'payment_methods', 'items', 'scale_barcode_formats', ...self::REPORTS]),
            'currency-rates' => self::def('currencies', CurrencyController::class, [], [...$sales, ...$purchasing, ...self::TREASURY, ...self::ACCOUNTING, 'customers', 'suppliers', 'price_lists', 'items'], 'pairRates'),
            'payment-methods' => self::def('payment_methods', PaymentMethodController::class, $names, [...$sales, ...$purchasing, ...self::TREASURY, 'customers', 'suppliers', 'cash_bank_accounts']),
            'payment-terms' => self::def('payment_terms', PaymentTermController::class, $names, [...$sales, ...$purchasing, 'customers', 'suppliers']),
            'salesmen' => self::def('salesmen', SalesmanController::class, $names, [...$sales, 'customers', 'customer_groups', ...self::REPORTS]),
            'vat-groups' => self::def('vat_groups', VatGroupController::class, $names, [...$sales, ...$purchasing, ...self::TREASURY, 'items', 'customers', 'suppliers', 'vat_settlements', 'accounting_reports']),
            'unit-groups' => self::def('unit_groups', UnitGroupController::class, $names, [...self::ITEM_SETUP, ...$sales, ...$purchasing, 'unit_of_measurements']),
            'unit-of-measurements' => self::def('unit_of_measurements', UnitOfMeasurementController::class, $names, [...self::ITEM_SETUP, ...$sales, ...$purchasing]),
            'categories' => self::def('categories', CategoryController::class, $names, [...self::ITEM_SETUP, 'stock', ...self::REPORTS]),
            'brands' => self::def('brands', BrandController::class, $names, [...self::ITEM_SETUP, 'stock', ...self::REPORTS]),
            'item-attributes' => self::def('item_attributes', ItemVariantController::class, $names, self::ITEM_SETUP, 'attributesIndex'),
            'price-lists' => self::def('price_lists', PriceListController::class, $names, [...$sales, 'customers', 'customer_groups', 'branches', 'items', 'price_changes']),
            'customer-groups' => self::def('customer_groups', CustomerGroupController::class, $names, ['customers', 'price_lists', ...self::REPORTS]),
            'supplier-groups' => self::def('supplier_groups', SupplierGroupController::class, $names, ['suppliers', ...self::REPORTS]),
            'cash-bank-accounts' => self::def('cash_bank_accounts', CashBankAccountController::class, $names, [...$sales, ...$purchasing, ...self::TREASURY, 'payment_methods', 'fixed_assets', 'customer_cheques']),
            'adjustment-reasons' => self::def('stock', StockAdjustmentReasonController::class, $names, ['stock']),
            'branches' => self::def('branches', BranchController::class, $names, ['users', 'warehouses', 'cash_bank_accounts', 'salesmen', 'budgets', 'payment_methods', ...self::REPORTS]),
            'users' => self::def('users', UserController::class, $names, ['audits', 'warehouses', 'branches', 'salesmen']),
            'roles' => self::def('roles', RoleController::class, $names, ['users', 'permissions']),
            'customers' => self::def('customers', CustomerController::class, $names, [...$sales, 'fixed_assets', 'deferral_schedules', 'price_lists', ...self::REPORTS]),
            'customer-search' => self::def('customers', CustomerController::class, [], [...$sales, 'fixed_assets', 'deferral_schedules', ...self::REPORTS]),
            'suppliers' => self::def('suppliers', SupplierController::class, $names, [...$purchasing, 'items', 'fixed_assets', 'expense_vouchers', 'recurring_entries', 'deferral_schedules', ...self::REPORTS]),
            'supplier-search' => self::def('suppliers', SupplierController::class, [], [...$purchasing, 'items', 'fixed_assets', 'expense_vouchers', 'recurring_entries', 'deferral_schedules', ...self::REPORTS]),
            'items' => self::def('items', ItemController::class, $names, [...$sales, ...$purchasing, ...self::ITEM_SETUP, 'stock', ...self::REPORTS]),
            'invoice-items' => self::def('items', ItemController::class, ['section' => 'for-invoice'], [...$sales, ...$purchasing, 'price_changes', 'price_lists']),
            // One party's details for the document's header (addresses, defaults, credit limit, balance).
            'customer' => self::def('customers', CustomerController::class, ['section' => 'full'], [...$sales, 'fixed_assets'], 'show', Customer::class),
            'supplier' => self::def('suppliers', SupplierController::class, [], [...$purchasing, 'fixed_assets', 'expense_vouchers'], 'show', Supplier::class),
            'accounts' => self::def('accounts', AccountController::class, [], [...self::TREASURY, ...self::ACCOUNTING, 'cash_bank_accounts', 'landed_costs', 'accounting_reports']),
        ];
    }

    /**
     * Item details a document line loads (units, prices, barcode lookup): same users as the item lookup.
     */
    public static function itemsUsedBy(): array
    {
        return self::definitions()['items']['used_by'];
    }

    /**
     * @return 'full'|'form'|null full: the role may open the list itself; form: only through a document.
     */
    public static function access(string $lookup, User $user): ?string
    {
        $definition = self::definitions()[$lookup] ?? null;
        if ($definition === null) {
            return null;
        }
        $matrix = app(PermissionService::class)->matrixForUser($user);
        if (! empty($matrix[$definition['resource']]['can_view'])) {
            return 'full';
        }

        return self::usesAny($definition['used_by'], $user, $matrix) ? 'form' : null;
    }

    /**
     * @param  list<string>  $resources
     * @param  array<string, array<string, bool>>|null  $matrix  the user's permissions, when already loaded
     */
    public static function usesAny(array $resources, User $user, ?array $matrix = null): bool
    {
        $matrix ??= app(PermissionService::class)->matrixForUser($user);
        foreach ($resources as $resource) {
            $flags = $matrix[$resource] ?? [];
            if (! empty($flags['can_view']) || ! empty($flags['can_add']) || ! empty($flags['can_edit'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Drops what a form does not show, at any depth.
     */
    public static function trim(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        $out = [];
        foreach ($value as $key => $item) {
            if (is_string($key) && in_array($key, self::PRIVATE_KEYS, true)) {
                continue;
            }
            $out[$key] = self::trim($item);
        }

        return $out;
    }

    /**
     * @param  class-string  $controller
     * @param  array<string, string>  $query
     * @param  list<string>  $usedBy
     * @param  class-string|null  $model  a single record: the lookup is `lookups/{name}/{id}`
     * @return array{resource: string, controller: class-string, method: string, query: array<string, string>, used_by: list<string>, model: class-string|null}
     */
    private static function def(string $resource, string $controller, array $query, array $usedBy, string $method = 'index', ?string $model = null): array
    {
        return ['resource' => $resource, 'controller' => $controller, 'method' => $method, 'query' => $query, 'used_by' => array_values(array_unique($usedBy)), 'model' => $model];
    }
}
