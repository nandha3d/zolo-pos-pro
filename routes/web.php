<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Finance\SupplierController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\Inventory\PurchaseController;
use App\Http\Controllers\Orders\PublicOrderController;
use App\Http\Controllers\Reports\ReportController;
use App\Http\Controllers\Web\AppPageController;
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
    Route::get('/dashboard', [AppPageController::class, 'dashboard'])->name('dashboard');
    Route::get('/pos', [AppPageController::class, 'pos'])->name('pos');
    Route::get('/kitchen', [AppPageController::class, 'kitchen'])->name('kitchen');
    Route::get('/bar', [AppPageController::class, 'bar'])->name('bar');
    Route::get('/waiter', [AppPageController::class, 'waiter'])->name('waiter');
    Route::get('/tables', [AppPageController::class, 'tables'])->name('tables');
    Route::get('/sales', [AppPageController::class, 'sales'])->name('sales');
    Route::get('/catalog', [AppPageController::class, 'catalog'])->name('catalog');
    Route::get('/inventory', [AppPageController::class, 'inventory'])->name('inventory');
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
    Route::get('/customers', [AppPageController::class, 'customers'])->middleware('entitled:read')->name('customers.index');
    Route::post('/customers', [AppPageController::class, 'storeCustomer'])->middleware('entitled:admin_write')->name('customers.store');
    Route::get('/expenses', [AppPageController::class, 'expenses'])->middleware('entitled:read')->name('expenses.index');
    Route::post('/expenses', [AppPageController::class, 'storeExpense'])->middleware('entitled:admin_write')->name('expenses.store');
    Route::get('/reports', [ReportController::class, 'index'])->middleware('entitled:read')->name('reports');
    Route::get('/reports/{reportKey}', [ReportController::class, 'show'])->middleware('entitled:read')->name('reports.show');
    Route::get('/reports/{reportKey}/export', [ReportController::class, 'show'])->middleware('entitled:export_reporting,export_reporting')->name('reports.export');
    Route::get('/outlets', [AppPageController::class, 'outlets'])->name('outlets');
    Route::get('/users', [AppPageController::class, 'users'])->name('users');
    Route::get('/register', [AppPageController::class, 'register'])->name('register');
    Route::get('/subscription', [AppPageController::class, 'subscription'])->name('subscription');
    Route::get('/devices', [AppPageController::class, 'devices'])->name('devices');
    Route::get('/settings', [AppPageController::class, 'settings'])->name('settings');
    Route::post('/settings', [AppPageController::class, 'saveSettings'])->name('settings.save');

    // Explicit legacy CodeIgniter screen aliases
    Route::get('/Dashboard/dashboard', [AppPageController::class, 'dashboard'])->name('legacy.dashboard');
    Route::get('/Sale/POS', [AppPageController::class, 'pos'])->name('legacy.pos');
    Route::get('/Sale/sales', [AppPageController::class, 'sales'])->name('legacy.sales');
    Route::get('/Kitchen/kitchens', [AppPageController::class, 'kitchen'])->name('legacy.kitchen');
    Route::get('/Bar/bars', [AppPageController::class, 'bar'])->name('legacy.bar');
    Route::get('/Waiter/waiters', [AppPageController::class, 'waiter'])->name('legacy.waiter');
    Route::get('/Setting/index', [AppPageController::class, 'settings'])->name('legacy.settings');
});
