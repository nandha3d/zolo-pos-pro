<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Billing\SubscriptionController;
use App\Http\Controllers\Catalog\CatalogController;
use App\Http\Controllers\Finance\OperationsFinanceController;
use App\Http\Controllers\Finance\SupplierController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\Identity\RoleController;
use App\Http\Controllers\Identity\UserController;
use App\Http\Controllers\Inventory\InventoryController;
use App\Http\Controllers\Inventory\PurchaseController;
use App\Http\Controllers\Kitchen\KitchenController;
use App\Http\Controllers\Kitchen\WaiterApiController;
use App\Http\Controllers\Messaging\MessagingController;
use App\Http\Controllers\Orders\PosController;
use App\Http\Controllers\Orders\PublicOrderController;
use App\Http\Controllers\Orders\RegisterController;
use App\Http\Controllers\Outlet\AreaController;
use App\Http\Controllers\Outlet\CounterController;
use App\Http\Controllers\Outlet\OutletController;
use App\Http\Controllers\Outlet\PrinterController;
use App\Http\Controllers\Outlet\TableController;
use App\Http\Controllers\Payments\PaymentController;
use App\Http\Controllers\Reports\DashboardController;
use App\Http\Controllers\Reports\ReportController;
use App\Http\Controllers\Security\UploadController;
use App\Http\Controllers\Settings\SettingsController;
use App\Http\Controllers\System\UpdateController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', [HealthController::class, 'ready'])->name('api.health');

    // Public auth & SaaS signup endpoints (rate-limited)
    Route::post('/auth/login', [AuthController::class, 'login'])->name('api.auth.login');
    Route::post('/auth/waiter-login-check', [AuthController::class, 'waiterLoginCheck'])->name('api.auth.waiter-login');
    Route::post('/auth/forgot-password/request', [AuthController::class, 'forgotPasswordStepOne'])->name('api.auth.forgot.request');
    Route::post('/auth/forgot-password/complete', [AuthController::class, 'forgotPasswordStepDone'])->name('api.auth.forgot.complete');
    Route::match(['GET', 'POST'], '/saas/singup', [AuthController::class, 'singup'])->name('api.saas.singup');
    Route::post('/saas/verify-email', [SubscriptionController::class, 'verifyEmail'])
        ->middleware('throttle:10,1')
        ->name('api.saas.verify-email');
    Route::post('/devices/complete-pairing', [SubscriptionController::class, 'completePairing'])
        ->middleware('throttle:10,1')
        ->name('api.devices.complete-pairing');
    Route::get('/saas/plans', [PaymentController::class, 'saasPlans'])->name('api.saas.plans');

    // Legacy IR_api waiter login entrypoints (authenticated endpoints live under Sanctum below)
    Route::post('/ir-api/waiter_login_check', [WaiterApiController::class, 'loginCheck']);
    Route::post('/ir-api/waiter_login_pin_check', [WaiterApiController::class, 'loginCheck']);

    // Scoped QR public entrypoints & order status screen (rate-limited, zero PII)
    Route::middleware('throttle:60,1')->group(function (): void {
        Route::get('/public/self-order/{token}', [PublicOrderController::class, 'selfOrderEntry']);
        Route::post('/public/self-order/{token}', [PublicOrderController::class, 'placeSelfOrder'])->middleware('idempotent');
        Route::get('/public/invoice/{token}', [PublicOrderController::class, 'qrInvoice']);
        Route::get('/public/order-status', [PublicOrderController::class, 'orderStatusScreenData']);
        Route::post('/public/reservations', [PublicOrderController::class, 'createReservation']);
    });

    // Authenticated tenant-scoped routes
    // Signed private download endpoint (verifies signature without exposing filesystem paths)
    Route::get('/uploads/download/{companyId}/{filename}', [UploadController::class, 'download'])
        ->middleware('signed')
        ->whereNumber('companyId')
        ->name('api.uploads.download');

    Route::middleware(['auth:sanctum', 'tenant.context', 'demo.guard'])->group(function (): void {
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('api.auth.logout');
        Route::get('/auth/me', [AuthController::class, 'me'])->name('api.auth.me');
        Route::post('/auth/select-outlet', [AuthController::class, 'selectOutlet'])->name('api.auth.select-outlet');
        Route::post('/auth/change-password', [AuthController::class, 'changePassword'])->name('api.auth.change-password');
        Route::post('/auth/change-pin', [AuthController::class, 'changePin'])->name('api.auth.change-pin');

        // Users & Roles
        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users', [UserController::class, 'store']);
        Route::put('/users/{id}', [UserController::class, 'update']);
        Route::post('/users/{id}/activate', [UserController::class, 'setActiveStatus'])->defaults('status', 'Active');
        Route::post('/users/{id}/deactivate', [UserController::class, 'setActiveStatus'])->defaults('status', 'Inactive');
        Route::delete('/users/{id}', [UserController::class, 'destroy']);

        Route::get('/roles', [RoleController::class, 'index']);
        Route::post('/roles', [RoleController::class, 'store']);
        Route::put('/roles/{id}', [RoleController::class, 'update']);
        Route::delete('/roles/{id}', [RoleController::class, 'destroy']);

        // Outlets, Counters, Areas, Tables, Printers
        Route::get('/outlets', [OutletController::class, 'index']);
        Route::post('/outlets', [OutletController::class, 'store']);
        Route::put('/outlets/{id}', [OutletController::class, 'update']);
        Route::delete('/outlets/{id}', [OutletController::class, 'destroy']);

        Route::get('/counters', [CounterController::class, 'index']);
        Route::post('/counters', [CounterController::class, 'store']);
        Route::delete('/counters/{id}', [CounterController::class, 'destroy']);

        Route::get('/areas', [AreaController::class, 'index']);
        Route::post('/areas', [AreaController::class, 'store']);
        Route::delete('/areas/{id}', [AreaController::class, 'destroy']);

        Route::get('/tables', [TableController::class, 'index']);
        Route::post('/tables', [TableController::class, 'store']);
        Route::delete('/tables/{id}', [TableController::class, 'destroy']);

        Route::get('/printers', [PrinterController::class, 'index']);
        Route::post('/printers', [PrinterController::class, 'store']);
        Route::delete('/printers/{id}', [PrinterController::class, 'destroy']);

        // Settings, Tax, WhiteLabel, Plugins
        Route::get('/settings', [SettingsController::class, 'show']);
        Route::put('/settings', [SettingsController::class, 'update']);
        Route::put('/settings/tax', [SettingsController::class, 'updateTax']);
        Route::put('/settings/white-label', [SettingsController::class, 'updateWhiteLabel']);
        Route::get('/plugins', [SettingsController::class, 'plugins']);

        // POS & Order Engine (A04 + SaaS Entitlements)
        Route::get('/pos/catalog', [PosController::class, 'catalog'])->middleware('entitled:read');
        Route::post('/pos/running-orders', [PosController::class, 'saveRunningOrder'])->middleware(['idempotent', 'entitled:new_sale']);
        Route::post('/pos/sales', [PosController::class, 'finalizeSale'])->middleware(['idempotent', 'entitled:new_sale']);
        Route::post('/pos/sales/{saleId}/refund', [PosController::class, 'refund'])->middleware(['idempotent', 'entitled:in_flight_fulfillment']);
        Route::delete('/pos/sales/{saleId}', [PosController::class, 'voidSale'])->middleware('entitled:in_flight_fulfillment');
        Route::post('/pos/holds', [PosController::class, 'createHold'])->middleware(['idempotent', 'entitled:new_sale']);
        Route::post('/pos/tables/move', [PosController::class, 'moveTable'])->middleware('entitled:in_flight_fulfillment');
        Route::post('/pos/orders/merge', [PosController::class, 'mergeOrders'])->middleware('entitled:in_flight_fulfillment');
        Route::post('/pos/orders/{sourceOrderId}/split', [PosController::class, 'splitOrder'])->middleware('entitled:in_flight_fulfillment');
        Route::get('/pos/sales/{saleId}/invoice', [PosController::class, 'invoice'])->middleware('entitled:read');
        Route::post('/pos/sales/{saleId}/reprint', [PosController::class, 'reprint'])->middleware('entitled:in_flight_fulfillment');
        Route::post('/pos/sales/{saleId}/zatca', [PosController::class, 'submitZatca'])->middleware('entitled:in_flight_fulfillment');
        Route::post('/pos/print-jobs/sign', [SubscriptionController::class, 'signPrintJob'])->middleware('entitled:in_flight_fulfillment');
        Route::get('/pos/sync/running-orders', [PosController::class, 'pullRunningOrders'])->middleware('entitled:read');
        Route::post('/pos/sync/offline-batch', [PosController::class, 'offlineSyncBatch'])->middleware('entitled:in_flight_fulfillment');
        Route::get('/pos/reservations', [PosController::class, 'listReservations'])->middleware('entitled:read');
        Route::post('/pos/qr-tokens', [PosController::class, 'issueQrToken'])->middleware('idempotent');
        Route::delete('/pos/qr-tokens', [PosController::class, 'revokeQrToken']);

        // Register
        Route::get('/register/status', [RegisterController::class, 'status'])->middleware('entitled:read');
        Route::post('/register/open', [RegisterController::class, 'open'])->middleware(['idempotent', 'entitled:new_sale']);
        Route::post('/register/close', [RegisterController::class, 'close'])->middleware('entitled:in_flight_fulfillment');

        // SaaS Subscription, Devices, Offline Leases & Support Consent
        Route::get('/subscription', [SubscriptionController::class, 'subscriptionSummary']);
        Route::post('/subscription/invoices/renewal', [SubscriptionController::class, 'requestRenewalInvoice']);
        Route::get('/devices', [SubscriptionController::class, 'listDevices']);
        Route::post('/devices/pair', [SubscriptionController::class, 'createPairingCode']);
        Route::post('/devices/{deviceUuid}/revoke', [SubscriptionController::class, 'revokeDevice']);
        Route::post('/devices/offline-leases', [SubscriptionController::class, 'issueOfflineLease']);
        Route::post('/devices/offline-leases/verify', [SubscriptionController::class, 'verifyOfflineReconnect']);
        Route::post('/support-sessions/{sessionUuid}/consent', [SubscriptionController::class, 'grantSupportConsent']);
        Route::post('/support-sessions/{sessionUuid}/revoke', [SubscriptionController::class, 'revokeSupportConsent']);

        // Kitchen & Bar
        Route::get('/kitchen/orders', [KitchenController::class, 'orders']);
        Route::post('/kitchen/items/{detailId}/status', [KitchenController::class, 'updateItemStatus']);
        Route::post('/kitchen/orders/{kitchenSaleId}/cancel', [KitchenController::class, 'cancelOrder']);

        // Authenticated Waiter API (IR_api compatibility)
        Route::post('/ir-api/get_notifications', [WaiterApiController::class, 'getNotifications']);
        Route::post('/ir-api/collect_notification', [WaiterApiController::class, 'collectNotification']);
        Route::post('/ir-api/push_notification_status_change', [WaiterApiController::class, 'pushNotificationStatusChange']);
        Route::post('/ir-api/get_outlet_name', [WaiterApiController::class, 'getOutletName']);

        // Catalog, Inventory & Procurement (A05)
        Route::get('/catalog/categories', [CatalogController::class, 'listFoodMenuCategories']);
        Route::post('/catalog/categories', [CatalogController::class, 'storeFoodMenuCategory']);
        Route::get('/catalog/menus', [CatalogController::class, 'listFoodMenus']);
        Route::post('/catalog/menus', [CatalogController::class, 'storeFoodMenu']);
        Route::put('/catalog/menus/{menuId}/recipe', [CatalogController::class, 'updateFoodMenuRecipe']);
        Route::get('/catalog/ingredients', [CatalogController::class, 'listIngredients']);
        Route::post('/catalog/ingredients/import', [CatalogController::class, 'importIngredients']);
        Route::get('/catalog/modifiers', [CatalogController::class, 'listModifiers']);
        Route::get('/catalog/units', [CatalogController::class, 'listUnits']);
        Route::get('/catalog/promotions', [CatalogController::class, 'listPromotions']);
        Route::post('/catalog/promotions', [CatalogController::class, 'storePromotion']);
        Route::get('/catalog/delivery-partners', [CatalogController::class, 'listDeliveryPartners']);
        Route::get('/catalog/payment-methods', [CatalogController::class, 'listPaymentMethods']);

        Route::get('/inventory', [InventoryController::class, 'index']);
        Route::get('/inventory/purchases', [PurchaseController::class, 'index'])->middleware('entitled:read')->name('api.purchases.index');
        Route::get('/inventory/purchases/{purchase}', [PurchaseController::class, 'show'])->whereNumber('purchase')->middleware('entitled:read')->name('api.purchases.show');
        Route::post('/inventory/purchases', [PurchaseController::class, 'store'])->middleware(['tenant.permission:106,add', 'entitled:admin_write', 'idempotent'])->name('api.purchases.store');
        Route::post('/inventory/productions', [InventoryController::class, 'storeProduction'])->middleware('idempotent');
        Route::post('/inventory/transfers', [InventoryController::class, 'dispatchTransfer'])->middleware('idempotent');
        Route::post('/inventory/transfers/{transferId}/receive', [InventoryController::class, 'receiveTransfer'])->middleware('idempotent');
        Route::post('/inventory/wastes', [InventoryController::class, 'storeWaste'])->middleware('idempotent');
        Route::post('/inventory/adjustments', [InventoryController::class, 'storeAdjustment'])->middleware('idempotent');

        Route::get('/finance/customers', [OperationsFinanceController::class, 'listCustomers']);
        Route::post('/finance/customers', [OperationsFinanceController::class, 'storeCustomer']);
        Route::post('/finance/customer-due-receives', [OperationsFinanceController::class, 'receiveCustomerDue'])->middleware('idempotent');
        Route::get('/finance/suppliers', [OperationsFinanceController::class, 'listSuppliers'])->middleware('entitled:read')->name('api.suppliers.index');
        Route::post('/finance/suppliers', [SupplierController::class, 'store'])->middleware('entitled:admin_write')->name('api.suppliers.store');
        Route::get('/finance/suppliers/{supplier}', [SupplierController::class, 'show'])->whereNumber('supplier')->middleware('entitled:read')->name('api.suppliers.show');
        Route::put('/finance/suppliers/{supplier}', [SupplierController::class, 'update'])->whereNumber('supplier')->middleware('entitled:admin_write')->name('api.suppliers.update');
        Route::delete('/finance/suppliers/{supplier}', [SupplierController::class, 'archive'])->whereNumber('supplier')->middleware('entitled:admin_write')->name('api.suppliers.archive');
        Route::post('/finance/supplier-payments', [OperationsFinanceController::class, 'storeSupplierPayment'])->middleware('idempotent');
        Route::post('/finance/expenses', [OperationsFinanceController::class, 'storeExpense'])->middleware('idempotent');
        Route::post('/attendance/punch', [OperationsFinanceController::class, 'attendanceCheckInOut']);
        Route::get('/finance/currencies', [OperationsFinanceController::class, 'listCurrencies']);

        // Payments, SaaS & Webhooks Return (A06)
        Route::post('/payments/checkout', [PaymentController::class, 'checkout']);
        Route::get('/payments/return', [PaymentController::class, 'handleReturn']);
        Route::post('/payments/refund', [PaymentController::class, 'refund']);
        Route::get('/saas/payment-history', [PaymentController::class, 'saasHistory']);

        // Reports, Dashboard, PDF Receipts & QR Exports (A06 + Export Entitlements)
        Route::get('/dashboard/summary', [DashboardController::class, 'summary'])->middleware('entitled:read');
        Route::get('/reports/sales/{saleId}/pdf', [ReportController::class, 'invoicePdf'])->middleware('entitled:export_reporting,export_reporting');
        Route::get('/reports/{reportKey}', [ReportController::class, 'show'])->middleware('entitled:read')->name('api.reports.show');
        Route::get('/exports/qr', [ReportController::class, 'generateQr'])->middleware('entitled:export_reporting,export_reporting');

        // SMS & Email Notifications (A06)
        Route::post('/messaging/sms', [MessagingController::class, 'sendSms']);
        Route::post('/messaging/invoice-email', [MessagingController::class, 'sendInvoiceEmail']);

        // Private Uploads (A07)
        Route::post('/uploads', [UploadController::class, 'store']);

        // System Update Status (Super Admin read-only, remote auto-update disabled)
        Route::get('/system/update-status', [UpdateController::class, 'status']);
    });
});
