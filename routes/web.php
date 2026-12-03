<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Finance\SupplierController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\Inventory\PurchaseController;
use App\Http\Controllers\Orders\PublicOrderController;
use App\Http\Controllers\Reports\ReportController;
use App\Http\Controllers\Web\AppPageController;
use App\Http\Controllers\Web\CatalogOperationsController;
use App\Http\Controllers\Web\FinanceOperationsController;
use App\Http\Controllers\Web\InventoryOperationsController;
use App\Http\Controllers\Web\WorkspaceAdminController;
use Illuminate\Support\Facades\Route;

Route::get('/health/live', [HealthController::class, 'live'])->name('health.live');
Route::get('/health/ready', [HealthController::class, 'ready'])->name('health.ready');

Route::get('/', [AppPageController::class, 'home'])->name('home');

// Public web authentication & customer entrypoints
Route::get('/login', [AppPageController::class, 'loginForm'])->name('login');
Route::post('/login', [AuthController::class, 'webLogin'])->name('login.submit');
Route::post('/login/pin', [AuthController::class, 'webLogin'])->name('login.pin');
Route::get('/forgot-password', [AppPageController::class, 'forgotPasswordForm'])->name('forgot-password');
Route::get('/signup', [AppPageController::class, 'signupForm'])->name('signup');
Route::get('/verify-email', [AppPageController::class, 'signupForm'])->name('verify-email');
Route::get('/access-denied', [AppPageController::class, 'accessDenied'])->name('access-denied');
Route::get('/subscription/locked', [AppPageController::class, 'subscriptionLocked'])->name('subscription.locked');
Route::get('/online-order', [AppPageController::class, 'onlineOrder'])->name('online-order');
Route::get('/customer-display', [AppPageController::class, 'customerDisplay'])->name('customer-display');

// Legacy CodeIgniter compatibility aliases (CSRF-protected web mutations)
Route::post('/Authentication/loginCheck', [AuthController::class, 'login'])->name('legacy.login-check');
Route::post('/waiter-login-check', [AuthController::class, 'waiterLoginCheck'])->name('legacy.waiter-login-check');
Route::post('/forgot-password-step-one', [AuthController::class, 'forgotPasswordStepOne'])->name('legacy.forgot-step-one');
Route::post('/forgot-password-step-final', [AuthController::class, 'forgotPasswordStepDone'])->name('legacy.forgot-step-final');
Route::match(['GET', 'POST'], '/singup', [AuthController::class, 'singup'])->name('legacy.singup');
Route::get('/plan', [AuthController::class, 'singup'])->name('legacy.plan');

// Scoped QR public entrypoints
Route::get('/invoice/{token}', [PublicOrderController::class, 'qrInvoice'])->name('legacy.qr-invoice');
Route::get('/order-status-screen-data', [PublicOrderController::class, 'orderStatusScreenData'])->name('legacy.order-status-data');

Route::middleware(['auth', 'tenant.context', 'demo.guard'])->group(function (): void {
    Route::post('/logout', [AuthController::class, 'webLogout'])->name('logout');
    Route::post('/Authentication/logOut', [AuthController::class, 'logout'])->name('legacy.logout');
    Route::post('/online_order_logout', [AuthController::class, 'logout'])->name('legacy.online-logout');
    Route::post('/Authentication/changePassword', [AuthController::class, 'changePassword'])->name('legacy.change-password');
    Route::post('/Authentication/changePin', [AuthController::class, 'changePin'])->name('legacy.change-pin');

    // Named authenticated operational screens
    Route::get('/dashboard', [AppPageController::class, 'dashboard'])->middleware('entitled:read')->name('dashboard');
    Route::get('/pos', [AppPageController::class, 'pos'])->middleware('entitled:read')->name('pos');
    Route::get('/kitchen', [AppPageController::class, 'kitchen'])->middleware('entitled:read')->name('kitchen');
    Route::get('/bar', [AppPageController::class, 'bar'])->middleware('entitled:read')->name('bar');
    Route::get('/waiter', [AppPageController::class, 'waiter'])->middleware('entitled:read')->name('waiter');
    Route::get('/tables', [WorkspaceAdminController::class, 'tables'])->middleware('entitled:read')->name('tables');
    Route::post('/tables', [WorkspaceAdminController::class, 'storeTable'])->middleware('entitled:admin_write')->name('tables.store');
    Route::post('/tables/{table}/qr', [WorkspaceAdminController::class, 'issueTableQr'])->whereNumber('table')->middleware('entitled:admin_write')->name('tables.qr.issue');
    Route::get('/sales', [AppPageController::class, 'sales'])->middleware('entitled:read')->name('sales');
    Route::get('/catalog', [CatalogOperationsController::class, 'menus'])->middleware('entitled:read')->name('catalog');
    Route::post('/catalog/menus', [CatalogOperationsController::class, 'storeMenu'])->middleware('entitled:admin_write')->name('catalog.menus.store');
    Route::put('/catalog/menus/{menu}', [CatalogOperationsController::class, 'updateMenu'])->whereNumber('menu')->middleware('entitled:admin_write')->name('catalog.menus.update');
    Route::put('/catalog/menus/{menu}/recipe', [CatalogOperationsController::class, 'updateMenuRecipe'])->whereNumber('menu')->middleware('entitled:admin_write')->name('catalog.menus.recipe');
    Route::post('/catalog/menus/{menu}/modifiers', [CatalogOperationsController::class, 'syncMenuModifiers'])->whereNumber('menu')->middleware('entitled:admin_write')->name('catalog.menus.modifiers');
    Route::post('/catalog/menus/import', [CatalogOperationsController::class, 'importMenus'])->middleware('entitled:admin_write')->name('catalog.menus.import');
    Route::delete('/catalog/menus/{menu}', [CatalogOperationsController::class, 'archiveMenu'])->whereNumber('menu')->middleware('entitled:admin_write')->name('catalog.menus.archive');
    Route::get('/catalog/categories', [CatalogOperationsController::class, 'categories'])->middleware('entitled:read')->name('catalog.categories.index');
    Route::post('/catalog/categories', [CatalogOperationsController::class, 'storeCategory'])->middleware('entitled:admin_write')->name('catalog.categories.store');
    Route::put('/catalog/categories/{category}', [CatalogOperationsController::class, 'updateCategory'])->whereNumber('category')->middleware('entitled:admin_write')->name('catalog.categories.update');
    Route::delete('/catalog/categories/{category}', [CatalogOperationsController::class, 'archiveCategory'])->whereNumber('category')->middleware('entitled:admin_write')->name('catalog.categories.archive');
    Route::get('/catalog/ingredients', [CatalogOperationsController::class, 'ingredients'])->middleware('entitled:read')->name('catalog.ingredients.index');
    Route::post('/catalog/ingredients', [CatalogOperationsController::class, 'storeIngredient'])->middleware('entitled:admin_write')->name('catalog.ingredients.store');
    Route::put('/catalog/ingredients/{ingredient}', [CatalogOperationsController::class, 'updateIngredient'])->whereNumber('ingredient')->middleware('entitled:admin_write')->name('catalog.ingredients.update');
    Route::delete('/catalog/ingredients/{ingredient}', [CatalogOperationsController::class, 'archiveIngredient'])->whereNumber('ingredient')->middleware('entitled:admin_write')->name('catalog.ingredients.archive');
    Route::post('/catalog/ingredients/import', [CatalogOperationsController::class, 'importIngredients'])->middleware('entitled:admin_write')->name('catalog.ingredients.import');
    Route::post('/catalog/ingredient-categories', [CatalogOperationsController::class, 'storeIngredientCategory'])->middleware('entitled:admin_write')->name('catalog.ingredient-categories.store');
    Route::put('/catalog/ingredient-categories/{category}', [CatalogOperationsController::class, 'updateIngredientCategory'])->whereNumber('category')->middleware('entitled:admin_write')->name('catalog.ingredient-categories.update');
    Route::delete('/catalog/ingredient-categories/{category}', [CatalogOperationsController::class, 'archiveIngredientCategory'])->whereNumber('category')->middleware('entitled:admin_write')->name('catalog.ingredient-categories.archive');
    Route::get('/catalog/units', [CatalogOperationsController::class, 'units'])->middleware('entitled:read')->name('catalog.units.index');
    Route::post('/catalog/units', [CatalogOperationsController::class, 'storeUnit'])->middleware('entitled:admin_write')->name('catalog.units.store');
    Route::put('/catalog/units/{unit}', [CatalogOperationsController::class, 'updateUnit'])->whereNumber('unit')->middleware('entitled:admin_write')->name('catalog.units.update');
    Route::delete('/catalog/units/{unit}', [CatalogOperationsController::class, 'archiveUnit'])->whereNumber('unit')->middleware('entitled:admin_write')->name('catalog.units.archive');
    Route::get('/catalog/modifiers', [CatalogOperationsController::class, 'modifiers'])->middleware('entitled:read')->name('catalog.modifiers.index');
    Route::post('/catalog/modifiers', [CatalogOperationsController::class, 'storeModifier'])->middleware('entitled:admin_write')->name('catalog.modifiers.store');
    Route::put('/catalog/modifiers/{modifier}', [CatalogOperationsController::class, 'updateModifier'])->whereNumber('modifier')->middleware('entitled:admin_write')->name('catalog.modifiers.update');
    Route::delete('/catalog/modifiers/{modifier}', [CatalogOperationsController::class, 'archiveModifier'])->whereNumber('modifier')->middleware('entitled:admin_write')->name('catalog.modifiers.archive');
    Route::get('/catalog/pre-made-foods', [CatalogOperationsController::class, 'preMadeFoods'])->middleware('entitled:read')->name('catalog.pre-made-foods.index');
    Route::post('/catalog/pre-made-foods', [CatalogOperationsController::class, 'storePreMadeFood'])->middleware('entitled:admin_write')->name('catalog.pre-made-foods.store');
    Route::put('/catalog/pre-made-foods/{food}', [CatalogOperationsController::class, 'updatePreMadeFood'])->whereNumber('food')->middleware('entitled:admin_write')->name('catalog.pre-made-foods.update');
    Route::delete('/catalog/pre-made-foods/{food}', [CatalogOperationsController::class, 'archivePreMadeFood'])->whereNumber('food')->middleware('entitled:admin_write')->name('catalog.pre-made-foods.archive');
    Route::get('/promotions', [CatalogOperationsController::class, 'promotions'])->middleware('entitled:read')->name('promotions.index');
    Route::post('/promotions', [CatalogOperationsController::class, 'storePromotion'])->middleware('entitled:admin_write')->name('promotions.store');
    Route::put('/promotions/{promotion}', [CatalogOperationsController::class, 'updatePromotion'])->whereNumber('promotion')->middleware('entitled:admin_write')->name('promotions.update');
    Route::post('/promotions/{promotion}/toggle', [CatalogOperationsController::class, 'togglePromotion'])->whereNumber('promotion')->middleware('entitled:admin_write')->name('promotions.toggle');
    Route::delete('/promotions/{promotion}', [CatalogOperationsController::class, 'archivePromotion'])->whereNumber('promotion')->middleware('entitled:admin_write')->name('promotions.archive');
    Route::get('/inventory', [InventoryOperationsController::class, 'index'])->middleware('entitled:read')->name('inventory');
    Route::get('/inventory/adjustments', [InventoryOperationsController::class, 'adjustments'])->middleware('entitled:read')->name('inventory.adjustments.index');
    Route::post('/inventory/adjustments', [InventoryOperationsController::class, 'storeAdjustment'])->middleware('entitled:admin_write')->name('inventory.adjustments.store');
    Route::delete('/inventory/adjustments/{adjustment}', [InventoryOperationsController::class, 'archiveAdjustment'])->whereNumber('adjustment')->middleware('entitled:admin_write')->name('inventory.adjustments.archive');
    Route::get('/inventory/wastes', [InventoryOperationsController::class, 'wastes'])->middleware('entitled:read')->name('inventory.wastes.index');
    Route::post('/inventory/wastes', [InventoryOperationsController::class, 'storeWaste'])->middleware('entitled:admin_write')->name('inventory.wastes.store');
    Route::delete('/inventory/wastes/{waste}', [InventoryOperationsController::class, 'archiveWaste'])->whereNumber('waste')->middleware('entitled:admin_write')->name('inventory.wastes.archive');
    Route::get('/inventory/transfers', [InventoryOperationsController::class, 'transfers'])->middleware('entitled:read')->name('inventory.transfers.index');
    Route::post('/inventory/transfers', [InventoryOperationsController::class, 'storeTransfer'])->middleware('entitled:admin_write')->name('inventory.transfers.store');
    Route::post('/inventory/transfers/{transfer}/receive', [InventoryOperationsController::class, 'receiveTransfer'])->whereNumber('transfer')->middleware('entitled:admin_write')->name('inventory.transfers.receive');
    Route::delete('/inventory/transfers/{transfer}', [InventoryOperationsController::class, 'archiveTransfer'])->whereNumber('transfer')->middleware('entitled:admin_write')->name('inventory.transfers.archive');
    Route::get('/inventory/productions', [InventoryOperationsController::class, 'productions'])->middleware('entitled:read')->name('inventory.productions.index');
    Route::post('/inventory/productions', [InventoryOperationsController::class, 'storeProduction'])->middleware('entitled:admin_write')->name('inventory.productions.store');
    Route::delete('/inventory/productions/{production}', [InventoryOperationsController::class, 'archiveProduction'])->whereNumber('production')->middleware('entitled:admin_write')->name('inventory.productions.archive');
    Route::prefix('suppliers')->name('suppliers.')->group(function (): void {
        Route::get('/', [SupplierController::class, 'index'])->middleware('entitled:read')->name('index');
        Route::get('/create', [SupplierController::class, 'create'])->middleware('entitled:admin_write')->name('create');
        Route::post('/', [SupplierController::class, 'store'])->middleware('entitled:admin_write')->name('store');
        Route::get('/{supplier}', [SupplierController::class, 'show'])->whereNumber('supplier')->middleware('entitled:read')->name('show');
        Route::get('/{supplier}/edit', [SupplierController::class, 'edit'])->whereNumber('supplier')->middleware('entitled:admin_write')->name('edit');
        Route::put('/{supplier}', [SupplierController::class, 'update'])->whereNumber('supplier')->middleware('entitled:admin_write')->name('update');
        Route::delete('/{supplier}', [SupplierController::class, 'archive'])->whereNumber('supplier')->middleware('entitled:admin_write')->name('archive');
    });
    Route::prefix('purchases')->name('purchases.')->group(function (): void {
        Route::get('/', [PurchaseController::class, 'index'])->middleware('entitled:read')->name('index');
        Route::get('/create', [PurchaseController::class, 'create'])->middleware('entitled:admin_write')->name('create');
        Route::post('/', [PurchaseController::class, 'store'])->middleware('entitled:admin_write')->name('store');
        Route::get('/{purchase}', [PurchaseController::class, 'show'])->whereNumber('purchase')->middleware('entitled:read')->name('show');
    });
    Route::get('/customers', [FinanceOperationsController::class, 'customers'])->middleware('entitled:read')->name('customers.index');
    Route::post('/customers', [FinanceOperationsController::class, 'storeCustomer'])->middleware('entitled:admin_write')->name('customers.store');
    Route::put('/customers/{customer}', [FinanceOperationsController::class, 'updateCustomer'])->whereNumber('customer')->middleware('entitled:admin_write')->name('customers.update');
    Route::delete('/customers/{customer}', [FinanceOperationsController::class, 'archiveCustomer'])->whereNumber('customer')->middleware('entitled:admin_write')->name('customers.archive');
    Route::get('/finance/customer-dues', [FinanceOperationsController::class, 'customerDues'])->middleware('entitled:read')->name('finance.customer-dues.index');
    Route::post('/finance/customer-dues', [FinanceOperationsController::class, 'storeCustomerDue'])->middleware('entitled:admin_write')->name('finance.customer-dues.store');
    Route::delete('/finance/customer-dues/{due}', [FinanceOperationsController::class, 'reverseCustomerDue'])->whereNumber('due')->middleware('entitled:admin_write')->name('finance.customer-dues.reverse');
    Route::get('/finance/supplier-payments', [FinanceOperationsController::class, 'supplierPayments'])->middleware('entitled:read')->name('finance.supplier-payments.index');
    Route::post('/finance/supplier-payments', [FinanceOperationsController::class, 'storeSupplierPayment'])->middleware('entitled:admin_write')->name('finance.supplier-payments.store');
    Route::delete('/finance/supplier-payments/{payment}', [FinanceOperationsController::class, 'reverseSupplierPayment'])->whereNumber('payment')->middleware('entitled:admin_write')->name('finance.supplier-payments.reverse');
    Route::get('/expenses', [FinanceOperationsController::class, 'expenses'])->middleware('entitled:read')->name('expenses.index');
    Route::post('/expenses', [FinanceOperationsController::class, 'storeExpense'])->middleware('entitled:admin_write')->name('expenses.store');
    Route::put('/expenses/{expense}', [FinanceOperationsController::class, 'updateExpense'])->whereNumber('expense')->middleware('entitled:admin_write')->name('expenses.update');
    Route::delete('/expenses/{expense}', [FinanceOperationsController::class, 'archiveExpense'])->whereNumber('expense')->middleware('entitled:admin_write')->name('expenses.archive');
    Route::post('/expenses/categories', [FinanceOperationsController::class, 'storeExpenseCategory'])->middleware('entitled:admin_write')->name('expenses.categories.store');
    Route::put('/expenses/categories/{category}', [FinanceOperationsController::class, 'updateExpenseCategory'])->whereNumber('category')->middleware('entitled:admin_write')->name('expenses.categories.update');
    Route::delete('/expenses/categories/{category}', [FinanceOperationsController::class, 'archiveExpenseCategory'])->whereNumber('category')->middleware('entitled:admin_write')->name('expenses.categories.archive');
    Route::get('/finance/currencies', [FinanceOperationsController::class, 'currencies'])->middleware('entitled:read')->name('finance.currencies.index');
    Route::post('/finance/currencies', [FinanceOperationsController::class, 'storeCurrency'])->middleware('entitled:admin_write')->name('finance.currencies.store');
    Route::put('/finance/currencies/{currency}', [FinanceOperationsController::class, 'updateCurrency'])->whereNumber('currency')->middleware('entitled:admin_write')->name('finance.currencies.update');
    Route::delete('/finance/currencies/{currency}', [FinanceOperationsController::class, 'archiveCurrency'])->whereNumber('currency')->middleware('entitled:admin_write')->name('finance.currencies.archive');
    Route::post('/finance/payment-methods', [FinanceOperationsController::class, 'storePaymentMethod'])->middleware('entitled:admin_write')->name('finance.payment-methods.store');
    Route::put('/finance/payment-methods/{method}', [FinanceOperationsController::class, 'updatePaymentMethod'])->whereNumber('method')->middleware('entitled:admin_write')->name('finance.payment-methods.update');
    Route::delete('/finance/payment-methods/{method}', [FinanceOperationsController::class, 'archivePaymentMethod'])->whereNumber('method')->middleware('entitled:admin_write')->name('finance.payment-methods.archive');
    Route::post('/finance/denominations', [FinanceOperationsController::class, 'storeDenomination'])->middleware('entitled:admin_write')->name('finance.denominations.store');
    Route::delete('/finance/denominations/{denomination}', [FinanceOperationsController::class, 'archiveDenomination'])->whereNumber('denomination')->middleware('entitled:admin_write')->name('finance.denominations.archive');
    Route::post('/finance/delivery-partners', [FinanceOperationsController::class, 'storeDeliveryPartner'])->middleware('entitled:admin_write')->name('finance.delivery-partners.store');
    Route::delete('/finance/delivery-partners/{partner}', [FinanceOperationsController::class, 'archiveDeliveryPartner'])->whereNumber('partner')->middleware('entitled:admin_write')->name('finance.delivery-partners.archive');
    Route::get('/reports', [ReportController::class, 'index'])->middleware('entitled:read')->name('reports');
    Route::get('/reports/{reportKey}', [ReportController::class, 'show'])->middleware('entitled:read')->name('reports.show');
    Route::get('/reports/{reportKey}/export', [ReportController::class, 'show'])->middleware('entitled:export_reporting,export_reporting')->name('reports.export');
    Route::get('/outlets', [WorkspaceAdminController::class, 'outlets'])->middleware('entitled:read')->name('outlets');
    Route::post('/outlets/sub/{kind}', [WorkspaceAdminController::class, 'storeOutletSubResource'])->whereIn('kind', ['area', 'counter', 'printer'])->middleware('entitled:admin_write')->name('outlets.sub.store');
    Route::get('/users', [WorkspaceAdminController::class, 'users'])->middleware('entitled:read')->name('users');
    Route::post('/users', [WorkspaceAdminController::class, 'storeUser'])->middleware('entitled:admin_write')->name('users.store');
    Route::get('/roles', [WorkspaceAdminController::class, 'roles'])->middleware('entitled:read')->name('roles.index');
    Route::post('/roles', [WorkspaceAdminController::class, 'storeRole'])->middleware('entitled:admin_write')->name('roles.store');
    Route::get('/attendance', [WorkspaceAdminController::class, 'attendance'])->middleware('entitled:read')->name('attendance.index');
    Route::post('/attendance/punch', [WorkspaceAdminController::class, 'punchAttendance'])->middleware('entitled:admin_write')->name('attendance.punch');
    Route::get('/register', [WorkspaceAdminController::class, 'register'])->middleware('entitled:read')->name('register');
    Route::post('/register/open', [WorkspaceAdminController::class, 'openRegister'])->middleware('entitled:new_sale')->name('register.open');
    Route::post('/register/close', [WorkspaceAdminController::class, 'closeRegister'])->middleware('entitled:in_flight_fulfillment')->name('register.close');
    Route::get('/reservations', [WorkspaceAdminController::class, 'reservations'])->middleware('entitled:read')->name('reservations.index');
    Route::post('/reservations', [WorkspaceAdminController::class, 'storeReservation'])->middleware('entitled:new_sale')->name('reservations.store');
    Route::get('/subscription', [AppPageController::class, 'subscription'])->middleware('entitled:read')->name('subscription');
    Route::get('/devices', [AppPageController::class, 'devices'])->middleware('entitled:read')->name('devices');
    Route::get('/settings', [AppPageController::class, 'settings'])->middleware('entitled:read')->name('settings');
    Route::post('/settings', [AppPageController::class, 'saveSettings'])->middleware('entitled:admin_write')->name('settings.save');

    // Explicit legacy CodeIgniter screen aliases
    Route::get('/Dashboard/dashboard', [AppPageController::class, 'dashboard'])->middleware('entitled:read')->name('legacy.dashboard');
    Route::get('/Sale/POS', [AppPageController::class, 'pos'])->middleware('entitled:read')->name('legacy.pos');
    Route::get('/Sale/sales', [AppPageController::class, 'sales'])->middleware('entitled:read')->name('legacy.sales');
    Route::get('/Kitchen/kitchens', [AppPageController::class, 'kitchen'])->middleware('entitled:read')->name('legacy.kitchen');
    Route::get('/Bar/bars', [AppPageController::class, 'bar'])->middleware('entitled:read')->name('legacy.bar');
    Route::get('/Waiter/waiters', [AppPageController::class, 'waiter'])->middleware('entitled:read')->name('legacy.waiter');
    Route::get('/Setting/index', [AppPageController::class, 'settings'])->middleware('entitled:read')->name('legacy.settings');
});
