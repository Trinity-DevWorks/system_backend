<?php

declare(strict_types=1);
use App\Modules\Rbac\RbacResourceCatalog;

/**
 * Permission catalog: resource_key => label + applicable actions.
 * Synced into tenant `permissions` table by BootstrapTenantRbac.
 *
 * `actions` must match `check.permission:<resource>,<action>` on tenant routes.
 * The permissions matrix only shows these actions; inapplicable flags are
 * ignored on save and denied by PermissionService.
 *
 * When you add import/export (or any other) routes for a resource, add that
 * action here in the same change. Leaving it off hides the checkbox and
 * makes the new route 403 for every role, including Owner.
 *
 * @see RbacResourceCatalog
 * @see routes/tenant.php
 */
$crud = ['view', 'add', 'edit', 'delete'];
$viewEdit = ['view', 'edit'];

// `print` (document PDFs) is separate from `view` and only works together with it.
// See docs/printing-plan.md, Permissions.

return [
    'actions' => ['view', 'add', 'edit', 'delete', 'import', 'export', 'reverse', 'reopen', 'print'],

    'resources' => [
        'notifications' => [
            'label' => 'Notifications',
            'actions' => $crud,
        ],
        'users' => [
            'label' => 'User Management',
            'actions' => $crud,
        ],
        'roles' => [
            'label' => 'Role Management',
            'actions' => $crud,
        ],
        'permissions' => [
            'label' => 'Permission Management',
            'actions' => $viewEdit,
        ],
        'audits' => [
            'label' => 'Audit Log',
            'actions' => ['view', 'export'],
        ],
        'company_profile' => [
            'label' => 'Company Profile Management',
            'actions' => $viewEdit,
        ],
        'document_numbering' => [
            'label' => 'Document Numbering',
            'actions' => $viewEdit,
        ],
        'print_settings' => [
            'label' => 'Print Settings',
            'actions' => $viewEdit,
        ],
        // The company mailbox (SMTP) and email templates. Emailing a document itself
        // needs that document's `print` permission (statements: `view`).
        'email_settings' => [
            'label' => 'Email Settings',
            'actions' => $viewEdit,
        ],
        'company_settings' => [
            'label' => 'Company Settings Management',
            'actions' => $viewEdit,
        ],
        // Read-only: the tenant's plan, limits and usage (managed from the central domain).
        'subscription' => [
            'label' => 'Subscription & Usage',
            'actions' => ['view'],
        ],
        'branches' => [
            'label' => 'Branch Management',
            'actions' => $crud,
        ],

        'brands' => [
            'label' => 'Brand Management',
            'actions' => $crud,
        ],
        'item_attributes' => [
            'label' => 'Item Attributes (Variants)',
            'actions' => $crud,
        ],
        'categories' => [
            'label' => 'Category Management',
            'actions' => $crud,
        ],
        'vat_groups' => [
            'label' => 'VAT Group Management',
            'actions' => $crud,
        ],
        'currencies' => [
            'label' => 'Currency Management',
            'actions' => $crud,
        ],
        'payment_methods' => [
            'label' => 'Payment Method Management',
            'actions' => $crud,
        ],
        'payment_terms' => [
            'label' => 'Payment Term Management',
            'actions' => $crud,
        ],
        'warehouses' => [
            'label' => 'Warehouse Management',
            'actions' => $crud,
        ],
        'stock' => [
            'label' => 'Stock Management',
            'actions' => [...$crud, 'reverse', 'print'],
        ],
        'salesmen' => [
            'label' => 'Salesman Management',
            'actions' => $crud,
        ],

        'unit_groups' => [
            'label' => 'Unit Group Management',
            'actions' => $crud,
        ],
        'unit_of_measurements' => [
            'label' => 'Unit Of Measurement Management',
            'actions' => $crud,
        ],
        'items' => [
            'label' => 'Item Management',
            'actions' => $crud,
        ],
        'price_changes' => [
            'label' => 'Price Change Management',
            'actions' => $crud,
        ],
        // Scale label layouts (weighed / priced items).
        'scale_barcode_formats' => [
            'label' => 'Scale Barcode Formats',
            'actions' => $crud,
        ],
        // Download item files for the scales' software, and their history.
        'scale_exports' => [
            'label' => 'Scale Exports',
            'actions' => ['view', 'export'],
        ],
        'scale_labels' => [
            'label' => 'Scale Labels',
            'actions' => ['view', 'print'],
        ],
        // Lets a role see item cost prices (on items, units and document lines).
        'cost_prices' => [
            'label' => 'See Cost Prices',
            'actions' => ['view'],
        ],
        // Lets a role save a selling price that is below the item's current cost.
        'price_below_cost_override' => [
            'label' => 'Allow Prices Below Cost',
            'actions' => ['edit'],
        ],

        'customer_groups' => [
            'label' => 'Customer Group Management',
            'actions' => $crud,
        ],
        'customers' => [
            'label' => 'Customer Management',
            'actions' => [...$crud, 'print'],
        ],
        'sales_quotations' => [
            'label' => 'Sales Quotation Management',
            'actions' => [...$crud, 'print'],
        ],
        'sales_orders' => [
            'label' => 'Sales Order Management',
            'actions' => [...$crud, 'print'],
        ],
        'cash_bank_accounts' => [
            'label' => 'Cash & Bank Account Management',
            'actions' => $crud,
        ],
        'treasury_transfers' => [
            'label' => 'Cash/Bank Transfer Management',
            'actions' => [...$crud, 'reverse'],
        ],
        'expense_vouchers' => [
            'label' => 'Expense Voucher Management',
            'actions' => [...$crud, 'reverse'],
        ],
        'recurring_entries' => [
            'label' => 'Recurring Entries',
            'actions' => $crud,
        ],
        'deferral_schedules' => [
            'label' => 'Prepaid & Deferred Schedules',
            'actions' => [...$crud, 'reverse'],
        ],
        'price_lists' => [
            'label' => 'Price List Management',
            'actions' => $crud,
        ],
        'delivery_notes' => [
            'label' => 'Delivery Note Management',
            'actions' => [...$crud, 'reverse', 'print'],
        ],
        'landed_costs' => [
            'label' => 'Landed Cost Management',
            'actions' => [...$crud, 'reverse', 'print'],
        ],
        'sales_invoices' => [
            'label' => 'Sales Invoice Management',
            'actions' => [...$crud, 'reverse', 'print'],
        ],
        // Lets a role post invoices / confirm orders above the customer's credit limit.
        'credit_limit_override' => [
            'label' => 'Override Customer Credit Limit',
            'actions' => ['edit'],
        ],
        // Lets a role give any discount, and approve a cashier's discount above their role's limit.
        'discount_override' => [
            'label' => 'Approve Discounts Above Limit',
            'actions' => ['edit'],
        ],
        'customer_receipts' => [
            'label' => 'Customer Receipt Management',
            'actions' => [...$crud, 'reverse', 'print'],
        ],
        'customer_cheques' => [
            'label' => 'Customer Cheques',
            'actions' => ['view', 'edit'],
        ],
        'sales_credit_notes' => [
            'label' => 'Sales Credit Note Management',
            'actions' => [...$crud, 'reverse', 'export', 'print'],
        ],
        'customer_refunds' => [
            'label' => 'Customer Refund Management',
            'actions' => [...$crud, 'reverse', 'export', 'print'],
        ],

        'supplier_groups' => [
            'label' => 'Supplier Group Management',
            'actions' => $crud,
        ],
        'suppliers' => [
            'label' => 'Supplier Management',
            'actions' => [...$crud, 'print'],
        ],
        'purchase_invoices' => [
            'label' => 'Purchase Invoice Management',
            'actions' => [...$crud, 'reverse', 'print'],
        ],
        'supplier_payments' => [
            'label' => 'Supplier Payment Management',
            'actions' => [...$crud, 'reverse', 'print'],
        ],
        'purchase_debit_notes' => [
            'label' => 'Purchase Debit Note Management',
            'actions' => [...$crud, 'reverse', 'export', 'print'],
        ],
        'supplier_refunds' => [
            'label' => 'Supplier Refund Management',
            'actions' => [...$crud, 'reverse', 'export', 'print'],
        ],
        'accounts' => [
            'label' => 'Chart of Accounts',
            'actions' => $crud,
        ],
        'account_mappings' => [
            'label' => 'Account Mappings',
            'actions' => $viewEdit,
        ],
        'journal_entries' => [
            'label' => 'Journal Entries',
            'actions' => [...$crud, 'reverse', 'print'],
        ],
        'accounting_reports' => [
            'label' => 'Accounting Reports',
            'actions' => ['view', 'export', 'print'],
        ],
        'vat_settlements' => [
            'label' => 'VAT Settlements',
            'actions' => ['view', 'add', 'reverse'],
        ],
        'currency_revaluations' => [
            'label' => 'Currency Revaluations',
            'actions' => ['view', 'add', 'reverse'],
        ],
        'fixed_asset_categories' => [
            'label' => 'Fixed Asset Categories',
            'actions' => $crud,
        ],
        'fixed_assets' => [
            'label' => 'Fixed Assets',
            'actions' => [...$crud, 'reverse', 'print'],
        ],
        'depreciation_runs' => [
            'label' => 'Depreciation Runs',
            'actions' => ['view', 'add', 'reverse'],
        ],
        'accounting_periods' => [
            'label' => 'Accounting Periods',
            'actions' => ['view', 'edit', 'reopen'],
        ],
        'budgets' => [
            'label' => 'Budgets',
            'actions' => [...$crud, 'import', 'export'],
        ],
        'business_reports' => [
            'label' => 'Business Reports',
            'actions' => ['view', 'export'],
        ],
    ],
];
