<?php

declare(strict_types=1);

use App\Http\Controllers\AnnouncementFeedController;
use App\Http\Controllers\Central\PlatformMaintenanceController;
use App\Http\Controllers\Tenant\AssignedModuleController;
use App\Http\Controllers\Tenant\SubscriptionController;
use App\Http\Controllers\UserSessionController;
use App\Modules\Accounting\Budget\Http\Controllers\BudgetCheckController;
use App\Modules\Accounting\Budget\Http\Controllers\BudgetController;
use App\Modules\Accounting\FixedAsset\Http\Controllers\DepreciationRunController;
use App\Modules\Accounting\FixedAsset\Http\Controllers\FixedAssetCategoryController;
use App\Modules\Accounting\FixedAsset\Http\Controllers\FixedAssetController;
use App\Modules\Accounting\Http\Controllers\AccountController;
use App\Modules\Accounting\Http\Controllers\AccountingPeriodController;
use App\Modules\Accounting\Http\Controllers\AccountingReportController;
use App\Modules\Accounting\Http\Controllers\AccountMappingController;
use App\Modules\Accounting\Http\Controllers\CurrencyRevaluationController;
use App\Modules\Accounting\Http\Controllers\FiscalYearController;
use App\Modules\Accounting\Http\Controllers\JournalEntryController;
use App\Modules\Accounting\Http\Controllers\VatSettlementController;
use App\Modules\Audit\Http\Controllers\AuditController;
use App\Modules\Branch\Http\Controllers\BranchContextController;
use App\Modules\Branch\Http\Controllers\BranchController;
use App\Modules\Brand\Http\Controllers\BrandController;
use App\Modules\Category\Http\Controllers\CategoryController;
use App\Modules\CompanyProfile\Http\Controllers\CompanyProfileAttachmentController;
use App\Modules\CompanyProfile\Http\Controllers\CompanyProfileController;
use App\Modules\CompanySetting\Http\Controllers\CompanySettingController;
use App\Modules\CompanySetting\Http\Controllers\CountryController;
use App\Modules\Currency\Http\Controllers\CurrencyController;
use App\Modules\Customer\Http\Controllers\CustomerAddressController;
use App\Modules\Customer\Http\Controllers\CustomerAttachmentController;
use App\Modules\Customer\Http\Controllers\CustomerContactController;
use App\Modules\Customer\Http\Controllers\CustomerController;
use App\Modules\Customer\Http\Controllers\CustomerGroupController;
use App\Modules\Customer\Http\Controllers\CustomerLedgerController;
use App\Modules\Deferral\Http\Controllers\DeferralReportController;
use App\Modules\Deferral\Http\Controllers\DeferralScheduleController;
use App\Modules\DocumentEmail\Http\Controllers\DocumentEmailController;
use App\Modules\DocumentEmail\Http\Controllers\EmailSettingController;
use App\Modules\DocumentEmail\Http\Controllers\EmailTemplateController;
use App\Modules\DocumentNumbering\Http\Controllers\DocumentNumberSettingController;
use App\Modules\DocumentNumbering\Http\Controllers\PrintSettingController;
use App\Modules\Inventory\Item\Http\Controllers\BundleItemController;
use App\Modules\Inventory\Item\Http\Controllers\ItemAttachmentController;
use App\Modules\Inventory\Item\Http\Controllers\ItemBarcodeController;
use App\Modules\Inventory\Item\Http\Controllers\ItemController;
use App\Modules\Inventory\Item\Http\Controllers\ItemUomController;
use App\Modules\Inventory\Item\Http\Controllers\RecipeController;
use App\Modules\Inventory\Item\Http\Controllers\RecipeItemController;
use App\Modules\Inventory\ItemType\Http\Controllers\ItemTypeController;
use App\Modules\Inventory\ItemVariant\Http\Controllers\ItemVariantController;
use App\Modules\Inventory\PriceChange\Http\Controllers\PriceChangeController;
use App\Modules\Inventory\Purchasing\Http\Controllers\GoodsReceiptController;
use App\Modules\Inventory\Purchasing\Http\Controllers\PurchaseInvoiceController;
use App\Modules\Inventory\Purchasing\Http\Controllers\PurchaseOrderController;
use App\Modules\Inventory\Purchasing\LandedCost\Http\Controllers\LandedCostController;
use App\Modules\Inventory\Purchasing\PurchaseDebitNote\Http\Controllers\PurchaseDebitNoteController;
use App\Modules\Inventory\Purchasing\SupplierPayment\Http\Controllers\SupplierPaymentController;
use App\Modules\Inventory\Purchasing\SupplierRefund\Http\Controllers\SupplierRefundController;
use App\Modules\Inventory\ScaleBarcode\Http\Controllers\ScaleBarcodeFormatController;
use App\Modules\Inventory\ScaleBarcode\Http\Controllers\ScaleExportController;
use App\Modules\Inventory\ScaleBarcode\Http\Controllers\ScaleExportTemplateController;
use App\Modules\Inventory\ScaleBarcode\Http\Controllers\ScaleLabelController;
use App\Modules\Inventory\ScaleBarcode\Http\Controllers\ScaleLabelTemplateController;
use App\Modules\Inventory\ScaleBarcode\Http\Controllers\ScalePluController;
use App\Modules\Inventory\Stock\Http\Controllers\BundleExplosionController;
use App\Modules\Inventory\Stock\Http\Controllers\InventoryLotController;
use App\Modules\Inventory\Stock\Http\Controllers\InventorySerialController;
use App\Modules\Inventory\Stock\Http\Controllers\ItemWarehouseReplenishmentController;
use App\Modules\Inventory\Stock\Http\Controllers\OpeningStockController;
use App\Modules\Inventory\Stock\Http\Controllers\ProductionController;
use App\Modules\Inventory\Stock\Http\Controllers\PurchasingAlertController;
use App\Modules\Inventory\Stock\Http\Controllers\StockAdjustmentController;
use App\Modules\Inventory\Stock\Http\Controllers\StockAdjustmentReasonController;
use App\Modules\Inventory\Stock\Http\Controllers\StockBalanceController;
use App\Modules\Inventory\Stock\Http\Controllers\StockCountController;
use App\Modules\Inventory\Stock\Http\Controllers\StockMovementController;
use App\Modules\Inventory\Stock\Http\Controllers\StockRevaluationController;
use App\Modules\Inventory\Stock\Http\Controllers\StockTransferController;
use App\Modules\Inventory\Stock\Http\Controllers\SuggestedUnitCostController;
use App\Modules\Inventory\UnitGroup\Http\Controllers\UnitGroupController;
use App\Modules\Inventory\UnitOfMeasurement\Http\Controllers\UnitOfMeasurementController;
use App\Modules\Notification\Http\Controllers\NotificationController;
use App\Modules\PaymentMethod\Http\Controllers\PaymentMethodController;
use App\Modules\PaymentTerm\Http\Controllers\PaymentTermController;
use App\Modules\Rbac\Http\Controllers\ForgotPasswordController;
use App\Modules\Rbac\Http\Controllers\LoginController;
use App\Modules\Rbac\Http\Controllers\LogoutController;
use App\Modules\Rbac\Http\Controllers\MeController;
use App\Modules\Rbac\Http\Controllers\PermissionController;
use App\Modules\Rbac\Http\Controllers\ResetPasswordController;
use App\Modules\Rbac\Http\Controllers\RoleController;
use App\Modules\Rbac\Http\Controllers\RolePermissionController;
use App\Modules\Rbac\Http\Controllers\UserAttachmentController;
use App\Modules\Rbac\Http\Controllers\UserController;
use App\Modules\Rbac\Http\Controllers\UserRoleController;
use App\Modules\RecurringEntry\Http\Controllers\RecurringRunController;
use App\Modules\RecurringEntry\Http\Controllers\RecurringTemplateController;
use App\Modules\Reports\Http\Controllers\AnalyticsReportController;
use App\Modules\Reports\Http\Controllers\OverviewController;
use App\Modules\Reports\Http\Controllers\ReportController;
use App\Modules\Sales\CustomerCheque\Http\Controllers\CustomerChequeController;
use App\Modules\Sales\CustomerReceipt\Http\Controllers\CustomerReceiptController;
use App\Modules\Sales\CustomerRefund\Http\Controllers\CustomerRefundController;
use App\Modules\Sales\DeliveryNote\Http\Controllers\DeliveryNoteController;
use App\Modules\Sales\PriceList\Http\Controllers\PriceListController;
use App\Modules\Sales\SalesCreditNote\Http\Controllers\SalesCreditNoteController;
use App\Modules\Sales\SalesInvoice\Http\Controllers\SalesInvoiceController;
use App\Modules\Sales\SalesOrder\Http\Controllers\SalesOrderController;
use App\Modules\Sales\SalesQuotation\Http\Controllers\SalesQuotationController;
use App\Modules\Salesman\Http\Controllers\SalesmanAttachmentController;
use App\Modules\Salesman\Http\Controllers\SalesmanController;
use App\Modules\Supplier\Http\Controllers\SupplierAddressController;
use App\Modules\Supplier\Http\Controllers\SupplierAttachmentController;
use App\Modules\Supplier\Http\Controllers\SupplierContactController;
use App\Modules\Supplier\Http\Controllers\SupplierController;
use App\Modules\Supplier\Http\Controllers\SupplierGroupController;
use App\Modules\Supplier\Http\Controllers\SupplierItemController;
use App\Modules\Supplier\Http\Controllers\SupplierLedgerController;
use App\Modules\Treasury\Http\Controllers\CashBankAccountController;
use App\Modules\Treasury\Http\Controllers\ExpenseVoucherController;
use App\Modules\Treasury\Http\Controllers\TreasuryTransferController;
use App\Modules\VatGroup\Http\Controllers\VatGroupController;
use App\Modules\Warehouse\Http\Controllers\WarehouseController;
use Illuminate\Broadcasting\BroadcastController;
use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

/*
|--------------------------------------------------------------------------
| Tenant Routes
|--------------------------------------------------------------------------
|
| Module entitlements (ensure.module) gate product packs; RBAC gates user actions.
|
*/

// Public, outside the maintenance block: the tenant app polls it to show the maintenance
// page / warning banner and to know when maintenance is over.
Route::middleware([
    'api',
    InitializeTenancyByDomain::class,
    PreventAccessFromCentralDomains::class,
    'throttle:60,1',
])->get('maintenance-status', [PlatformMaintenanceController::class, 'status']);

Route::middleware([
    'api',
    InitializeTenancyByDomain::class,
    PreventAccessFromCentralDomains::class,
    'ensure.tenant.active',
    'ensure.tenant.not-maintenance',
])->group(function () {
    Route::get('/', function () {
        return response()->json([
            'tenant_id' => tenant('id'),
            'message' => 'Tenant application.',
        ]);
    });

    Route::post('auth/login', LoginController::class)
        ->middleware('throttle:login');
    Route::post('auth/forgot-password', ForgotPasswordController::class)
        ->middleware('throttle:password-reset');
    Route::post('auth/reset-password', ResetPasswordController::class)
        ->middleware('throttle:password-reset');

    Route::middleware(['auth:sanctum', 'ensure.active', 'resolve.branch'])->group(function () {
        // Echo/Reverb private channel auth — inherits tenant domain tenancy + Bearer Sanctum.
        Route::match(['get', 'post'], 'broadcasting/auth', [BroadcastController::class, 'authenticate'])
            ->name('tenant.broadcasting.auth');

        Route::post('auth/logout', LogoutController::class)
            ->middleware('throttle:60,1');

        Route::get('auth/me', [MeController::class, 'show']);
        Route::put('auth/me', [MeController::class, 'update']);
        Route::put('auth/me/approval-pin', [MeController::class, 'approvalPin'])->middleware('throttle:10,1');
        Route::get('auth/manager-approvers', [MeController::class, 'approvers']);
        // Active sessions of the signed-in user (Profile).
        Route::get('auth/sessions', [UserSessionController::class, 'mine']);
        Route::post('auth/sessions/revoke-others', [UserSessionController::class, 'revokeOthers']);
        Route::delete('auth/sessions/{session}', [UserSessionController::class, 'revokeMine'])->whereNumber('session');
        // Central announcements for this user (banner + "What's new").
        Route::get('announcements', [AnnouncementFeedController::class, 'index']);
        Route::post('announcements/mark', [AnnouncementFeedController::class, 'mark'])->middleware('throttle:60,1');
        Route::get('branch-context', [BranchContextController::class, 'show']);
        Route::post('branch-context/switch', [BranchContextController::class, 'switch']);

        Route::get('tenant/assigned-modules', AssignedModuleController::class);

        Route::middleware(['ensure.module:core'])->group(function () {
            // When adding check.permission:<resource>,import|export (or any new
            // action), add that action to config/rbac.php for the same resource.
            // The permissions matrix only offers catalogued actions.
            Route::get('permissions', [PermissionController::class, 'index'])
                ->middleware('check.permission:permissions,view');
            Route::get('permissions/roles', [RolePermissionController::class, 'roles'])
                ->middleware('check.permission:permissions,view');
            Route::get('roles/{role}/permissions', [RolePermissionController::class, 'show'])
                ->middleware('check.permission:permissions,view');
            Route::put('roles/{role}/permissions', [RolePermissionController::class, 'update'])
                ->middleware('check.permission:permissions,edit');

            Route::get('audits', [AuditController::class, 'index'])
                ->middleware('check.permission:audits,view');
            Route::get('audits/export', [AuditController::class, 'export'])
                ->middleware('check.permission:audits,export');
            Route::get('audits/{audit}', [AuditController::class, 'show'])
                ->middleware('check.permission:audits,view');

            Route::apiResource('roles', RoleController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:roles,view'])
                ->middlewareFor(['store'], ['check.permission:roles,add'])
                ->middlewareFor(['update'], ['check.permission:roles,edit'])
                ->middlewareFor(['destroy'], ['check.permission:roles,delete']);

            Route::apiResource('users', UserController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:users,view'])
                ->middlewareFor(['store'], ['check.permission:users,add'])
                ->middlewareFor(['update'], ['check.permission:users,edit'])
                ->middlewareFor(['destroy'], ['check.permission:users,delete']);
            Route::patch('users/{user}/role', [UserRoleController::class, 'update'])
                ->middleware('check.permission:users,edit');
            Route::get('users/{user}/sessions', [UserSessionController::class, 'index'])
                ->middleware('check.permission:users,view');
            Route::post('users/{user}/sessions/revoke-all', [UserSessionController::class, 'revokeAll'])
                ->middleware('check.permission:users,edit');
            Route::delete('users/{user}/sessions/{session}', [UserSessionController::class, 'revoke'])
                ->whereNumber('session')
                ->middleware('check.permission:users,edit');

            // Self may manage own avatar without users.*; controller enforces self-or-permission.
            Route::get('users/{user}/attachments/{attachment}/download', [UserAttachmentController::class, 'download'])
                ->name('users.attachments.download');
            Route::get('users/{user}/attachments/{attachment}/view', [UserAttachmentController::class, 'view'])
                ->name('users.attachments.view');
            Route::apiResource('users.attachments', UserAttachmentController::class)
                ->only(['index', 'store', 'show', 'destroy']);

            Route::get('tenant/subscription', SubscriptionController::class)
                ->middleware('check.permission:subscription,view');

            Route::get('company-profile', [CompanyProfileController::class, 'show'])
                ->middleware('check.permission:company_profile,view');
            Route::put('company-profile', [CompanyProfileController::class, 'update'])
                ->middleware('check.permission:company_profile,edit');

            Route::apiResource('branches', BranchController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:branches,view'])
                ->middlewareFor(['store'], ['check.permission:branches,add'])
                ->middlewareFor(['update'], ['check.permission:branches,edit'])
                ->middlewareFor(['destroy'], ['check.permission:branches,delete']);
            Route::get('company-settings', [CompanySettingController::class, 'show']);
            Route::get('document-number-settings', [DocumentNumberSettingController::class, 'index'])
                ->middleware('check.permission:document_numbering,view');
            Route::put('document-number-settings', [DocumentNumberSettingController::class, 'update'])
                ->middleware('check.permission:document_numbering,edit');
            Route::get('print-settings', [PrintSettingController::class, 'show'])
                ->middleware('check.permission:print_settings,view');
            Route::put('print-settings', [PrintSettingController::class, 'update'])
                ->middleware('check.permission:print_settings,edit');
            Route::put('print-settings/types/{type}', [PrintSettingController::class, 'updateType'])
                ->middleware('check.permission:print_settings,edit');
            Route::delete('print-settings/types/{type}', [PrintSettingController::class, 'destroyType'])
                ->middleware('check.permission:print_settings,edit');

            // Emailing documents: the company mailbox, the templates and the send itself.
            Route::get('email-settings', [EmailSettingController::class, 'show'])
                ->middleware('check.permission:email_settings,view');
            Route::put('email-settings', [EmailSettingController::class, 'update'])
                ->middleware('check.permission:email_settings,edit');
            Route::post('email-settings/test', [EmailSettingController::class, 'test'])
                ->middleware(['check.permission:email_settings,edit', 'throttle:10,1']);
            Route::get('email-templates', [EmailTemplateController::class, 'index'])
                ->middleware('check.permission:email_settings,view');
            Route::put('email-templates/{type}/{locale}', [EmailTemplateController::class, 'update'])
                ->middleware('check.permission:email_settings,edit');
            Route::delete('email-templates/{type}/{locale}', [EmailTemplateController::class, 'destroy'])
                ->middleware('check.permission:email_settings,edit');
            // Permission is the document's own (print / view), checked in the controller.
            Route::get('document-emails/defaults', [DocumentEmailController::class, 'defaults']);
            Route::get('document-emails', [DocumentEmailController::class, 'index']);
            Route::post('document-emails', [DocumentEmailController::class, 'store'])
                ->middleware('throttle:30,1');
            Route::put('company-settings', [CompanySettingController::class, 'update'])
                ->middleware('check.permission:company_settings,edit');
            Route::get('countries', [CountryController::class, 'index']);

            /*
            | In-app notification inbox + preferences (Phase 1).
            | Scoped to the authenticated user — no separate RBAC gate so every active user can open their bell.
            */
            Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount']);
            Route::get('notifications', [NotificationController::class, 'index']);
            Route::post('notifications/read-all', [NotificationController::class, 'markAllRead']);
            Route::post('notifications/{notification}/read', [NotificationController::class, 'markRead']);
            Route::delete('notifications/read', [NotificationController::class, 'clearRead']);
            Route::delete('notifications', [NotificationController::class, 'clearAll']);
            Route::get('notifications/preferences', [NotificationController::class, 'preferences']);
            Route::put('notifications/preferences', [NotificationController::class, 'updatePreferences']);

            Route::get('company-profile/attachments/{attachment}/download', [CompanyProfileAttachmentController::class, 'download'])
                ->middleware('check.permission:company_profile,view')
                ->name('company-profile.attachments.download');
            Route::get('company-profile/attachments/{attachment}/view', [CompanyProfileAttachmentController::class, 'view'])
                ->middleware('check.permission:company_profile,view')
                ->name('company-profile.attachments.view');

            Route::get('company-profile/attachments', [CompanyProfileAttachmentController::class, 'index'])
                ->middleware('check.permission:company_profile,view');
            Route::post('company-profile/attachments', [CompanyProfileAttachmentController::class, 'store'])
                ->middleware('check.permission:company_profile,edit');
            Route::get('company-profile/attachments/{attachment}', [CompanyProfileAttachmentController::class, 'show'])
                ->middleware('check.permission:company_profile,view');
            Route::delete('company-profile/attachments/{attachment}', [CompanyProfileAttachmentController::class, 'destroy'])
                ->middleware('check.permission:company_profile,edit');

            Route::get('overview', [OverviewController::class, 'show']);

            Route::middleware(['ensure.module:reports', 'check.permission:business_reports,view'])->group(function () {
                Route::middleware(['ensure.module:sales'])->group(function () {
                    Route::get('reports/sales-by-period', [ReportController::class, 'salesByPeriod']);
                    Route::get('reports/customer-aging', [ReportController::class, 'customerAging']);
                });
                Route::middleware(['ensure.module:purchasing'])->group(function () {
                    Route::get('reports/purchases-by-period', [ReportController::class, 'purchasesByPeriod']);
                    Route::get('reports/supplier-aging', [ReportController::class, 'supplierAging']);
                });
                Route::get('reports/stock-valuation', [ReportController::class, 'stockValuation'])
                    ->middleware('ensure.module:inventory');
                Route::get('reports/sales-analysis', [AnalyticsReportController::class, 'show'])->defaults('report', 'sales-analysis')
                    ->middleware('ensure.module:sales');
                Route::get('reports/sales-profitability', [AnalyticsReportController::class, 'show'])->defaults('report', 'sales-profitability')
                    ->middleware('ensure.module:sales');
                Route::get('reports/lot-expiry', [AnalyticsReportController::class, 'show'])->defaults('report', 'lot-expiry')
                    ->middleware('ensure.module:inventory');
                Route::get('reports/serials-in-stock', [AnalyticsReportController::class, 'show'])->defaults('report', 'serials-in-stock')
                    ->middleware('ensure.module:inventory');
                Route::get('reports/serials-sold', [AnalyticsReportController::class, 'show'])->defaults('report', 'serials-sold')
                    ->middleware('ensure.module:inventory');
                Route::get('reports/warranty-expiring', [AnalyticsReportController::class, 'show'])->defaults('report', 'warranty-expiring')
                    ->middleware('ensure.module:inventory');
                Route::get('reports/waste', [AnalyticsReportController::class, 'show'])->defaults('report', 'waste')
                    ->middleware('ensure.module:inventory');
                Route::get('reports/negative-stock', [AnalyticsReportController::class, 'show'])->defaults('report', 'negative-stock')
                    ->middleware('ensure.module:inventory');
                Route::get('reports/dead-stock', [AnalyticsReportController::class, 'show'])->defaults('report', 'dead-stock')
                    ->middleware('ensure.module:inventory');
                Route::get('reports/item-movement', [AnalyticsReportController::class, 'show'])->defaults('report', 'item-movement')
                    ->middleware('ensure.module:inventory');
                Route::get('reports/price-history', [AnalyticsReportController::class, 'show'])->defaults('report', 'price-history')
                    ->middleware('ensure.module:inventory');
                Route::get('reports/price-changes', [AnalyticsReportController::class, 'show'])->defaults('report', 'price-changes')
                    ->middleware('ensure.module:inventory');
                Route::get('reports/below-cost', [AnalyticsReportController::class, 'show'])->defaults('report', 'below-cost')
                    ->middleware('ensure.module:inventory');
                Route::get('reports/purchase-price-history', [AnalyticsReportController::class, 'show'])->defaults('report', 'purchase-price-history')
                    ->middleware('ensure.module:purchasing');
            });

            Route::middleware(['ensure.module:reports', 'check.permission:business_reports,export'])->group(function () {
                Route::middleware(['ensure.module:sales'])->group(function () {
                    Route::get('reports/sales-by-period/export', [ReportController::class, 'exportSalesByPeriod']);
                    Route::get('reports/customer-aging/export', [ReportController::class, 'exportCustomerAging']);
                });
                Route::middleware(['ensure.module:purchasing'])->group(function () {
                    Route::get('reports/purchases-by-period/export', [ReportController::class, 'exportPurchasesByPeriod']);
                    Route::get('reports/supplier-aging/export', [ReportController::class, 'exportSupplierAging']);
                });
                Route::get('reports/stock-valuation/export', [ReportController::class, 'exportStockValuation'])
                    ->middleware('ensure.module:inventory');
                Route::get('reports/sales-analysis/export', [AnalyticsReportController::class, 'export'])->defaults('report', 'sales-analysis')
                    ->middleware('ensure.module:sales');
                Route::get('reports/sales-profitability/export', [AnalyticsReportController::class, 'export'])->defaults('report', 'sales-profitability')
                    ->middleware('ensure.module:sales');
                Route::get('reports/lot-expiry/export', [AnalyticsReportController::class, 'export'])->defaults('report', 'lot-expiry')
                    ->middleware('ensure.module:inventory');
                Route::get('reports/serials-in-stock/export', [AnalyticsReportController::class, 'export'])->defaults('report', 'serials-in-stock')
                    ->middleware('ensure.module:inventory');
                Route::get('reports/serials-sold/export', [AnalyticsReportController::class, 'export'])->defaults('report', 'serials-sold')
                    ->middleware('ensure.module:inventory');
                Route::get('reports/warranty-expiring/export', [AnalyticsReportController::class, 'export'])->defaults('report', 'warranty-expiring')
                    ->middleware('ensure.module:inventory');
                Route::get('reports/waste/export', [AnalyticsReportController::class, 'export'])->defaults('report', 'waste')
                    ->middleware('ensure.module:inventory');
                Route::get('reports/negative-stock/export', [AnalyticsReportController::class, 'export'])->defaults('report', 'negative-stock')
                    ->middleware('ensure.module:inventory');
                Route::get('reports/dead-stock/export', [AnalyticsReportController::class, 'export'])->defaults('report', 'dead-stock')
                    ->middleware('ensure.module:inventory');
                Route::get('reports/item-movement/export', [AnalyticsReportController::class, 'export'])->defaults('report', 'item-movement')
                    ->middleware('ensure.module:inventory');
                Route::get('reports/price-history/export', [AnalyticsReportController::class, 'export'])->defaults('report', 'price-history')
                    ->middleware('ensure.module:inventory');
                Route::get('reports/price-changes/export', [AnalyticsReportController::class, 'export'])->defaults('report', 'price-changes')
                    ->middleware('ensure.module:inventory');
                Route::get('reports/below-cost/export', [AnalyticsReportController::class, 'export'])->defaults('report', 'below-cost')
                    ->middleware('ensure.module:inventory');
                Route::get('reports/purchase-price-history/export', [AnalyticsReportController::class, 'export'])->defaults('report', 'purchase-price-history')
                    ->middleware('ensure.module:purchasing');
            });
        });

        Route::middleware(['ensure.module:master_data'])->group(function () {
            Route::apiResource('brands', BrandController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:brands,view'])
                ->middlewareFor(['store'], ['check.permission:brands,add'])
                ->middlewareFor(['update'], ['check.permission:brands,edit'])
                ->middlewareFor(['destroy'], ['check.permission:brands,delete']);

            Route::apiResource('categories', CategoryController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:categories,view'])
                ->middlewareFor(['store'], ['check.permission:categories,add'])
                ->middlewareFor(['update'], ['check.permission:categories,edit'])
                ->middlewareFor(['destroy'], ['check.permission:categories,delete']);

            Route::apiResource('vat-groups', VatGroupController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:vat_groups,view'])
                ->middlewareFor(['store'], ['check.permission:vat_groups,add'])
                ->middlewareFor(['update'], ['check.permission:vat_groups,edit'])
                ->middlewareFor(['destroy'], ['check.permission:vat_groups,delete']);

            Route::get('currencies/pair-rates', [CurrencyController::class, 'pairRates'])
                ->middleware('check.permission:currencies,view');
            Route::get('currencies/{currency}/rate-history', [CurrencyController::class, 'rateHistory'])
                ->middleware('check.permission:currencies,view');
            Route::post('currencies/fetch-exchange-rates', [CurrencyController::class, 'fetchExchangeRates'])
                ->middleware('check.permission:currencies,view');
            Route::apiResource('currencies', CurrencyController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:currencies,view'])
                ->middlewareFor(['store'], ['check.permission:currencies,add'])
                ->middlewareFor(['update'], ['check.permission:currencies,edit'])
                ->middlewareFor(['destroy'], ['check.permission:currencies,delete']);

            Route::apiResource('payment-methods', PaymentMethodController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:payment_methods,view'])
                ->middlewareFor(['store'], ['check.permission:payment_methods,add'])
                ->middlewareFor(['update'], ['check.permission:payment_methods,edit'])
                ->middlewareFor(['destroy'], ['check.permission:payment_methods,delete']);

            Route::apiResource('payment-terms', PaymentTermController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:payment_terms,view'])
                ->middlewareFor(['store'], ['check.permission:payment_terms,add'])
                ->middlewareFor(['update'], ['check.permission:payment_terms,edit'])
                ->middlewareFor(['destroy'], ['check.permission:payment_terms,delete']);
        });

        Route::middleware(['ensure.module:inventory'])->group(function () {
            Route::apiResource('warehouses', WarehouseController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:warehouses,view'])
                ->middlewareFor(['store'], ['check.permission:warehouses,add'])
                ->middlewareFor(['update'], ['check.permission:warehouses,edit'])
                ->middlewareFor(['destroy'], ['check.permission:warehouses,delete']);

            Route::get('stock/lots', [InventoryLotController::class, 'index'])
                ->middleware('check.permission:stock,view');
            Route::get('stock/inventory-lots', [InventoryLotController::class, 'catalog'])
                ->middleware('check.permission:stock,view');
            Route::put('stock/inventory-lots/{inventory_lot}', [InventoryLotController::class, 'update'])
                ->whereNumber('inventory_lot')
                ->middleware('check.permission:stock,edit');
            Route::get('stock/serials', [InventorySerialController::class, 'index'])
                ->middleware('check.permission:stock,view');
            Route::get('stock/serials/available', [InventorySerialController::class, 'available'])
                ->middleware('check.permission:stock,view');
            Route::get('stock/serials/{inventory_serial}', [InventorySerialController::class, 'show'])
                ->whereNumber('inventory_serial')
                ->middleware('check.permission:stock,view');
            Route::put('stock/serials/{inventory_serial}', [InventorySerialController::class, 'update'])
                ->whereNumber('inventory_serial')
                ->middleware('check.permission:stock,edit');
            Route::get('stock/balances', [StockBalanceController::class, 'index'])
                ->middleware('check.permission:stock,view');
            Route::get('stock/balances/show', [StockBalanceController::class, 'show'])
                ->middleware('check.permission:stock,view');
            Route::get('stock/suggested-unit-cost', [SuggestedUnitCostController::class, 'show'])
                ->middleware('check.permission:stock,view');
            Route::get('stock/movements', [StockMovementController::class, 'index'])
                ->middleware('check.permission:stock,view');
            Route::get('stock/movements/{stock_movement}', [StockMovementController::class, 'show'])
                ->middleware('check.permission:stock,view');

            Route::get('stock/purchasing-alerts/summary', [PurchasingAlertController::class, 'summary'])
                ->middleware('check.permission:stock,view');
            Route::get('stock/purchasing-alerts', [PurchasingAlertController::class, 'index'])
                ->middleware('check.permission:stock,view');
            Route::get('stock/purchasing-alerts/{replenishmentId}', [PurchasingAlertController::class, 'show'])
                ->whereNumber('replenishmentId')
                ->middleware('check.permission:stock,view');

            Route::get('stock/transfers', [StockTransferController::class, 'index'])
                ->middleware('check.permission:stock,view');
            Route::post('stock/transfers', [StockTransferController::class, 'store'])
                ->middleware('check.permission:stock,add');
            Route::get('stock/transfers/{stock_transfer}/pdf', [StockTransferController::class, 'pdf'])
                ->middleware('check.permission:stock,print');
            Route::get('stock/transfers/{stock_transfer}', [StockTransferController::class, 'show'])
                ->middleware('check.permission:stock,view');
            Route::put('stock/transfers/{stock_transfer}', [StockTransferController::class, 'update'])
                ->middleware('check.permission:stock,edit');
            Route::delete('stock/transfers/{stock_transfer}', [StockTransferController::class, 'destroy'])
                ->middleware('check.permission:stock,delete');
            Route::put('stock/transfers/{stock_transfer}/lines/sync', [StockTransferController::class, 'syncLines'])
                ->middleware('check.permission:stock,edit');
            Route::post('stock/transfers/{stock_transfer}/dispatch', [StockTransferController::class, 'dispatch'])
                ->middleware('check.permission:stock,edit');
            Route::post('stock/transfers/{stock_transfer}/receive', [StockTransferController::class, 'receive'])
                ->middleware('check.permission:stock,edit');
            Route::post('stock/transfers/{stock_transfer}/close-open', [StockTransferController::class, 'closeOpen'])
                ->middleware('check.permission:stock,edit');
            Route::post('stock/transfers/{stock_transfer}/cancel', [StockTransferController::class, 'cancel'])
                ->middleware('check.permission:stock,edit');

            Route::get('stock/purchase-orders', [PurchaseOrderController::class, 'index'])
                ->middleware('check.permission:stock,view');
            Route::post('stock/purchase-orders', [PurchaseOrderController::class, 'store'])
                ->middleware('check.permission:stock,add');
            Route::post('stock/purchase-orders/from-alerts', [PurchaseOrderController::class, 'fromAlerts'])
                ->middleware('check.permission:stock,add');
            Route::get('stock/purchase-orders/{purchase_order}', [PurchaseOrderController::class, 'show'])
                ->middleware('check.permission:stock,view');
            Route::put('stock/purchase-orders/{purchase_order}', [PurchaseOrderController::class, 'update'])
                ->middleware('check.permission:stock,edit');
            Route::delete('stock/purchase-orders/{purchase_order}', [PurchaseOrderController::class, 'destroy'])
                ->middleware('check.permission:stock,delete');
            Route::put('stock/purchase-orders/{purchase_order}/lines/sync', [PurchaseOrderController::class, 'syncLines'])
                ->middleware('check.permission:stock,edit');
            Route::post('stock/purchase-orders/{purchase_order}/confirm', [PurchaseOrderController::class, 'confirm'])
                ->middleware('check.permission:stock,edit');
            Route::post('stock/purchase-orders/{purchase_order}/cancel', [PurchaseOrderController::class, 'cancel'])
                ->middleware('check.permission:stock,edit');
            Route::get('stock/purchase-orders/{purchase_order}/pdf', [PurchaseOrderController::class, 'pdf'])
                ->middleware('check.permission:stock,print');
            Route::post('stock/purchase-orders/{purchase_order}/mark-sent', [PurchaseOrderController::class, 'markAsSent'])
                ->middleware('check.permission:stock,edit');

            Route::get('stock/goods-receipts', [GoodsReceiptController::class, 'index'])
                ->middleware('check.permission:stock,view');
            Route::post('stock/goods-receipts', [GoodsReceiptController::class, 'store'])
                ->middleware('check.permission:stock,add');
            Route::get('stock/goods-receipts/{goods_receipt}/pdf', [GoodsReceiptController::class, 'pdf'])
                ->middleware('check.permission:stock,print');
            Route::get('stock/goods-receipts/{goods_receipt}', [GoodsReceiptController::class, 'show'])
                ->middleware('check.permission:stock,view');
            Route::put('stock/goods-receipts/{goods_receipt}', [GoodsReceiptController::class, 'update'])
                ->middleware('check.permission:stock,edit');
            Route::delete('stock/goods-receipts/{goods_receipt}', [GoodsReceiptController::class, 'destroy'])
                ->middleware('check.permission:stock,delete');
            Route::put('stock/goods-receipts/{goods_receipt}/lines/sync', [GoodsReceiptController::class, 'syncLines'])
                ->middleware('check.permission:stock,edit');
            Route::post('stock/goods-receipts/{goods_receipt}/post', [GoodsReceiptController::class, 'post'])
                ->middleware('check.permission:stock,edit');
            Route::post('stock/goods-receipts/{goods_receipt}/reverse', [GoodsReceiptController::class, 'reverse'])
                ->middleware('check.permission:stock,reverse');

            Route::get('stock/opening-stocks', [OpeningStockController::class, 'index'])
                ->middleware('check.permission:stock,view');
            Route::post('stock/opening-stocks', [OpeningStockController::class, 'store'])
                ->middleware('check.permission:stock,add');
            Route::get('stock/opening-stocks/{opening_stock}', [OpeningStockController::class, 'show'])
                ->middleware('check.permission:stock,view');
            Route::put('stock/opening-stocks/{opening_stock}', [OpeningStockController::class, 'update'])
                ->middleware('check.permission:stock,edit');
            Route::delete('stock/opening-stocks/{opening_stock}', [OpeningStockController::class, 'destroy'])
                ->middleware('check.permission:stock,delete');
            Route::put('stock/opening-stocks/{opening_stock}/lines/sync', [OpeningStockController::class, 'syncLines'])
                ->middleware('check.permission:stock,edit');
            Route::post('stock/opening-stocks/{opening_stock}/post', [OpeningStockController::class, 'post'])
                ->middleware('check.permission:stock,edit');
            Route::post('stock/opening-stocks/{opening_stock}/reverse', [OpeningStockController::class, 'reverse'])
                ->middleware('check.permission:stock,reverse');

            Route::get('stock/adjustment-reasons', [StockAdjustmentReasonController::class, 'index'])
                ->middleware('check.permission:stock,view');
            Route::post('stock/adjustment-reasons', [StockAdjustmentReasonController::class, 'store'])
                ->middleware('check.permission:stock,add');
            Route::get('stock/adjustment-reasons/{stock_adjustment_reason}', [StockAdjustmentReasonController::class, 'show'])
                ->middleware('check.permission:stock,view');
            Route::put('stock/adjustment-reasons/{stock_adjustment_reason}', [StockAdjustmentReasonController::class, 'update'])
                ->middleware('check.permission:stock,edit');
            Route::delete('stock/adjustment-reasons/{stock_adjustment_reason}', [StockAdjustmentReasonController::class, 'destroy'])
                ->middleware('check.permission:stock,delete');

            Route::get('stock/adjustments', [StockAdjustmentController::class, 'index'])
                ->middleware('check.permission:stock,view');
            Route::post('stock/adjustments', [StockAdjustmentController::class, 'store'])
                ->middleware('check.permission:stock,add');
            Route::get('stock/adjustments/{stock_adjustment}', [StockAdjustmentController::class, 'show'])
                ->middleware('check.permission:stock,view');
            Route::put('stock/adjustments/{stock_adjustment}', [StockAdjustmentController::class, 'update'])
                ->middleware('check.permission:stock,edit');
            Route::delete('stock/adjustments/{stock_adjustment}', [StockAdjustmentController::class, 'destroy'])
                ->middleware('check.permission:stock,delete');
            Route::put('stock/adjustments/{stock_adjustment}/lines/sync', [StockAdjustmentController::class, 'syncLines'])
                ->middleware('check.permission:stock,edit');
            Route::post('stock/adjustments/{stock_adjustment}/post', [StockAdjustmentController::class, 'post'])
                ->middleware('check.permission:stock,edit');
            Route::post('stock/adjustments/{stock_adjustment}/reverse', [StockAdjustmentController::class, 'reverse'])
                ->middleware('check.permission:stock,reverse');

            Route::get('stock/revaluations/balance-hint', [StockRevaluationController::class, 'balanceHint'])
                ->middleware('check.permission:stock,view');
            Route::get('stock/revaluations', [StockRevaluationController::class, 'index'])
                ->middleware('check.permission:stock,view');
            Route::post('stock/revaluations', [StockRevaluationController::class, 'store'])
                ->middleware('check.permission:stock,add');
            Route::get('stock/revaluations/{stock_revaluation}', [StockRevaluationController::class, 'show'])
                ->middleware('check.permission:stock,view');
            Route::put('stock/revaluations/{stock_revaluation}', [StockRevaluationController::class, 'update'])
                ->middleware('check.permission:stock,edit');
            Route::delete('stock/revaluations/{stock_revaluation}', [StockRevaluationController::class, 'destroy'])
                ->middleware('check.permission:stock,delete');
            Route::put('stock/revaluations/{stock_revaluation}/lines', [StockRevaluationController::class, 'syncLines'])
                ->middleware('check.permission:stock,edit');
            Route::post('stock/revaluations/{stock_revaluation}/post', [StockRevaluationController::class, 'post'])
                ->middleware('check.permission:stock,edit');
            Route::post('stock/revaluations/{stock_revaluation}/reverse', [StockRevaluationController::class, 'reverse'])
                ->middleware('check.permission:stock,reverse');

            Route::get('stock/productions', [ProductionController::class, 'index'])
                ->middleware('check.permission:stock,view');
            Route::post('stock/productions', [ProductionController::class, 'store'])
                ->middleware('check.permission:stock,add');
            Route::get('stock/productions/{production}', [ProductionController::class, 'show'])
                ->middleware('check.permission:stock,view');
            Route::put('stock/productions/{production}', [ProductionController::class, 'update'])
                ->middleware('check.permission:stock,edit');
            Route::delete('stock/productions/{production}', [ProductionController::class, 'destroy'])
                ->middleware('check.permission:stock,delete');
            Route::put('stock/productions/{production}/lines/sync', [ProductionController::class, 'syncLines'])
                ->middleware('check.permission:stock,edit');
            Route::post('stock/productions/{production}/post', [ProductionController::class, 'post'])
                ->middleware('check.permission:stock,edit');
            Route::post('stock/productions/{production}/reverse', [ProductionController::class, 'reverse'])
                ->middleware('check.permission:stock,reverse');

            Route::get('stock/bundle-explosions', [BundleExplosionController::class, 'index'])
                ->middleware('check.permission:stock,view');
            Route::post('stock/bundle-explosions', [BundleExplosionController::class, 'store'])
                ->middleware('check.permission:stock,add');
            Route::get('stock/bundle-explosions/{bundle_explosion}', [BundleExplosionController::class, 'show'])
                ->middleware('check.permission:stock,view');
            Route::put('stock/bundle-explosions/{bundle_explosion}', [BundleExplosionController::class, 'update'])
                ->middleware('check.permission:stock,edit');
            Route::delete('stock/bundle-explosions/{bundle_explosion}', [BundleExplosionController::class, 'destroy'])
                ->middleware('check.permission:stock,delete');
            Route::put('stock/bundle-explosions/{bundle_explosion}/lines/sync', [BundleExplosionController::class, 'syncLines'])
                ->middleware('check.permission:stock,edit');
            Route::post('stock/bundle-explosions/{bundle_explosion}/post', [BundleExplosionController::class, 'post'])
                ->middleware('check.permission:stock,edit');
            Route::post('stock/bundle-explosions/{bundle_explosion}/reverse', [BundleExplosionController::class, 'reverse'])
                ->middleware('check.permission:stock,reverse');

            Route::get('stock/stock-counts', [StockCountController::class, 'index'])
                ->middleware('check.permission:stock,view');
            Route::post('stock/stock-counts', [StockCountController::class, 'store'])
                ->middleware('check.permission:stock,add');
            Route::get('stock/stock-counts/{stock_count}', [StockCountController::class, 'show'])
                ->middleware('check.permission:stock,view');
            Route::put('stock/stock-counts/{stock_count}', [StockCountController::class, 'update'])
                ->middleware('check.permission:stock,edit');
            Route::delete('stock/stock-counts/{stock_count}', [StockCountController::class, 'destroy'])
                ->middleware('check.permission:stock,delete');
            Route::put('stock/stock-counts/{stock_count}/lines/sync', [StockCountController::class, 'syncLines'])
                ->middleware('check.permission:stock,edit');
            Route::post('stock/stock-counts/{stock_count}/load-balances', [StockCountController::class, 'loadBalances'])
                ->middleware('check.permission:stock,edit');
            Route::post('stock/stock-counts/{stock_count}/post', [StockCountController::class, 'post'])
                ->middleware('check.permission:stock,edit');
            Route::post('stock/stock-counts/{stock_count}/reverse', [StockCountController::class, 'reverse'])
                ->middleware('check.permission:stock,reverse');

            Route::get('unit-groups/{unit_group}/units', [UnitGroupController::class, 'units'])
                ->middleware('check.permission:unit_groups,view');
            Route::apiResource('unit-groups', UnitGroupController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:unit_groups,view'])
                ->middlewareFor(['store'], ['check.permission:unit_groups,add'])
                ->middlewareFor(['update'], ['check.permission:unit_groups,edit'])
                ->middlewareFor(['destroy'], ['check.permission:unit_groups,delete']);

            Route::apiResource('unit-of-measurements', UnitOfMeasurementController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:unit_of_measurements,view'])
                ->middlewareFor(['store'], ['check.permission:unit_of_measurements,add'])
                ->middlewareFor(['update'], ['check.permission:unit_of_measurements,edit'])
                ->middlewareFor(['destroy'], ['check.permission:unit_of_measurements,delete']);

            Route::get('item-types', [ItemTypeController::class, 'index'])
                ->middleware('check.permission:items,view');

            Route::get('items/{item}/item-uoms', [ItemUomController::class, 'index'])
                ->middleware('check.permission:items,view');
            Route::post('items/{item}/item-uoms', [ItemUomController::class, 'store'])
                ->middleware('check.permission:items,edit');
            Route::put('items/{item}/item-uoms/{item_uom}', [ItemUomController::class, 'update'])
                ->middleware('check.permission:items,edit');
            Route::delete('items/{item}/item-uoms/{item_uom}', [ItemUomController::class, 'destroy'])
                ->middleware('check.permission:items,edit');
            Route::get('items/{item}/price-history', [PriceChangeController::class, 'itemHistory'])
                ->middleware('check.permission:items,view');

            Route::post('price-changes/bulk-preview', [PriceChangeController::class, 'bulkPreview'])
                ->middleware('check.permission:price_changes,add');
            Route::post('price-changes/{price_change}/apply', [PriceChangeController::class, 'apply'])
                ->middleware('check.permission:price_changes,edit');
            Route::post('price-changes/{price_change}/cancel', [PriceChangeController::class, 'cancel'])
                ->middleware('check.permission:price_changes,edit');
            Route::apiResource('price-changes', PriceChangeController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:price_changes,view'])
                ->middlewareFor(['store'], ['check.permission:price_changes,add'])
                ->middlewareFor(['update'], ['check.permission:price_changes,edit'])
                ->middlewareFor(['destroy'], ['check.permission:price_changes,delete']);
            Route::get('item-attributes', [ItemVariantController::class, 'attributesIndex'])
                ->middleware('check.permission:item_attributes,view');
            Route::get('item-attributes/{itemAttribute}', [ItemVariantController::class, 'attributesShow'])
                ->middleware('check.permission:item_attributes,view');
            Route::post('item-attributes', [ItemVariantController::class, 'attributesStore'])
                ->middleware('check.permission:item_attributes,add');
            Route::put('item-attributes/{itemAttribute}', [ItemVariantController::class, 'attributesUpdate'])
                ->middleware('check.permission:item_attributes,edit');
            Route::delete('item-attributes/{itemAttribute}', [ItemVariantController::class, 'attributesDestroy'])
                ->middleware('check.permission:item_attributes,delete');
            Route::get('items/{item}/variants', [ItemVariantController::class, 'index'])
                ->middleware('check.permission:items,view');
            Route::post('items/{item}/variants/generate', [ItemVariantController::class, 'generate'])
                ->middleware('check.permission:items,edit');
            Route::get('items/lookup-by-barcode', [ItemBarcodeController::class, 'lookup'])
                ->middleware('check.permission:items,view');
            Route::post('scale-barcode-formats/test', [ScaleBarcodeFormatController::class, 'test'])
                ->middleware('check.permission:scale_barcode_formats,view');
            Route::apiResource('scale-barcode-formats', ScaleBarcodeFormatController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:scale_barcode_formats,view'])
                ->middlewareFor(['store'], ['check.permission:scale_barcode_formats,add'])
                ->middlewareFor(['update'], ['check.permission:scale_barcode_formats,edit'])
                ->middlewareFor(['destroy'], ['check.permission:scale_barcode_formats,delete']);
            Route::post('scale-export-templates/preview', [ScaleExportTemplateController::class, 'previewDraft'])
                ->middleware('check.permission:scale_barcode_formats,view');
            Route::get('scale-export-templates/{scaleExportTemplate}/preview', [ScaleExportTemplateController::class, 'preview'])
                ->middleware('check.permission:scale_exports,view');
            Route::post('scale-export-templates/{scaleExportTemplate}/download', [ScaleExportTemplateController::class, 'download'])
                ->middleware('check.permission:scale_exports,export');
            Route::apiResource('scale-export-templates', ScaleExportTemplateController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:scale_exports,view'])
                ->middlewareFor(['store'], ['check.permission:scale_barcode_formats,add'])
                ->middlewareFor(['update'], ['check.permission:scale_barcode_formats,edit'])
                ->middlewareFor(['destroy'], ['check.permission:scale_barcode_formats,delete']);
            Route::get('scale-exports/outdated', [ScaleExportController::class, 'outdated'])
                ->middleware('check.permission:scale_exports,view');
            Route::get('scale-exports', [ScaleExportController::class, 'index'])
                ->middleware('check.permission:scale_exports,view');
            Route::get('scale-exports/{scaleExport}', [ScaleExportController::class, 'show'])
                ->middleware('check.permission:scale_exports,view');
            Route::get('scale-labels/items', [ScaleLabelController::class, 'items'])
                ->middleware('check.permission:scale_labels,view');
            Route::post('scale-labels/preview', [ScaleLabelController::class, 'preview'])
                ->middleware('check.permission:scale_labels,view');
            Route::post('scale-labels/print', [ScaleLabelController::class, 'print'])
                ->middleware('check.permission:scale_labels,print');
            Route::apiResource('scale-label-templates', ScaleLabelTemplateController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:scale_labels,view'])
                ->middlewareFor(['store'], ['check.permission:scale_barcode_formats,add'])
                ->middlewareFor(['update'], ['check.permission:scale_barcode_formats,edit'])
                ->middlewareFor(['destroy'], ['check.permission:scale_barcode_formats,delete']);
            Route::get('items/next-plu', [ScalePluController::class, 'next'])
                ->middleware('check.permission:items,view');
            Route::get('items/plu-check', [ScalePluController::class, 'check'])
                ->middleware('check.permission:items,view');
            Route::get('items/{item}/invoice-line-setup', [ItemController::class, 'invoiceLineSetup'])
                ->middleware('check.permission:items,view');
            Route::get('items/{item}/barcodes', [ItemBarcodeController::class, 'index'])
                ->middleware('check.permission:items,view');
            Route::post('items/{item}/barcodes', [ItemBarcodeController::class, 'store'])
                ->middleware('check.permission:items,edit');
            Route::post('items/{item}/barcodes/generate', [ItemBarcodeController::class, 'generate'])
                ->middleware('check.permission:items,edit');
            Route::put('items/{item}/barcodes/{item_barcode}', [ItemBarcodeController::class, 'update'])
                ->middleware('check.permission:items,edit');
            Route::delete('items/{item}/barcodes/{item_barcode}', [ItemBarcodeController::class, 'destroy'])
                ->middleware('check.permission:items,edit');

            Route::get('items/{item}/supplier-items', [SupplierItemController::class, 'indexForItem'])
                ->middleware('check.permission:items,view');

            Route::get('items/{item}/warehouse-replenishments', [ItemWarehouseReplenishmentController::class, 'index'])
                ->middleware('check.permission:items,view');
            Route::post('items/{item}/warehouse-replenishments', [ItemWarehouseReplenishmentController::class, 'store'])
                ->middleware('check.permission:items,edit');
            Route::put('items/{item}/warehouse-replenishments/{item_warehouse_replenishment}', [ItemWarehouseReplenishmentController::class, 'update'])
                ->middleware('check.permission:items,edit');
            Route::delete('items/{item}/warehouse-replenishments/{item_warehouse_replenishment}', [ItemWarehouseReplenishmentController::class, 'destroy'])
                ->middleware('check.permission:items,edit');

            Route::get('items/{item}/attachments/{attachment}/download', [ItemAttachmentController::class, 'download'])
                ->middleware('check.permission:items,view')
                ->name('items.attachments.download');
            Route::get('items/{item}/attachments/{attachment}/view', [ItemAttachmentController::class, 'view'])
                ->middleware('check.permission:items,view')
                ->name('items.attachments.view');
            Route::put('items/{item}/attachments/{attachment}/primary', [ItemAttachmentController::class, 'setPrimary'])
                ->middleware('check.permission:items,edit')
                ->name('items.attachments.set-primary');

            Route::apiResource('items.attachments', ItemAttachmentController::class)
                ->only(['index', 'store', 'show', 'destroy'])
                ->middlewareFor(['index', 'show'], ['check.permission:items,view'])
                ->middlewareFor(['store', 'destroy'], ['check.permission:items,edit']);

            Route::get('items/{item}/bundle-items', [BundleItemController::class, 'index'])
                ->middleware('check.permission:items,view');
            Route::post('items/{item}/bundle-items', [BundleItemController::class, 'store'])
                ->middleware('check.permission:items,edit');
            Route::put('items/{item}/bundle-items/sync', [BundleItemController::class, 'sync'])
                ->middleware('check.permission:items,edit');
            Route::put('items/{item}/bundle-items/{bundle_item}', [BundleItemController::class, 'update'])
                ->middleware('check.permission:items,edit');
            Route::delete('items/{item}/bundle-items/{bundle_item}', [BundleItemController::class, 'destroy'])
                ->middleware('check.permission:items,edit');

            Route::get('items/{item}/recipe', [RecipeController::class, 'show'])
                ->middleware('check.permission:items,view');
            Route::put('items/{item}/recipe', [RecipeController::class, 'upsert'])
                ->middleware('check.permission:items,edit');

            Route::get('items/{item}/recipe-items', [RecipeItemController::class, 'index'])
                ->middleware('check.permission:items,view');
            Route::post('items/{item}/recipe-items', [RecipeItemController::class, 'store'])
                ->middleware('check.permission:items,edit');
            Route::put('items/{item}/recipe-items/sync', [RecipeItemController::class, 'sync'])
                ->middleware('check.permission:items,edit');
            Route::put('items/{item}/recipe-items/{recipe_item}', [RecipeItemController::class, 'update'])
                ->middleware('check.permission:items,edit');
            Route::delete('items/{item}/recipe-items/{recipe_item}', [RecipeItemController::class, 'destroy'])
                ->middleware('check.permission:items,edit');

            Route::apiResource('items', ItemController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:items,view'])
                ->middlewareFor(['store'], ['check.permission:items,add'])
                ->middlewareFor(['update'], ['check.permission:items,edit'])
                ->middlewareFor(['destroy'], ['check.permission:items,delete']);
        });

        Route::middleware(['ensure.module:sales'])->group(function () {
            // Default line prices for sales documents (same audience as invoice-line-setup).
            Route::post('pricing/resolve', [PriceListController::class, 'resolve'])
                ->middleware('check.permission:items,view');
            // Tax mode a new document for this customer would get (its main price list, else the company setting).
            Route::get('pricing/tax-mode', [PriceListController::class, 'taxMode'])
                ->middleware('check.permission:items,view');
            Route::apiResource('price-lists', PriceListController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:price_lists,view'])
                ->middlewareFor(['store'], ['check.permission:price_lists,add'])
                ->middlewareFor(['update'], ['check.permission:price_lists,edit'])
                ->middlewareFor(['destroy'], ['check.permission:price_lists,delete']);

            Route::get('customer-receipts/open-invoices', [CustomerReceiptController::class, 'openInvoices'])
                ->middleware('check.permission:customer_receipts,view');
            Route::get('customer-cheques', [CustomerChequeController::class, 'index'])
                ->middleware('check.permission:customer_cheques,view');
            Route::get('customer-cheques/{customer_cheque}', [CustomerChequeController::class, 'show'])
                ->middleware('check.permission:customer_cheques,view');
            Route::post('customer-cheques/{customer_cheque}/clear', [CustomerChequeController::class, 'clear'])
                ->middleware('check.permission:customer_cheques,edit');
            Route::post('customer-cheques/{customer_cheque}/bounce', [CustomerChequeController::class, 'bounce'])
                ->middleware('check.permission:customer_cheques,edit');
            Route::get('customer-receipts/available-credit', [CustomerReceiptController::class, 'availableCredit'])
                ->middleware('check.permission:customer_receipts,view');
            Route::post('customer-receipts/{customer_receipt}/apply-credit', [CustomerReceiptController::class, 'applyCredit'])
                ->middleware('check.permission:customer_receipts,edit');
            Route::get('customer-receipts', [CustomerReceiptController::class, 'index'])
                ->middleware('check.permission:customer_receipts,view');
            Route::post('customer-receipts', [CustomerReceiptController::class, 'store'])
                ->middleware('check.permission:customer_receipts,add');
            Route::get('customer-receipts/{customer_receipt}/pdf', [CustomerReceiptController::class, 'pdf'])
                ->middleware('check.permission:customer_receipts,print');
            Route::get('customer-receipts/{customer_receipt}', [CustomerReceiptController::class, 'show'])
                ->middleware('check.permission:customer_receipts,view');
            Route::put('customer-receipts/{customer_receipt}', [CustomerReceiptController::class, 'update'])
                ->middleware('check.permission:customer_receipts,edit');
            Route::delete('customer-receipts/{customer_receipt}', [CustomerReceiptController::class, 'destroy'])
                ->middleware('check.permission:customer_receipts,delete');
            Route::put('customer-receipts/{customer_receipt}/allocations', [CustomerReceiptController::class, 'syncAllocations'])
                ->middleware('check.permission:customer_receipts,edit');
            Route::post('customer-receipts/{customer_receipt}/post', [CustomerReceiptController::class, 'post'])
                ->middleware('check.permission:customer_receipts,edit');
            Route::post('customer-receipts/{customer_receipt}/reverse', [CustomerReceiptController::class, 'reverse'])
                ->middleware('check.permission:customer_receipts,reverse');

            Route::get('sales-credit-notes/invoice-lines', [SalesCreditNoteController::class, 'invoiceLines'])
                ->middleware('check.permission:sales_credit_notes,view');
            Route::get('sales-credit-notes', [SalesCreditNoteController::class, 'index'])
                ->middleware('check.permission:sales_credit_notes,view');
            Route::post('sales-credit-notes', [SalesCreditNoteController::class, 'store'])
                ->middleware('check.permission:sales_credit_notes,add');
            Route::get('sales-credit-notes/{sales_credit_note}/pdf', [SalesCreditNoteController::class, 'pdf'])
                ->middleware('check.permission:sales_credit_notes,print');
            Route::get('sales-credit-notes/{sales_credit_note}', [SalesCreditNoteController::class, 'show'])
                ->middleware('check.permission:sales_credit_notes,view');
            Route::put('sales-credit-notes/{sales_credit_note}', [SalesCreditNoteController::class, 'update'])
                ->middleware('check.permission:sales_credit_notes,edit');
            Route::delete('sales-credit-notes/{sales_credit_note}', [SalesCreditNoteController::class, 'destroy'])
                ->middleware('check.permission:sales_credit_notes,delete');
            Route::put('sales-credit-notes/{sales_credit_note}/lines', [SalesCreditNoteController::class, 'syncLines'])
                ->middleware('check.permission:sales_credit_notes,edit');
            Route::post('sales-credit-notes/{sales_credit_note}/post', [SalesCreditNoteController::class, 'post'])
                ->middleware('check.permission:sales_credit_notes,edit');
            Route::post('sales-credit-notes/{sales_credit_note}/apply', [SalesCreditNoteController::class, 'apply'])
                ->middleware('check.permission:sales_credit_notes,edit');
            Route::post('sales-credit-notes/{sales_credit_note}/reverse', [SalesCreditNoteController::class, 'reverse'])
                ->middleware('check.permission:sales_credit_notes,reverse');

            Route::get('customer-refunds/open-credit-notes', [CustomerRefundController::class, 'openCreditNotes'])
                ->middleware('check.permission:customer_refunds,view');
            Route::get('customer-refunds', [CustomerRefundController::class, 'index'])
                ->middleware('check.permission:customer_refunds,view');
            Route::post('customer-refunds', [CustomerRefundController::class, 'store'])
                ->middleware('check.permission:customer_refunds,add');
            Route::get('customer-refunds/{customer_refund}/pdf', [CustomerRefundController::class, 'pdf'])
                ->middleware('check.permission:customer_refunds,print');
            Route::get('customer-refunds/{customer_refund}', [CustomerRefundController::class, 'show'])
                ->middleware('check.permission:customer_refunds,view');
            Route::put('customer-refunds/{customer_refund}', [CustomerRefundController::class, 'update'])
                ->middleware('check.permission:customer_refunds,edit');
            Route::delete('customer-refunds/{customer_refund}', [CustomerRefundController::class, 'destroy'])
                ->middleware('check.permission:customer_refunds,delete');
            Route::put('customer-refunds/{customer_refund}/allocations', [CustomerRefundController::class, 'syncAllocations'])
                ->middleware('check.permission:customer_refunds,edit');
            Route::post('customer-refunds/{customer_refund}/post', [CustomerRefundController::class, 'post'])
                ->middleware('check.permission:customer_refunds,edit');
            Route::post('customer-refunds/{customer_refund}/reverse', [CustomerRefundController::class, 'reverse'])
                ->middleware('check.permission:customer_refunds,reverse');

            Route::get('sales-quotations', [SalesQuotationController::class, 'index'])
                ->middleware('check.permission:sales_quotations,view');
            Route::post('sales-quotations', [SalesQuotationController::class, 'store'])
                ->middleware('check.permission:sales_quotations,add');
            Route::get('sales-quotations/{sales_quotation}/pdf', [SalesQuotationController::class, 'pdf'])
                ->middleware('check.permission:sales_quotations,print');
            Route::get('sales-quotations/{sales_quotation}', [SalesQuotationController::class, 'show'])
                ->middleware('check.permission:sales_quotations,view');
            Route::put('sales-quotations/{sales_quotation}', [SalesQuotationController::class, 'update'])
                ->middleware('check.permission:sales_quotations,edit');
            Route::delete('sales-quotations/{sales_quotation}', [SalesQuotationController::class, 'destroy'])
                ->middleware('check.permission:sales_quotations,delete');
            Route::put('sales-quotations/{sales_quotation}/lines/sync', [SalesQuotationController::class, 'syncLines'])
                ->middleware('check.permission:sales_quotations,edit');
            Route::post('sales-quotations/{sales_quotation}/send', [SalesQuotationController::class, 'send'])
                ->middleware('check.permission:sales_quotations,edit');
            Route::post('sales-quotations/{sales_quotation}/accept', [SalesQuotationController::class, 'accept'])
                ->middleware('check.permission:sales_quotations,edit');
            Route::post('sales-quotations/{sales_quotation}/reject', [SalesQuotationController::class, 'reject'])
                ->middleware('check.permission:sales_quotations,edit');
            Route::post('sales-quotations/{sales_quotation}/expire', [SalesQuotationController::class, 'expire'])
                ->middleware('check.permission:sales_quotations,edit');
            Route::post('sales-quotations/{sales_quotation}/convert', [SalesQuotationController::class, 'convert'])
                ->middleware('check.permission:sales_quotations,edit');

            Route::get('sales-orders', [SalesOrderController::class, 'index'])
                ->middleware('check.permission:sales_orders,view');
            Route::post('sales-orders', [SalesOrderController::class, 'store'])
                ->middleware('check.permission:sales_orders,add');
            Route::get('sales-orders/{sales_order}/remaining-lines', [SalesOrderController::class, 'remainingLines'])
                ->middleware('check.permission:sales_orders,view');
            Route::get('sales-orders/{sales_order}/pdf', [SalesOrderController::class, 'pdf'])
                ->middleware('check.permission:sales_orders,print');
            Route::get('sales-orders/{sales_order}', [SalesOrderController::class, 'show'])
                ->middleware('check.permission:sales_orders,view');
            Route::put('sales-orders/{sales_order}', [SalesOrderController::class, 'update'])
                ->middleware('check.permission:sales_orders,edit');
            Route::delete('sales-orders/{sales_order}', [SalesOrderController::class, 'destroy'])
                ->middleware('check.permission:sales_orders,delete');
            Route::put('sales-orders/{sales_order}/lines/sync', [SalesOrderController::class, 'syncLines'])
                ->middleware('check.permission:sales_orders,edit');
            Route::post('sales-orders/{sales_order}/confirm', [SalesOrderController::class, 'confirm'])
                ->middleware('check.permission:sales_orders,edit');
            Route::post('sales-orders/{sales_order}/cancel', [SalesOrderController::class, 'cancel'])
                ->middleware('check.permission:sales_orders,edit');
            Route::post('sales-orders/{sales_order}/close', [SalesOrderController::class, 'close'])
                ->middleware('check.permission:sales_orders,edit');
            Route::post('sales-orders/{salesOrder}/deliver', [DeliveryNoteController::class, 'fromOrder'])
                ->middleware('check.permission:delivery_notes,add');
            Route::get('sales-orders/{salesOrder}/delivery-template', [DeliveryNoteController::class, 'orderTemplate'])
                ->middleware('check.permission:delivery_notes,add');
            Route::get('delivery-notes/deliverable-orders', [DeliveryNoteController::class, 'deliverableOrders'])
                ->middleware('check.permission:delivery_notes,add');
            Route::apiResource('delivery-notes', DeliveryNoteController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:delivery_notes,view'])
                ->middlewareFor(['store'], ['check.permission:delivery_notes,add'])
                ->middlewareFor(['update'], ['check.permission:delivery_notes,edit'])
                ->middlewareFor(['destroy'], ['check.permission:delivery_notes,delete']);
            Route::post('delivery-notes/{delivery_note}/post', [DeliveryNoteController::class, 'post'])
                ->middleware('check.permission:delivery_notes,edit');
            Route::post('delivery-notes/{delivery_note}/reverse', [DeliveryNoteController::class, 'reverse'])
                ->middleware('check.permission:delivery_notes,reverse');
            Route::post('delivery-notes/{delivery_note}/invoice', [DeliveryNoteController::class, 'invoice'])
                ->middleware('check.permission:sales_invoices,add');
            Route::get('delivery-notes/{delivery_note}/pdf', [DeliveryNoteController::class, 'pdf'])
                ->middleware(['check.permission:delivery_notes,view', 'check.permission:delivery_notes,print']);
            Route::post('sales-orders/{sales_order}/invoice', [SalesOrderController::class, 'invoice'])
                ->middleware('check.permission:sales_orders,edit');

            Route::get('sales-invoices/item-availability', [SalesInvoiceController::class, 'itemAvailability'])
                ->middleware('check.permission:sales_invoices,view');
            Route::get('sales-invoices', [SalesInvoiceController::class, 'index'])
                ->middleware('check.permission:sales_invoices,view');
            Route::post('sales-invoices', [SalesInvoiceController::class, 'store'])
                ->middleware('check.permission:sales_invoices,add');
            Route::post('sales-invoices/post', [SalesInvoiceController::class, 'postNew'])
                ->middleware('check.permission:sales_invoices,add');
            Route::get('sales-invoices/{sales_invoice}/pdf', [SalesInvoiceController::class, 'pdf'])
                ->middleware('check.permission:sales_invoices,print');
            Route::get('sales-invoices/{sales_invoice}', [SalesInvoiceController::class, 'show'])
                ->middleware('check.permission:sales_invoices,view');
            Route::put('sales-invoices/{sales_invoice}', [SalesInvoiceController::class, 'update'])
                ->middleware('check.permission:sales_invoices,edit');
            Route::delete('sales-invoices/{sales_invoice}', [SalesInvoiceController::class, 'destroy'])
                ->middleware('check.permission:sales_invoices,delete');
            Route::put('sales-invoices/{sales_invoice}/lines/sync', [SalesInvoiceController::class, 'syncLines'])
                ->middleware('check.permission:sales_invoices,edit');
            Route::put('sales-invoices/{sales_invoice}/payments', [SalesInvoiceController::class, 'syncPayments'])
                ->middleware('check.permission:sales_invoices,edit');
            Route::post('sales-invoices/{sales_invoice}/payments/record', [SalesInvoiceController::class, 'recordPayments'])
                ->middleware('check.permission:customer_receipts,add');
            Route::post('sales-invoices/{sales_invoice}/post', [SalesInvoiceController::class, 'post'])
                ->middleware('check.permission:sales_invoices,edit');
            Route::post('sales-invoices/{sales_invoice}/reverse', [SalesInvoiceController::class, 'reverse'])
                ->middleware('check.permission:sales_invoices,reverse');

            Route::get('salesmen/{salesman}/attachments/{attachment}/download', [SalesmanAttachmentController::class, 'download'])
                ->middleware('check.permission:salesmen,view')
                ->name('salesmen.attachments.download');
            Route::get('salesmen/{salesman}/attachments/{attachment}/view', [SalesmanAttachmentController::class, 'view'])
                ->middleware('check.permission:salesmen,view')
                ->name('salesmen.attachments.view');

            Route::apiResource('salesmen.attachments', SalesmanAttachmentController::class)
                ->only(['index', 'store', 'show', 'destroy'])
                ->middlewareFor(['index', 'show'], ['check.permission:salesmen,view'])
                ->middlewareFor(['store', 'destroy'], ['check.permission:salesmen,edit']);

            Route::apiResource('salesmen', SalesmanController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:salesmen,view'])
                ->middlewareFor(['store'], ['check.permission:salesmen,add'])
                ->middlewareFor(['update'], ['check.permission:salesmen,edit'])
                ->middlewareFor(['destroy'], ['check.permission:salesmen,delete']);

            Route::apiResource('customer-groups', CustomerGroupController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:customer_groups,view'])
                ->middlewareFor(['store'], ['check.permission:customer_groups,add'])
                ->middlewareFor(['update'], ['check.permission:customer_groups,edit'])
                ->middlewareFor(['destroy'], ['check.permission:customer_groups,delete']);

            Route::get('customers/{customer}/balance', [CustomerLedgerController::class, 'balance'])
                ->middleware('check.permission:customers,view');
            Route::get('customers/{customer}/opening-documents', [CustomerLedgerController::class, 'openingDocuments'])
                ->middleware('check.permission:customers,view');
            Route::get('customers/{customer}/ledger-entries', [CustomerLedgerController::class, 'index'])
                ->middleware('check.permission:customers,view');
            Route::get('customers/{customer}/ledger-export', [CustomerLedgerController::class, 'export'])
                ->middleware('check.permission:customers,view');

            Route::apiResource('customers.addresses', CustomerAddressController::class)
                ->scoped()
                ->middlewareFor(['index', 'show'], ['check.permission:customers,view'])
                ->middlewareFor(['store', 'update', 'destroy'], ['check.permission:customers,edit']);

            Route::apiResource('customers.contacts', CustomerContactController::class)
                ->scoped()
                ->middlewareFor(['index', 'show'], ['check.permission:customers,view'])
                ->middlewareFor(['store', 'update', 'destroy'], ['check.permission:customers,edit']);

            Route::get('customers/{customer}/attachments/{attachment}/download', [CustomerAttachmentController::class, 'download'])
                ->middleware('check.permission:customers,view')
                ->name('customers.attachments.download');
            Route::get('customers/{customer}/attachments/{attachment}/view', [CustomerAttachmentController::class, 'view'])
                ->middleware('check.permission:customers,view')
                ->name('customers.attachments.view');

            Route::apiResource('customers.attachments', CustomerAttachmentController::class)
                ->only(['index', 'store', 'show', 'destroy'])
                ->middlewareFor(['index', 'show'], ['check.permission:customers,view'])
                ->middlewareFor(['store', 'destroy'], ['check.permission:customers,edit']);

            Route::apiResource('customers', CustomerController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:customers,view'])
                ->middlewareFor(['store'], ['check.permission:customers,add'])
                ->middlewareFor(['update'], ['check.permission:customers,edit'])
                ->middlewareFor(['destroy'], ['check.permission:customers,delete']);
        });

        Route::middleware(['ensure.module:purchasing'])->group(function () {
            Route::get('supplier-payments/open-invoices', [SupplierPaymentController::class, 'openInvoices'])
                ->middleware('check.permission:supplier_payments,view');
            Route::get('supplier-payments', [SupplierPaymentController::class, 'index'])
                ->middleware('check.permission:supplier_payments,view');
            Route::post('supplier-payments', [SupplierPaymentController::class, 'store'])
                ->middleware('check.permission:supplier_payments,add');
            Route::get('supplier-payments/{supplier_payment}/pdf', [SupplierPaymentController::class, 'pdf'])
                ->middleware('check.permission:supplier_payments,print');
            Route::get('supplier-payments/{supplier_payment}', [SupplierPaymentController::class, 'show'])
                ->middleware('check.permission:supplier_payments,view');
            Route::put('supplier-payments/{supplier_payment}', [SupplierPaymentController::class, 'update'])
                ->middleware('check.permission:supplier_payments,edit');
            Route::delete('supplier-payments/{supplier_payment}', [SupplierPaymentController::class, 'destroy'])
                ->middleware('check.permission:supplier_payments,delete');
            Route::put('supplier-payments/{supplier_payment}/allocations', [SupplierPaymentController::class, 'syncAllocations'])
                ->middleware('check.permission:supplier_payments,edit');
            Route::post('supplier-payments/{supplier_payment}/post', [SupplierPaymentController::class, 'post'])
                ->middleware('check.permission:supplier_payments,edit');
            Route::post('supplier-payments/{supplier_payment}/reverse', [SupplierPaymentController::class, 'reverse'])
                ->middleware('check.permission:supplier_payments,reverse');

            Route::get('purchase-debit-notes/invoice-lines', [PurchaseDebitNoteController::class, 'invoiceLines'])
                ->middleware('check.permission:purchase_debit_notes,view');
            Route::get('purchase-debit-notes', [PurchaseDebitNoteController::class, 'index'])
                ->middleware('check.permission:purchase_debit_notes,view');
            Route::post('purchase-debit-notes', [PurchaseDebitNoteController::class, 'store'])
                ->middleware('check.permission:purchase_debit_notes,add');
            Route::get('purchase-debit-notes/{purchase_debit_note}/pdf', [PurchaseDebitNoteController::class, 'pdf'])
                ->middleware('check.permission:purchase_debit_notes,print');
            Route::get('purchase-debit-notes/{purchase_debit_note}', [PurchaseDebitNoteController::class, 'show'])
                ->middleware('check.permission:purchase_debit_notes,view');
            Route::put('purchase-debit-notes/{purchase_debit_note}', [PurchaseDebitNoteController::class, 'update'])
                ->middleware('check.permission:purchase_debit_notes,edit');
            Route::delete('purchase-debit-notes/{purchase_debit_note}', [PurchaseDebitNoteController::class, 'destroy'])
                ->middleware('check.permission:purchase_debit_notes,delete');
            Route::put('purchase-debit-notes/{purchase_debit_note}/lines', [PurchaseDebitNoteController::class, 'syncLines'])
                ->middleware('check.permission:purchase_debit_notes,edit');
            Route::post('purchase-debit-notes/{purchase_debit_note}/post', [PurchaseDebitNoteController::class, 'post'])
                ->middleware('check.permission:purchase_debit_notes,edit');
            Route::post('purchase-debit-notes/{purchase_debit_note}/apply', [PurchaseDebitNoteController::class, 'apply'])
                ->middleware('check.permission:purchase_debit_notes,edit');
            Route::post('purchase-debit-notes/{purchase_debit_note}/reverse', [PurchaseDebitNoteController::class, 'reverse'])
                ->middleware('check.permission:purchase_debit_notes,reverse');

            Route::get('supplier-refunds/open-debit-notes', [SupplierRefundController::class, 'openDebitNotes'])
                ->middleware('check.permission:supplier_refunds,view');
            Route::get('supplier-refunds', [SupplierRefundController::class, 'index'])
                ->middleware('check.permission:supplier_refunds,view');
            Route::post('supplier-refunds', [SupplierRefundController::class, 'store'])
                ->middleware('check.permission:supplier_refunds,add');
            Route::get('supplier-refunds/{supplier_refund}/pdf', [SupplierRefundController::class, 'pdf'])
                ->middleware('check.permission:supplier_refunds,print');
            Route::get('supplier-refunds/{supplier_refund}', [SupplierRefundController::class, 'show'])
                ->middleware('check.permission:supplier_refunds,view');
            Route::put('supplier-refunds/{supplier_refund}', [SupplierRefundController::class, 'update'])
                ->middleware('check.permission:supplier_refunds,edit');
            Route::delete('supplier-refunds/{supplier_refund}', [SupplierRefundController::class, 'destroy'])
                ->middleware('check.permission:supplier_refunds,delete');
            Route::put('supplier-refunds/{supplier_refund}/allocations', [SupplierRefundController::class, 'syncAllocations'])
                ->middleware('check.permission:supplier_refunds,edit');
            Route::post('supplier-refunds/{supplier_refund}/post', [SupplierRefundController::class, 'post'])
                ->middleware('check.permission:supplier_refunds,edit');
            Route::post('supplier-refunds/{supplier_refund}/reverse', [SupplierRefundController::class, 'reverse'])
                ->middleware('check.permission:supplier_refunds,reverse');

            // Landed costs: freight / customs bills spread over received goods.
            Route::get('landed-costs/sources', [LandedCostController::class, 'sources'])
                ->middleware('check.permission:landed_costs,view');
            Route::post('landed-costs/preview', [LandedCostController::class, 'preview'])
                ->middleware('check.permission:landed_costs,view');
            Route::apiResource('landed-costs', LandedCostController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:landed_costs,view'])
                ->middlewareFor(['store'], ['check.permission:landed_costs,add'])
                ->middlewareFor(['update'], ['check.permission:landed_costs,edit'])
                ->middlewareFor(['destroy'], ['check.permission:landed_costs,delete']);
            Route::post('landed-costs/{landed_cost}/post', [LandedCostController::class, 'post'])
                ->middleware('check.permission:landed_costs,edit');
            Route::post('landed-costs/{landed_cost}/reverse', [LandedCostController::class, 'reverse'])
                ->middleware('check.permission:landed_costs,reverse');
            Route::get('landed-costs/{landed_cost}/pdf', [LandedCostController::class, 'pdf'])
                ->middleware(['check.permission:landed_costs,view', 'check.permission:landed_costs,print']);

            Route::get('purchase-invoices', [PurchaseInvoiceController::class, 'index'])
                ->middleware('check.permission:purchase_invoices,view');
            Route::post('purchase-invoices', [PurchaseInvoiceController::class, 'store'])
                ->middleware('check.permission:purchase_invoices,add');
            Route::get('purchase-invoices/{purchase_invoice}/pdf', [PurchaseInvoiceController::class, 'pdf'])
                ->middleware('check.permission:purchase_invoices,print');
            Route::get('purchase-invoices/{purchase_invoice}', [PurchaseInvoiceController::class, 'show'])
                ->middleware('check.permission:purchase_invoices,view');
            Route::put('purchase-invoices/{purchase_invoice}', [PurchaseInvoiceController::class, 'update'])
                ->middleware('check.permission:purchase_invoices,edit');
            Route::delete('purchase-invoices/{purchase_invoice}', [PurchaseInvoiceController::class, 'destroy'])
                ->middleware('check.permission:purchase_invoices,delete');
            Route::put('purchase-invoices/{purchase_invoice}/lines/sync', [PurchaseInvoiceController::class, 'syncLines'])
                ->middleware('check.permission:purchase_invoices,edit');
            Route::post('purchase-invoices/{purchase_invoice}/post', [PurchaseInvoiceController::class, 'post'])
                ->middleware('check.permission:purchase_invoices,edit');
            Route::post('purchase-invoices/{purchase_invoice}/reverse', [PurchaseInvoiceController::class, 'reverse'])
                ->middleware('check.permission:purchase_invoices,reverse');

            Route::apiResource('supplier-groups', SupplierGroupController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:supplier_groups,view'])
                ->middlewareFor(['store'], ['check.permission:supplier_groups,add'])
                ->middlewareFor(['update'], ['check.permission:supplier_groups,edit'])
                ->middlewareFor(['destroy'], ['check.permission:supplier_groups,delete']);

            Route::get('suppliers/{supplier}/balance', [SupplierLedgerController::class, 'balance'])
                ->middleware('check.permission:suppliers,view');
            Route::get('suppliers/{supplier}/opening-documents', [SupplierLedgerController::class, 'openingDocuments'])
                ->middleware('check.permission:suppliers,view');
            Route::get('suppliers/{supplier}/ledger-entries', [SupplierLedgerController::class, 'index'])
                ->middleware('check.permission:suppliers,view');
            Route::get('suppliers/{supplier}/ledger-export', [SupplierLedgerController::class, 'export'])
                ->middleware('check.permission:suppliers,view');

            Route::apiResource('suppliers.addresses', SupplierAddressController::class)
                ->scoped()
                ->middlewareFor(['index', 'show'], ['check.permission:suppliers,view'])
                ->middlewareFor(['store', 'update', 'destroy'], ['check.permission:suppliers,edit']);

            Route::apiResource('suppliers.contacts', SupplierContactController::class)
                ->scoped()
                ->middlewareFor(['index', 'show'], ['check.permission:suppliers,view'])
                ->middlewareFor(['store', 'update', 'destroy'], ['check.permission:suppliers,edit']);

            Route::apiResource('suppliers.supplier-items', SupplierItemController::class)
                ->scoped()
                ->middlewareFor(['index', 'show'], ['check.permission:suppliers,view'])
                ->middlewareFor(['store', 'update', 'destroy'], ['check.permission:suppliers,edit']);

            Route::get('suppliers/{supplier}/attachments/{attachment}/download', [SupplierAttachmentController::class, 'download'])
                ->middleware('check.permission:suppliers,view')
                ->name('suppliers.attachments.download');
            Route::get('suppliers/{supplier}/attachments/{attachment}/view', [SupplierAttachmentController::class, 'view'])
                ->middleware('check.permission:suppliers,view')
                ->name('suppliers.attachments.view');

            Route::apiResource('suppliers.attachments', SupplierAttachmentController::class)
                ->only(['index', 'store', 'show', 'destroy'])
                ->middlewareFor(['index', 'show'], ['check.permission:suppliers,view'])
                ->middlewareFor(['store', 'destroy'], ['check.permission:suppliers,edit']);

            Route::apiResource('suppliers', SupplierController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:suppliers,view'])
                ->middlewareFor(['store'], ['check.permission:suppliers,add'])
                ->middlewareFor(['update'], ['check.permission:suppliers,edit'])
                ->middlewareFor(['destroy'], ['check.permission:suppliers,delete']);
        });

        Route::middleware(['ensure.module:accounting'])->group(function () {
            // Treasury: cash/bank accounts, transfers between them, expense vouchers.
            Route::apiResource('cash-bank-accounts', CashBankAccountController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:cash_bank_accounts,view'])
                ->middlewareFor(['store'], ['check.permission:cash_bank_accounts,add'])
                ->middlewareFor(['update'], ['check.permission:cash_bank_accounts,edit'])
                ->middlewareFor(['destroy'], ['check.permission:cash_bank_accounts,delete']);
            Route::apiResource('treasury-transfers', TreasuryTransferController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:treasury_transfers,view'])
                ->middlewareFor(['store'], ['check.permission:treasury_transfers,add'])
                ->middlewareFor(['update'], ['check.permission:treasury_transfers,edit'])
                ->middlewareFor(['destroy'], ['check.permission:treasury_transfers,delete']);
            Route::post('treasury-transfers/{treasury_transfer}/post', [TreasuryTransferController::class, 'post'])
                ->middleware('check.permission:treasury_transfers,edit');
            Route::post('treasury-transfers/{treasury_transfer}/reverse', [TreasuryTransferController::class, 'reverse'])
                ->middleware('check.permission:treasury_transfers,reverse');
            Route::get('expense-vouchers/deferral-defaults', [DeferralScheduleController::class, 'defaults'])
                ->middleware('check.permission:expense_vouchers,view');
            Route::apiResource('expense-vouchers', ExpenseVoucherController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:expense_vouchers,view'])
                ->middlewareFor(['store'], ['check.permission:expense_vouchers,add'])
                ->middlewareFor(['update'], ['check.permission:expense_vouchers,edit'])
                ->middlewareFor(['destroy'], ['check.permission:expense_vouchers,delete']);
            Route::post('expense-vouchers/{expense_voucher}/post', [ExpenseVoucherController::class, 'post'])
                ->middleware('check.permission:expense_vouchers,edit');
            Route::post('expense-vouchers/{expense_voucher}/reverse', [ExpenseVoucherController::class, 'reverse'])
                ->middleware('check.permission:expense_vouchers,reverse');

            Route::post('recurring-templates/preview', [RecurringTemplateController::class, 'previewDraft'])
                ->middleware('check.permission:recurring_entries,view');
            Route::apiResource('recurring-templates', RecurringTemplateController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:recurring_entries,view'])
                ->middlewareFor(['store'], ['check.permission:recurring_entries,add'])
                ->middlewareFor(['update'], ['check.permission:recurring_entries,edit'])
                ->middlewareFor(['destroy'], ['check.permission:recurring_entries,delete']);
            foreach (['run', 'pause', 'resume', 'skip', 'cancel'] as $recurringAction) {
                Route::post("recurring-templates/{recurring_template}/{$recurringAction}", [RecurringTemplateController::class, $recurringAction])
                    ->middleware('check.permission:recurring_entries,edit');
            }
            Route::get('recurring-templates/{recurring_template}/preview', [RecurringTemplateController::class, 'preview'])
                ->middleware('check.permission:recurring_entries,view');
            Route::get('recurring-runs', [RecurringRunController::class, 'index'])
                ->middleware('check.permission:recurring_entries,view');
            Route::post('recurring-runs/{recurring_run}/retry', [RecurringRunController::class, 'retry'])
                ->middleware('check.permission:recurring_entries,edit');

            Route::get('deferral-schedules/defaults', [DeferralScheduleController::class, 'defaults'])
                ->middleware('check.permission:deferral_schedules,view');
            Route::post('deferral-schedules/preview', [DeferralScheduleController::class, 'preview'])
                ->middleware('check.permission:deferral_schedules,view');
            Route::apiResource('deferral-schedules', DeferralScheduleController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:deferral_schedules,view'])
                ->middlewareFor(['store'], ['check.permission:deferral_schedules,add'])
                ->middlewareFor(['update'], ['check.permission:deferral_schedules,edit'])
                ->middlewareFor(['destroy'], ['check.permission:deferral_schedules,delete']);
            foreach (['activate', 'post-due', 'pause', 'resume'] as $deferralAction) {
                Route::post("deferral-schedules/{deferral_schedule}/{$deferralAction}", [DeferralScheduleController::class, match ($deferralAction) {
                    'post-due' => 'postDue',
                    default => $deferralAction,
                }])->middleware('check.permission:deferral_schedules,edit');
            }
            Route::post('deferral-schedules/{deferral_schedule}/lines/{line}/post', [DeferralScheduleController::class, 'postLine'])
                ->middleware('check.permission:deferral_schedules,edit');
            Route::post('deferral-schedules/{deferral_schedule}/lines/{line}/reverse', [DeferralScheduleController::class, 'reverseLine'])
                ->middleware('check.permission:deferral_schedules,reverse');
            Route::post('deferral-schedules/{deferral_schedule}/reschedule', [DeferralScheduleController::class, 'reschedule'])
                ->middleware('check.permission:deferral_schedules,edit');
            Route::post('deferral-schedules/{deferral_schedule}/recognize-remaining', [DeferralScheduleController::class, 'recognizeRemaining'])
                ->middleware('check.permission:deferral_schedules,edit');
            Route::post('deferral-schedules/{deferral_schedule}/cancel', [DeferralScheduleController::class, 'cancel'])
                ->middleware('check.permission:deferral_schedules,reverse');

            Route::get('accounting/deferral-balances', [DeferralReportController::class, 'balances'])
                ->middleware('check.permission:accounting_reports,view');
            Route::get('accounting/deferral-balances/export', [DeferralReportController::class, 'exportBalances'])
                ->middleware('check.permission:accounting_reports,export');
            Route::get('accounting/deferral-forecast', [DeferralReportController::class, 'forecast'])
                ->middleware('check.permission:accounting_reports,view');

            Route::apiResource('accounts', AccountController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:accounts,view'])
                ->middlewareFor(['store'], ['check.permission:accounts,add'])
                ->middlewareFor(['update'], ['check.permission:accounts,edit'])
                ->middlewareFor(['destroy'], ['check.permission:accounts,delete']);

            Route::get('account-mappings', [AccountMappingController::class, 'index'])
                ->middleware('check.permission:account_mappings,view');
            Route::put('account-mappings', [AccountMappingController::class, 'update'])
                ->middleware('check.permission:account_mappings,edit');

            Route::get('journal-entries/{journal_entry}/pdf', [JournalEntryController::class, 'pdf'])
                ->middleware('check.permission:journal_entries,print');
            Route::put('journal-entries/{journal_entry}/lines', [JournalEntryController::class, 'replaceLines'])
                ->middleware('check.permission:journal_entries,edit');
            Route::post('journal-entries/{journal_entry}/post', [JournalEntryController::class, 'post'])
                ->middleware('check.permission:journal_entries,edit');
            Route::post('journal-entries/{journal_entry}/reverse', [JournalEntryController::class, 'reverse'])
                ->middleware('check.permission:journal_entries,reverse');
            Route::apiResource('journal-entries', JournalEntryController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:journal_entries,view'])
                ->middlewareFor(['store'], ['check.permission:journal_entries,add'])
                ->middlewareFor(['update'], ['check.permission:journal_entries,edit'])
                ->middlewareFor(['destroy'], ['check.permission:journal_entries,delete']);

            // Permission is checked inside: add or edit on the document being posted.
            Route::post('budgets/check', [BudgetCheckController::class, 'check']);
            Route::get('budgets/{budget}/grid', [BudgetController::class, 'grid'])
                ->middleware('check.permission:budgets,view');
            Route::put('budgets/{budget}/lines', [BudgetController::class, 'saveLines'])
                ->middleware('check.permission:budgets,edit');
            Route::post('budgets/{budget}/spread', [BudgetController::class, 'spread'])
                ->middleware('check.permission:budgets,edit');
            Route::post('budgets/{budget}/copy-actuals', [BudgetController::class, 'copyActuals'])
                ->middleware('check.permission:budgets,edit');
            Route::post('budgets/{budget}/copy-from', [BudgetController::class, 'copyFrom'])
                ->middleware('check.permission:budgets,edit');
            Route::post('budgets/{budget}/approve', [BudgetController::class, 'approve'])
                ->middleware('check.permission:budgets,edit');
            Route::post('budgets/{budget}/revise', [BudgetController::class, 'revise'])
                ->middleware('check.permission:budgets,edit');
            Route::post('budgets/{budget}/archive', [BudgetController::class, 'archive'])
                ->middleware('check.permission:budgets,edit');
            Route::get('budgets/{budget}/export', [BudgetController::class, 'export'])
                ->middleware('check.permission:budgets,export');
            Route::post('budgets/{budget}/import', [BudgetController::class, 'import'])
                ->middleware('check.permission:budgets,import');
            Route::apiResource('budgets', BudgetController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:budgets,view'])
                ->middlewareFor(['store'], ['check.permission:budgets,add'])
                ->middlewareFor(['update'], ['check.permission:budgets,edit'])
                ->middlewareFor(['destroy'], ['check.permission:budgets,delete']);

            Route::get('accounting/trial-balance', [AccountingReportController::class, 'trialBalance'])
                ->middleware('check.permission:accounting_reports,view');
            Route::get('accounting/trial-balance/export', [AccountingReportController::class, 'exportTrialBalance'])
                ->middleware('check.permission:accounting_reports,export');
            Route::get('accounting/account-ledger', [AccountingReportController::class, 'accountLedger'])
                ->middleware('check.permission:accounting_reports,view');
            Route::get('accounting/account-ledger/export', [AccountingReportController::class, 'exportAccountLedger'])
                ->middleware('check.permission:accounting_reports,export');
            Route::get('reports/cash-flow', [AnalyticsReportController::class, 'show'])->defaults('report', 'cash-flow')
                ->middleware('check.permission:accounting_reports,view');
            Route::get('reports/cash-flow/export', [AnalyticsReportController::class, 'export'])->defaults('report', 'cash-flow')
                ->middleware('check.permission:accounting_reports,export');
            Route::get('reports/general-ledger', [AnalyticsReportController::class, 'show'])->defaults('report', 'general-ledger')
                ->middleware('check.permission:accounting_reports,view');
            Route::get('reports/general-ledger/export', [AnalyticsReportController::class, 'export'])->defaults('report', 'general-ledger')
                ->middleware('check.permission:accounting_reports,export');

            Route::get('accounting/income-statement', [AccountingReportController::class, 'incomeStatement'])
                ->middleware('check.permission:accounting_reports,view');
            Route::get('accounting/income-statement/export', [AccountingReportController::class, 'exportIncomeStatement'])
                ->middleware('check.permission:accounting_reports,export');
            Route::get('accounting/balance-sheet', [AccountingReportController::class, 'balanceSheet'])
                ->middleware('check.permission:accounting_reports,view');
            Route::get('accounting/balance-sheet/export', [AccountingReportController::class, 'exportBalanceSheet'])
                ->middleware('check.permission:accounting_reports,export');
            Route::get('accounting/vat-report', [AccountingReportController::class, 'vatReport'])
                ->middleware('check.permission:accounting_reports,view');
            Route::get('accounting/vat-report/export', [AccountingReportController::class, 'exportVatReport'])
                ->middleware('check.permission:accounting_reports,export');

            Route::get('accounting/vat-settlements', [VatSettlementController::class, 'index'])
                ->middleware('check.permission:vat_settlements,view');
            Route::get('accounting/vat-settlements/preview', [VatSettlementController::class, 'preview'])
                ->middleware('check.permission:vat_settlements,view');
            Route::post('accounting/vat-settlements', [VatSettlementController::class, 'store'])
                ->middleware('check.permission:vat_settlements,add');
            Route::post('accounting/vat-settlements/{journal_entry}/reverse', [VatSettlementController::class, 'reverse'])
                ->middleware('check.permission:vat_settlements,reverse');

            Route::get('accounting/currency-revaluations', [CurrencyRevaluationController::class, 'index'])
                ->middleware('check.permission:currency_revaluations,view');
            Route::get('accounting/currency-revaluations/preview', [CurrencyRevaluationController::class, 'preview'])
                ->middleware('check.permission:currency_revaluations,view');
            Route::post('accounting/currency-revaluations', [CurrencyRevaluationController::class, 'store'])
                ->middleware('check.permission:currency_revaluations,add');
            Route::delete('accounting/currency-revaluations/{date}', [CurrencyRevaluationController::class, 'destroy'])
                ->middleware('check.permission:currency_revaluations,reverse');

            Route::get('fixed-asset-categories/defaults', [FixedAssetCategoryController::class, 'defaults'])
                ->middleware('check.permission:fixed_asset_categories,view');
            Route::apiResource('fixed-asset-categories', FixedAssetCategoryController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:fixed_asset_categories,view'])
                ->middlewareFor(['store'], ['check.permission:fixed_asset_categories,add'])
                ->middlewareFor(['update'], ['check.permission:fixed_asset_categories,edit'])
                ->middlewareFor(['destroy'], ['check.permission:fixed_asset_categories,delete']);

            Route::post('fixed-assets/{fixed_asset}/activate', [FixedAssetController::class, 'activate'])
                ->middleware('check.permission:fixed_assets,edit');
            Route::post('fixed-assets/{fixed_asset}/estimate', [FixedAssetController::class, 'estimate'])
                ->middleware('check.permission:fixed_assets,edit');
            Route::post('fixed-assets/{fixed_asset}/dispose', [FixedAssetController::class, 'dispose'])
                ->middleware('check.permission:fixed_assets,edit');
            Route::post('fixed-assets/{fixed_asset}/reverse-disposal', [FixedAssetController::class, 'reverseDisposal'])
                ->middleware('check.permission:fixed_assets,reverse');
            Route::get('fixed-assets/{fixed_asset}/pdf', [FixedAssetController::class, 'pdf'])
                ->middleware('check.permission:fixed_assets,print');
            Route::apiResource('fixed-assets', FixedAssetController::class)
                ->middlewareFor(['index', 'show'], ['check.permission:fixed_assets,view'])
                ->middlewareFor(['store'], ['check.permission:fixed_assets,add'])
                ->middlewareFor(['update'], ['check.permission:fixed_assets,edit'])
                ->middlewareFor(['destroy'], ['check.permission:fixed_assets,delete']);

            Route::get('accounting/depreciation-runs', [DepreciationRunController::class, 'index'])
                ->middleware('check.permission:depreciation_runs,view');
            Route::get('accounting/depreciation-runs/preview', [DepreciationRunController::class, 'preview'])
                ->middleware('check.permission:depreciation_runs,view');
            Route::post('accounting/depreciation-runs', [DepreciationRunController::class, 'store'])
                ->middleware('check.permission:depreciation_runs,add');
            Route::delete('accounting/depreciation-runs/{month}', [DepreciationRunController::class, 'destroy'])
                ->middleware('check.permission:depreciation_runs,reverse');

            Route::get('reports/budget-vs-actual', [AnalyticsReportController::class, 'show'])->defaults('report', 'budget-vs-actual')
                ->middleware('check.permission:accounting_reports,view');
            Route::get('reports/budget-vs-actual/export', [AnalyticsReportController::class, 'export'])->defaults('report', 'budget-vs-actual')
                ->middleware('check.permission:accounting_reports,export');
            Route::get('reports/fixed-asset-register', [AnalyticsReportController::class, 'show'])->defaults('report', 'fixed-asset-register')
                ->middleware('check.permission:accounting_reports,view');
            Route::get('reports/fixed-asset-register/export', [AnalyticsReportController::class, 'export'])->defaults('report', 'fixed-asset-register')
                ->middleware('check.permission:accounting_reports,export');
            Route::get('reports/depreciation-schedule', [AnalyticsReportController::class, 'show'])->defaults('report', 'depreciation-schedule')
                ->middleware('check.permission:accounting_reports,view');
            Route::get('reports/depreciation-schedule/export', [AnalyticsReportController::class, 'export'])->defaults('report', 'depreciation-schedule')
                ->middleware('check.permission:accounting_reports,export');
            Route::get('reports/depreciation-by-period', [AnalyticsReportController::class, 'show'])->defaults('report', 'depreciation-by-period')
                ->middleware('check.permission:accounting_reports,view');
            Route::get('reports/depreciation-by-period/export', [AnalyticsReportController::class, 'export'])->defaults('report', 'depreciation-by-period')
                ->middleware('check.permission:accounting_reports,export');

            Route::get('accounting/period', [AccountingPeriodController::class, 'show'])
                ->middleware('check.permission:accounting_periods,view');
            Route::put('accounting/period', [AccountingPeriodController::class, 'update']);

            Route::get('accounting/fiscal-years', [FiscalYearController::class, 'index'])
                ->middleware('check.permission:accounting_periods,view');
            Route::post('accounting/fiscal-years/close', [FiscalYearController::class, 'close'])
                ->middleware('check.permission:accounting_periods,edit');
            Route::post('accounting/fiscal-years/{fiscal_year}/reverse', [FiscalYearController::class, 'reverse'])
                ->middleware('check.permission:accounting_periods,reopen');
        });
    });
});
