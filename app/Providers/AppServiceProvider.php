<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\VirusScanner;
use App\Http\Responses\ApiResponse;
use App\Models\Attachment;
use App\Models\Audit;
use App\Models\Central\Announcement;
use App\Models\Central\CentralPermission;
use App\Models\Central\CentralRole;
use App\Models\Central\Plan;
use App\Models\Central\PlatformBranding;
use App\Models\Central\PlatformEmailSetting;
use App\Models\Central\PlatformEmailTemplate;
use App\Models\Central\PlatformHealthAlert;
use App\Models\Central\PlatformMaintenance;
use App\Models\DocumentNumberSetting;
use App\Models\PrintSetting;
use App\Models\Tenant;
use App\Models\User;
use App\Modules\Accounting\Budget\Models\Budget;
use App\Modules\Accounting\FixedAsset\Models\DepreciationRun;
use App\Modules\Accounting\FixedAsset\Models\FixedAsset;
use App\Modules\Accounting\FixedAsset\Models\FixedAssetCategory;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Models\FiscalYear;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Branch\Models\Branch;
use App\Modules\Branch\Services\BranchContextService;
use App\Modules\Brand\Models\Brand;
use App\Modules\Category\Models\Category;
use App\Modules\CompanyProfile\Models\CompanyProfile;
use App\Modules\CompanySetting\Models\CompanySetting;
use App\Modules\Currency\Models\Currency;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerAddress;
use App\Modules\Customer\Models\CustomerBalance;
use App\Modules\Customer\Models\CustomerContact;
use App\Modules\Customer\Models\CustomerGroup;
use App\Modules\Deferral\Models\DeferralSchedule;
use App\Modules\DocumentEmail\Models\EmailSetting;
use App\Modules\DocumentEmail\Models\EmailTemplate;
use App\Modules\Inventory\Item\Models\BundleItem;
use App\Modules\Inventory\Item\Models\Item;
use App\Modules\Inventory\Item\Models\ItemUom;
use App\Modules\Inventory\Item\Models\Recipe;
use App\Modules\Inventory\Item\Models\RecipeItem;
use App\Modules\Inventory\ItemVariant\Models\ItemAttribute;
use App\Modules\Inventory\ItemVariant\Models\ItemAttributeValue;
use App\Modules\Inventory\PriceChange\Models\PriceChange;
use App\Modules\Inventory\Purchasing\LandedCost\Models\LandedCost;
use App\Modules\Inventory\Purchasing\Models\GoodsReceipt;
use App\Modules\Inventory\Purchasing\Models\GoodsReceiptLine;
use App\Modules\Inventory\Purchasing\Models\PurchaseInvoice;
use App\Modules\Inventory\Purchasing\Models\PurchaseInvoiceLine;
use App\Modules\Inventory\Purchasing\Models\PurchaseOrder;
use App\Modules\Inventory\Purchasing\Models\PurchaseOrderLine;
use App\Modules\Inventory\Purchasing\PurchaseDebitNote\Models\PurchaseDebitNote;
use App\Modules\Inventory\Purchasing\SupplierPayment\Models\SupplierPayment;
use App\Modules\Inventory\Purchasing\SupplierRefund\Models\SupplierRefund;
use App\Modules\Inventory\ScaleBarcode\Models\ScaleBarcodeFormat;
use App\Modules\Inventory\ScaleBarcode\Models\ScaleExportTemplate;
use App\Modules\Inventory\ScaleBarcode\Models\ScaleLabelTemplate;
use App\Modules\Inventory\Stock\Models\InventorySerial;
use App\Modules\Inventory\Stock\Models\ItemWarehouseReplenishment;
use App\Modules\Inventory\Stock\Models\OpeningStock;
use App\Modules\Inventory\Stock\Models\OpeningStockLine;
use App\Modules\Inventory\Stock\Models\Production;
use App\Modules\Inventory\Stock\Models\ProductionLine;
use App\Modules\Inventory\Stock\Models\StockAdjustment;
use App\Modules\Inventory\Stock\Models\StockAdjustmentLine;
use App\Modules\Inventory\Stock\Models\StockAdjustmentReason;
use App\Modules\Inventory\Stock\Models\StockCount;
use App\Modules\Inventory\Stock\Models\StockCountLine;
use App\Modules\Inventory\Stock\Models\StockRevaluation;
use App\Modules\Inventory\Stock\Models\StockRevaluationLine;
use App\Modules\Inventory\Stock\Models\StockTransfer;
use App\Modules\Inventory\Stock\Models\StockTransferClosure;
use App\Modules\Inventory\Stock\Models\StockTransferClosureLine;
use App\Modules\Inventory\Stock\Models\StockTransferLine;
use App\Modules\Inventory\Stock\Models\StockTransferReceipt;
use App\Modules\Inventory\Stock\Models\StockTransferReceiptLine;
use App\Modules\Inventory\UnitGroup\Models\UnitGroup;
use App\Modules\Inventory\UnitOfMeasurement\Models\UnitOfMeasurement;
use App\Modules\PaymentMethod\Models\PaymentMethod;
use App\Modules\PaymentTerm\Models\PaymentTerm;
use App\Modules\Rbac\Models\Permission;
use App\Modules\Rbac\Models\Role;
use App\Modules\RecurringEntry\Models\RecurringTemplate;
use App\Modules\Sales\CustomerReceipt\Models\CustomerReceipt;
use App\Modules\Sales\CustomerRefund\Models\CustomerRefund;
use App\Modules\Sales\DeliveryNote\Models\DeliveryNote;
use App\Modules\Sales\PriceList\Models\PriceList;
use App\Modules\Sales\PriceList\Models\PriceListItem;
use App\Modules\Sales\SalesCreditNote\Models\SalesCreditNote;
use App\Modules\Sales\SalesInvoice\Models\SalesInvoice;
use App\Modules\Sales\SalesInvoice\Models\SalesInvoiceLine;
use App\Modules\Sales\SalesOrder\Models\SalesOrder;
use App\Modules\Sales\SalesOrder\Models\SalesOrderLine;
use App\Modules\Sales\SalesQuotation\Models\SalesQuotation;
use App\Modules\Sales\SalesQuotation\Models\SalesQuotationLine;
use App\Modules\Salesman\Models\Salesman;
use App\Modules\Supplier\Models\Supplier;
use App\Modules\Supplier\Models\SupplierAddress;
use App\Modules\Supplier\Models\SupplierBalance;
use App\Modules\Supplier\Models\SupplierContact;
use App\Modules\Supplier\Models\SupplierGroup;
use App\Modules\Supplier\Models\SupplierItem;
use App\Modules\Treasury\Models\CashBankAccount;
use App\Modules\Treasury\Models\ExpenseVoucher;
use App\Modules\Treasury\Models\TreasuryTransfer;
use App\Modules\VatGroup\Models\VatGroup;
use App\Modules\Warehouse\Models\Warehouse;
use App\Services\Central\SystemHealthService;
use App\Services\PermissionService;
use App\Services\UserSessionService;
use App\Services\VirusScanning\ClamAvVirusScanner;
use App\Services\VirusScanning\NullVirusScanner;
use App\Support\RbacCacheVersion;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(VirusScanner::class, function (): VirusScanner {
            return match ((string) config('attachments.virus_scan.driver', 'null')) {
                'clamav' => new ClamAvVirusScanner,
                default => new NullVirusScanner,
            };
        });
    }

    /**
     * Branch access and permission matrices are kept in memory for one request (see BranchContextService).
     * Clear them between requests and between queued jobs, so a long-running worker never reuses another
     * request's or tenant's answers.
     */
    private function flushRequestMemosBetweenRequestsAndJobs(): void
    {
        $flush = static function (): void {
            BranchContextService::flushMemo();
            PermissionService::flushMemo();
            RbacCacheVersion::resetPending();
        };

        Event::listen(RequestHandled::class, $flush);
        Event::listen(JobProcessing::class, $flush);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureLoginRateLimiting();
        $this->configurePasswordResetRateLimiting();
        $this->flushRequestMemosBetweenRequestsAndJobs();

        // System health: when the queue worker last finished a job (central System health page).
        Queue::after(fn () => Cache::forever(SystemHealthService::QUEUE_LAST_PROCESSED_KEY, time()));

        // Active sessions: a sign-in left unused past `security.session_idle_days` stops working.
        Sanctum::authenticateAccessTokensUsing(
            fn (PersonalAccessToken $token, bool $isValid): bool => $isValid && ! UserSessionService::isDead($token)
        );

        Relation::enforceMorphMap([
            'tenant' => Tenant::class,
            'user' => User::class,
            'account' => Account::class,
            'account_mapping' => AccountMapping::class,
            'journal_entry' => JournalEntry::class,
            'fixed_asset_category' => FixedAssetCategory::class,
            'fixed_asset' => FixedAsset::class,
            'fixed_asset_depreciation' => DepreciationRun::class,
            'fiscal_year' => FiscalYear::class,
            'audit' => Audit::class,
            'attachment' => Attachment::class,
            'brand' => Brand::class,
            'branch' => Branch::class,
            'budget' => Budget::class,
            'category' => Category::class,
            'company_profile' => CompanyProfile::class,
            'customer' => Customer::class,
            'customer_group' => CustomerGroup::class,
            'price_list' => PriceList::class,
            'price_list_item' => PriceListItem::class,
            'price_change' => PriceChange::class,
            'cash_bank_account' => CashBankAccount::class,
            'treasury_transfer' => TreasuryTransfer::class,
            'expense_voucher' => ExpenseVoucher::class,
            'recurring_template' => RecurringTemplate::class,
            'deferral_schedule' => DeferralSchedule::class,
            'customer_address' => CustomerAddress::class,
            'customer_balance' => CustomerBalance::class,
            'salesman' => Salesman::class,
            'sales_quotation' => SalesQuotation::class,
            'sales_quotation_line' => SalesQuotationLine::class,
            'sales_order' => SalesOrder::class,
            'delivery_note' => DeliveryNote::class,
            'landed_cost' => LandedCost::class,
            'sales_order_line' => SalesOrderLine::class,
            'sales_invoice' => SalesInvoice::class,
            'sales_credit_note' => SalesCreditNote::class,
            'customer_receipt' => CustomerReceipt::class,
            'customer_refund' => CustomerRefund::class,
            'sales_invoice_line' => SalesInvoiceLine::class,
            'supplier' => Supplier::class,
            'supplier_group' => SupplierGroup::class,
            'supplier_address' => SupplierAddress::class,
            'customer_contact' => CustomerContact::class,
            'supplier_contact' => SupplierContact::class,
            'vat_group' => VatGroup::class,
            'warehouse' => Warehouse::class,
            'currency' => Currency::class,
            'payment_method' => PaymentMethod::class,
            'payment_term' => PaymentTerm::class,
            'permission' => Permission::class,
            'role' => Role::class,
            'item' => Item::class,
            'item_uom' => ItemUom::class,
            'bundle_item' => BundleItem::class,
            'recipe' => Recipe::class,
            'recipe_item' => RecipeItem::class,
            'stock_transfer' => StockTransfer::class,
            'stock_transfer_line' => StockTransferLine::class,
            'stock_transfer_receipt' => StockTransferReceipt::class,
            'stock_transfer_receipt_line' => StockTransferReceiptLine::class,
            'stock_transfer_closure' => StockTransferClosure::class,
            'stock_transfer_closure_line' => StockTransferClosureLine::class,
            'purchase_order' => PurchaseOrder::class,
            'purchase_order_line' => PurchaseOrderLine::class,
            'goods_receipt' => GoodsReceipt::class,
            'goods_receipt_line' => GoodsReceiptLine::class,
            'purchase_invoice' => PurchaseInvoice::class,
            'purchase_debit_note' => PurchaseDebitNote::class,
            'supplier_payment' => SupplierPayment::class,
            'supplier_refund' => SupplierRefund::class,
            'purchase_invoice_line' => PurchaseInvoiceLine::class,
            'opening_stock' => OpeningStock::class,
            'opening_stock_line' => OpeningStockLine::class,
            'stock_adjustment' => StockAdjustment::class,
            'stock_adjustment_line' => StockAdjustmentLine::class,
            'stock_adjustment_reason' => StockAdjustmentReason::class,
            'stock_revaluation' => StockRevaluation::class,
            'stock_revaluation_line' => StockRevaluationLine::class,
            'production' => Production::class,
            'production_line' => ProductionLine::class,
            'stock_count' => StockCount::class,
            'stock_count_line' => StockCountLine::class,
            'item_warehouse_replenishment' => ItemWarehouseReplenishment::class,
            'unit_group' => UnitGroup::class,
            'unit_of_measurement' => UnitOfMeasurement::class,
            'supplier_balance' => SupplierBalance::class,
            'supplier_item' => SupplierItem::class,
            'company_setting' => CompanySetting::class,
            'document_number_setting' => DocumentNumberSetting::class,
            'print_setting' => PrintSetting::class,
            'email_setting' => EmailSetting::class,
            'email_template' => EmailTemplate::class,
            'scale_barcode_format' => ScaleBarcodeFormat::class,
            'scale_export_template' => ScaleExportTemplate::class,
            'scale_label_template' => ScaleLabelTemplate::class,
            'inventory_serial' => InventorySerial::class,
            'item_attribute' => ItemAttribute::class,
            'item_attribute_value' => ItemAttributeValue::class,
            'central_role' => CentralRole::class,
            'central_permission' => CentralPermission::class,
            'platform_branding' => PlatformBranding::class,
            'platform_maintenance' => PlatformMaintenance::class,
            'announcement' => Announcement::class,
            'platform_health_alert' => PlatformHealthAlert::class,
            'plan' => Plan::class,
            'platform_email_setting' => PlatformEmailSetting::class,
            'platform_email_template' => PlatformEmailTemplate::class,
        ]);
    }

    private function configureLoginRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $perMinute = (int) config('security.login_rate_limit_per_minute', 10);

            return Limit::perMinute(max(1, $perMinute))
                ->by($request->ip())
                ->response(fn (Request $request, array $headers) => ApiResponse::error(
                    'Too many sign-in attempts from this network. Try again in a minute.',
                    429,
                    null,
                    [],
                    null,
                    null,
                    'LOGIN_THROTTLED',
                )->withHeaders($headers));
        });
    }

    private function configurePasswordResetRateLimiting(): void
    {
        // Called server-side by the Next.js proxy (cached there), so most traffic shares one IP: keep it generous.
        RateLimiter::for('tenant-lookup', function (Request $request) {
            $perMinute = (int) config('security.tenant_lookup_rate_limit_per_minute', 600);

            return Limit::perMinute(max(1, $perMinute))->by($request->ip());
        });

        RateLimiter::for('password-reset', function (Request $request) {
            $perMinute = (int) config('security.password_reset_rate_limit_per_minute', 5);
            $email = strtolower((string) $request->input('email', ''));

            return Limit::perMinute(max(1, $perMinute))->by($request->ip().'|'.$email);
        });
    }
}
