<?php

namespace App\Http\Controllers\Web;

use App\Domain\Identity\Models\Company;
use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use App\Domain\Identity\Services\RbacService;
use App\Domain\Identity\Services\TenantContext;
use App\Domain\Inventory\Services\InventoryStockService;
use App\Domain\Reports\Services\ReportService;
use App\Domain\Settings\Services\TenantSettingsResolver;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * Renders authenticated tenant POS, KDS, admin, and public web views.
 */
final class AppPageController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly RbacService $rbac,
        private readonly TenantResourcePolicy $policy,
        private readonly TenantSettingsResolver $settingsResolver,
        private readonly ReportService $reports,
    ) {}

    public function home(Request $request): JsonResponse|Response|View
    {
        if ($request->expectsJson() || ! $request->acceptsHtml()) {
            return response()->json([
                'service' => 'Zolo POS Pro',
                'version' => config('zolo.version'),
                'status' => 'ready',
            ]);
        }

        if ($request->user() instanceof ZoloUser) {
            return $this->dashboard($request);
        }

        return response()->view('auth.login');
    }

    public function loginForm(Request $request): View|RedirectResponse
    {
        if ($request->user() instanceof ZoloUser) {
            return redirect()->route('dashboard');
        }

        return view('auth.login');
    }

    public function forgotPasswordForm(): View
    {
        return view('auth.forgot-password');
    }

    public function signupForm(): View
    {
        $plans = DB::table('saas_plans as p')
            ->join('saas_plan_versions as pv', 'pv.plan_id', '=', 'p.id')
            ->where('p.status', 'active')
            ->where('pv.state', 'published')
            ->orderBy('pv.price_minor')
            ->get(['p.id', 'p.code', 'p.name', 'pv.currency_code', 'pv.billing_interval', 'pv.price_minor', 'pv.trial_days']);

        return view('auth.signup', ['plans' => $plans]);
    }

    public function accessDenied(): View|Response
    {
        return response()->view('auth.access-denied', [], 403);
    }

    public function dashboard(Request $request): View|Response
    {
        /** @var ZoloUser $user */
        $user = $request->user();
        $companyId = $this->context->companyId();
        $outletId = $this->context->outletId();

        if ($companyId === null || $outletId === null || ! $this->rbac->canAccessOutlet($user, $outletId)) {
            return response()->view('auth.access-denied', ['message' => 'Outlet access denied.'], 403);
        }

        $today = now()->format('Y-m-d');
        $daily = $this->reports->generate('daily-summary', $companyId, $outletId, ['date' => $today]);
        $alerts = $this->reports->generate('inventory-alert', $companyId, $outletId);
        $topMenus = $this->reports->generate('food-menu-sales', $companyId, $outletId, [
            'start_date' => now()->startOfMonth()->format('Y-m-d'),
            'end_date' => $today,
        ]);

        $recentSales = DB::table('tbl_sales as s')
            ->leftJoin('tbl_customers as c', function ($join) use ($companyId): void {
                $join->on('c.id', '=', 's.customer_id')
                    ->where('c.company_id', '=', $companyId);
            })
            ->where('s.company_id', $companyId)
            ->where('s.outlet_id', $outletId)
            ->where('s.del_status', 'Live')
            ->orderByDesc('s.id')
            ->limit(10)
            ->get(['s.id', 's.sale_no', 's.total_payable', 's.paid_amount', 's.sale_date', 's.total_items', 'c.name as customer_name']);

        $settings = $this->settingsResolver->resolve($companyId, $outletId);

        return response()->view('dashboard.index', [
            'siteName' => (string) ($settings['business_name'] ?? 'Zolo POS Pro'),
            'currency' => (string) ($settings['currency'] ?? '$'),
            'dailySummary' => $daily['summary'],
            'lowStockCount' => (int) ($alerts['summary']['count'] ?? 0),
            'topMenus' => array_slice($topMenus['rows'], 0, 8),
            'recentSales' => $recentSales,
        ]);
    }

    public function pos(Request $request): View|Response
    {
        /** @var ZoloUser $user */
        $user = $request->user();
        $companyId = $this->context->companyId();
        $outletId = $this->context->outletId();

        if ($companyId === null || $outletId === null || ! $this->rbac->canAccessOutlet($user, $outletId)) {
            return response()->view('auth.access-denied', ['message' => 'Outlet access denied.'], 403);
        }

        $outlet = DB::table('tbl_outlets')
            ->where('id', $outletId)
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->first();

        $counter = DB::table('tbl_counters')
            ->where('company_id', $companyId)
            ->where('outlet_id', (string) $outletId)
            ->where('del_status', 'Live')
            ->orderBy('id')
            ->first();

        $categories = DB::table('tbl_food_menu_categories')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('order_by')
            ->get(['id', 'category_name'])
            ->map(static fn (object $row): array => [
                'id' => (int) $row->id,
                'name' => (string) $row->category_name,
            ])
            ->all();

        $canApplyDiscount = $this->rbac->hasPermission($user, 73, 'discount') || $user->isAdmin();

        return response()->view('pos.index', [
            'companyId' => $companyId,
            'outletId' => $outletId,
            'userId' => $user->id,
            'outletName' => (string) ($outlet->outlet_name ?? 'Main Outlet'),
            'counterName' => (string) ($counter->name ?? 'Counter 1'),
            'canApplyDiscount' => $canApplyDiscount,
            'categories' => $categories,
        ]);
    }

    public function kitchen(Request $request): View|Response
    {
        return $this->renderOutletView($request, 'kitchen.panel', [
            'stationName' => 'Kitchen Display',
        ]);
    }

    public function bar(Request $request): View|Response
    {
        return $this->renderOutletView($request, 'bar.panel', [
            'stationName' => 'Bar Display',
        ]);
    }

    public function waiter(Request $request): View|Response
    {
        /** @var ZoloUser $user */
        $user = $request->user();

        return $this->renderOutletView($request, 'waiter.panel', [
            'waiterName' => 'Waiter Panel — '.$user->full_name,
        ]);
    }

    public function tables(Request $request): View|Response
    {
        $companyId = (int) $this->context->companyId();
        $outletId = (int) $this->context->outletId();

        $tables = DB::table('tbl_tables')
            ->where('company_id', $companyId)
            ->where('outlet_id', $outletId)
            ->where('del_status', 'Live')
            ->orderBy('id')
            ->get(['id', 'name', 'sit_capacity', 'position']);

        return $this->renderOutletView($request, 'tables.designer', [
            'tables' => $tables,
        ]);
    }

    public function sales(Request $request): View|Response
    {
        /** @var ZoloUser $user */
        $user = $request->user();
        $companyId = (int) $this->context->companyId();
        $outletId = (int) $this->context->outletId();

        if (! $this->rbac->canAccessOutlet($user, $outletId)) {
            return response()->view('auth.access-denied', ['message' => 'Outlet access denied.'], 403);
        }

        $rows = DB::table('tbl_sales as s')
            ->leftJoin('tbl_customers as c', function ($join) use ($companyId): void {
                $join->on('c.id', '=', 's.customer_id')
                    ->where('c.company_id', '=', $companyId);
            })
            ->leftJoin('tbl_payment_methods as pm', function ($join) use ($companyId): void {
                $join->on('pm.id', '=', 's.payment_method_id')
                    ->where('pm.company_id', '=', $companyId);
            })
            ->where('s.company_id', $companyId)
            ->where('s.outlet_id', $outletId)
            ->where('s.del_status', 'Live')
            ->orderByDesc('s.id')
            ->limit(100)
            ->get([
                's.id',
                's.sale_no',
                's.sale_date',
                's.total_payable',
                'c.name as customer_name',
                'pm.name as payment_name',
            ])
            ->map(static fn (object $row): array => [
                'id' => (int) $row->id,
                'sale_no' => (string) $row->sale_no,
                'sale_date' => (string) $row->sale_date,
                'customer_name' => (string) ($row->customer_name ?? 'Walk-in'),
                'payment_method_display' => (string) ($row->payment_name ?? 'Cash'),
                'total_payable' => number_format((float) $row->total_payable, 2, '.', ''),
                'refund_url' => '#sale-'.$row->id,
            ])
            ->all();

        return response()->view('sales.index', [
            'sales' => $rows,
        ]);
    }

    public function settings(Request $request): View|Response
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 31, 'view')) {
            return response()->view('auth.access-denied', ['message' => 'Settings access denied.'], 403);
        }

        $companyId = (int) $this->context->companyId();
        $resolved = $this->settingsResolver->resolve($companyId, $this->context->outletId());
        $rawWhiteLabel = $resolved['white_label'] ?? [];
        $whiteLabel = is_array($rawWhiteLabel)
            ? $rawWhiteLabel
            : (json_decode((string) $rawWhiteLabel, true) ?: []);

        return response()->view('settings.index', [
            'siteName' => (string) ($whiteLabel['site_name'] ?? $resolved['business_name'] ?? 'Zolo POS Pro'),
            'secondaryLanguage' => (string) ($resolved['invoice_secondary_language'] ?? 'none'),
            'zatcaStatus' => 'unknown',
            'zatcaEnvironment' => 'sandbox',
            'saveAction' => route('settings.save'),
        ]);
    }

    public function saveSettings(Request $request): RedirectResponse|Response
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 31, 'update')) {
            return response()->view('auth.access-denied', ['message' => 'Settings update denied.'], 403);
        }

        $validated = $request->validate([
            'site_name' => ['required', 'string', 'max:200'],
            'invoice_secondary_language' => ['required', 'in:none,arabic,french,spanish'],
        ]);

        /** @var Company $company */
        $company = Company::query()->live()->findOrFail((int) $this->context->companyId());
        $current = json_decode((string) ($company->white_label ?? '{}'), true) ?: [];
        $company->white_label = json_encode(array_merge($current, [
            'site_name' => $validated['site_name'],
            'invoice_secondary_language' => $validated['invoice_secondary_language'],
        ]), JSON_THROW_ON_ERROR);
        $company->save();

        $this->rbac->recordAudit($actor->id, 'Settings Updated', 'Updated web settings.', $this->context->outletId());

        return redirect()->route('settings')->with('status', 'Settings updated successfully.');
    }

    public function catalog(Request $request): View|Response
    {
        $companyId = (int) $this->context->companyId();
        $categories = DB::table('tbl_food_menu_categories')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('order_by')
            ->get(['id', 'category_name']);

        $menus = DB::table('tbl_food_menus')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('name')
            ->limit(100)
            ->get(['id', 'code', 'name', 'sale_price', 'category_id']);

        return $this->renderOutletView($request, 'catalog.index', [
            'categories' => $categories,
            'menus' => $menus,
        ]);
    }

    public function inventory(Request $request): View|Response
    {
        $companyId = (int) $this->context->companyId();
        $outletId = (int) $this->context->outletId();
        $alerts = $this->reports->generate('inventory-alert', $companyId, $outletId);
        $ingredients = DB::table('tbl_ingredients')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('name')
            ->limit(100)
            ->get(['id', 'code', 'name', 'purchase_price', 'alert_quantity']);

        return $this->renderOutletView($request, 'inventory.index', [
            'ingredients' => $ingredients,
            'alerts' => $alerts['rows'],
        ]);
    }

    public function reports(Request $request, ?string $reportKey = null): View|Response
    {
        $companyId = (int) $this->context->companyId();
        $outletId = (int) $this->context->outletId();
        $today = now()->format('Y-m-d');
        $startDate = (string) ($request->query('start_date') ?? now()->startOfMonth()->format('Y-m-d'));
        $endDate = (string) ($request->query('end_date') ?? $today);
        $selectedKey = (string) ($reportKey ?? $request->query('report_key') ?? 'daily-summary');

        $reportOptions = [
            'daily-summary' => 'Daily Summary',
            'z-report' => 'Z-Report',
            'register' => 'Register Report',
            'today' => 'Today Report',
            'inventory' => 'Inventory Stock Report',
            'inventory-alert' => 'Low Stock Alerts',
            'inventory-food-menu' => 'Inventory Food Menu',
            'sales-by-month' => 'Sales by Month',
            'sales-by-date' => 'Sales by Date',
            'detailed-sale' => 'Detailed Sale Report',
            'food-menu-sales' => 'Food Menu Sales',
            'food-menu-sales-by-category' => 'Menu Sales by Category',
            'food-menu-sale-details-by-category' => 'Menu Sale Details by Category',
            'product-analysis' => 'Product Analysis',
            'vat' => 'VAT / Tax Report',
            'tips' => 'Tips Report',
            'profit-loss' => 'Profit & Loss',
            'consumption' => 'Ingredient Consumption',
            'service-delivery-charge' => 'Service & Delivery Charge',
            'purchase-by-month' => 'Purchase by Month',
            'purchase-by-date' => 'Purchase by Date',
            'purchase-by-ingredient' => 'Purchase by Ingredient',
            'detailed-purchase' => 'Detailed Purchase',
            'waste' => 'Waste Report',
            'expense' => 'Expense Report',
            'kitchen-performance' => 'Kitchen Performance',
            'supplier-ledger' => 'Supplier Ledger',
            'supplier-due' => 'Supplier Due',
            'customer-ledger' => 'Customer Ledger',
            'customer-due' => 'Customer Due',
            'loyalty-available' => 'Loyalty Available',
            'loyalty-usage' => 'Loyalty Usage',
            'attendance' => 'Attendance Report',
            'audit-log' => 'Audit Log',
            'transfer' => 'Transfer Report',
            'production' => 'Production Report',
        ];

        if (! array_key_exists($selectedKey, $reportOptions)) {
            $selectedKey = 'daily-summary';
        }

        $daily = $this->reports->generate('daily-summary', $companyId, $outletId, ['date' => $endDate]);
        $activeReport = $this->reports->generate($selectedKey, $companyId, $outletId, [
            'date' => $endDate,
            'start_date' => $startDate,
            'end_date' => $endDate,
        ]);

        return $this->renderOutletView($request, 'reports.index', [
            'date' => $endDate,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'daily' => $daily['summary'],
            'reportKey' => $selectedKey,
            'reportOptions' => $reportOptions,
            'activeReport' => $activeReport,
        ]);
    }

    public function suppliers(Request $request): View|Response
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 244, 'view')) {
            return response()->view('auth.access-denied', ['message' => 'Suppliers access denied.'], 403);
        }

        $companyId = (int) $this->context->companyId();
        $suppliers = DB::table('tbl_suppliers')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderByDesc('id')
            ->get(['id', 'name', 'contact_person', 'phone', 'email', 'address']);

        return $this->renderOutletView($request, 'suppliers.index', [
            'suppliers' => $suppliers,
        ]);
    }

    public function storeSupplier(Request $request): RedirectResponse|Response
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 244, 'add')) {
            return response()->view('auth.access-denied', ['message' => 'Suppliers create denied.'], 403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'contact_person' => ['nullable', 'string', 'max:50'],
            'phone' => ['required', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:100'],
            'address' => ['nullable', 'string', 'max:300'],
        ]);

        $companyId = (int) $this->context->companyId();
        DB::transaction(function () use ($validated, $actor, $companyId): void {
            DB::table('tbl_suppliers')->insert([
                'name' => $validated['name'],
                'contact_person' => $validated['contact_person'] ?? '',
                'phone' => $validated['phone'],
                'email' => $validated['email'] ?? '',
                'address' => $validated['address'] ?? '',
                'description' => '',
                'user_id' => $actor->id,
                'company_id' => $companyId,
                'del_status' => 'Live',
            ]);
            $this->rbac->recordAudit($actor->id, 'Supplier Created', 'Added supplier '.$validated['name'], $this->context->outletId());
        });

        return redirect()->route('suppliers.index')->with('status', 'Supplier saved successfully.');
    }

    public function purchases(Request $request): View|Response
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 106, 'view')) {
            return response()->view('auth.access-denied', ['message' => 'Purchases access denied.'], 403);
        }

        $companyId = (int) $this->context->companyId();
        $outletId = (int) $this->context->outletId();

        $purchases = DB::table('tbl_purchase as p')
            ->leftJoin('tbl_suppliers as s', function ($join) use ($companyId): void {
                $join->on('s.id', '=', 'p.supplier_id')
                    ->where('s.company_id', '=', $companyId);
            })
            ->where('p.outlet_id', $outletId)
            ->where('p.del_status', 'Live')
            ->orderByDesc('p.id')
            ->limit(100)
            ->get(['p.id', 'p.reference_no', 'p.date', 'p.grand_total', 'p.paid', 'p.due', 's.name as supplier_name']);

        $suppliers = DB::table('tbl_suppliers')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();

        $ingredients = DB::table('tbl_ingredients')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();

        return $this->renderOutletView($request, 'purchases.index', [
            'purchases' => $purchases,
            'suppliers' => $suppliers,
            'ingredients' => $ingredients,
        ]);
    }

    public function storePurchase(Request $request, InventoryStockService $stock): RedirectResponse|Response
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 106, 'add')) {
            return response()->view('auth.access-denied', ['message' => 'Purchase create denied.'], 403);
        }

        $validated = $request->validate([
            'supplier_id' => ['required', 'integer'],
            'ingredient_id' => ['required', 'integer'],
            'quantity_amount' => ['required', 'numeric', 'min:0.001'],
            'unit_price' => ['required', 'numeric', 'min:0'],
            'paid' => ['nullable', 'numeric', 'min:0'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        $stock->createPurchase(
            (int) $this->context->companyId(),
            (int) $this->context->outletId(),
            $actor->id,
            [
                'supplier_id' => (int) $validated['supplier_id'],
                'paid' => (float) ($validated['paid'] ?? 0),
                'note' => $validated['note'] ?? '',
                'items' => [[
                    'ingredient_id' => (int) $validated['ingredient_id'],
                    'unit_price' => (float) $validated['unit_price'],
                    'quantity_amount' => (float) $validated['quantity_amount'],
                ]],
            ]
        );

        return redirect()->route('purchases.index')->with('status', 'Purchase recorded successfully.');
    }

    public function customers(Request $request): View|Response
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 249, 'view')) {
            return response()->view('auth.access-denied', ['message' => 'Customers access denied.'], 403);
        }

        $companyId = (int) $this->context->companyId();
        $customers = DB::table('tbl_customers')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderByDesc('id')
            ->limit(150)
            ->get(['id', 'name', 'phone', 'email', 'address', 'default_discount']);

        return $this->renderOutletView($request, 'customers.index', [
            'customers' => $customers,
        ]);
    }

    public function storeCustomer(Request $request): RedirectResponse|Response
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 249, 'add')) {
            return response()->view('auth.access-denied', ['message' => 'Customer create denied.'], 403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'phone' => ['required', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:100'],
            'address' => ['nullable', 'string', 'max:300'],
        ]);

        $companyId = (int) $this->context->companyId();
        DB::transaction(function () use ($validated, $actor, $companyId): void {
            DB::table('tbl_customers')->insert(array_merge($validated, [
                'user_id' => $actor->id,
                'company_id' => $companyId,
                'del_status' => 'Live',
                'default_discount' => '0',
            ]));
            $this->rbac->recordAudit($actor->id, 'Customer Created', 'Added customer '.$validated['name'], $this->context->outletId());
        });

        return redirect()->route('customers.index')->with('status', 'Customer saved successfully.');
    }

    public function expenses(Request $request): View|Response
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 142, 'view')) {
            return response()->view('auth.access-denied', ['message' => 'Expenses access denied.'], 403);
        }

        $companyId = (int) $this->context->companyId();
        $outletId = (int) $this->context->outletId();

        $expenses = DB::table('tbl_expenses as e')
            ->leftJoin('tbl_expense_items as ei', function ($join) use ($companyId): void {
                $join->on('ei.id', '=', 'e.category_id')
                    ->where('ei.company_id', '=', $companyId);
            })
            ->where('e.outlet_id', $outletId)
            ->where('e.del_status', 'Live')
            ->orderByDesc('e.id')
            ->limit(100)
            ->get(['e.id', 'e.date', 'e.amount', 'e.note', 'ei.name as category_name']);

        $categories = DB::table('tbl_expense_items')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();

        $paymentMethods = DB::table('tbl_payment_methods')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('order_by')
            ->pluck('name', 'id')
            ->all();

        return $this->renderOutletView($request, 'expenses.index', [
            'expenses' => $expenses,
            'categories' => $categories,
            'paymentMethods' => $paymentMethods,
        ]);
    }

    public function storeExpense(Request $request): RedirectResponse|Response
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 142, 'add')) {
            return response()->view('auth.access-denied', ['message' => 'Expense create denied.'], 403);
        }

        $validated = $request->validate([
            'category_id' => ['required', 'integer'],
            'payment_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        DB::transaction(function () use ($validated, $actor): void {
            DB::table('tbl_expenses')->insert([
                'date' => now()->format('Y-m-d'),
                'amount' => (float) $validated['amount'],
                'category_id' => (int) $validated['category_id'],
                'employee_id' => $actor->id,
                'note' => $validated['note'] ?? '',
                'user_id' => $actor->id,
                'outlet_id' => (int) $this->context->outletId(),
                'payment_id' => (int) $validated['payment_id'],
                'del_status' => 'Live',
            ]);
            $this->rbac->recordAudit($actor->id, 'Expense Recorded', 'Recorded expense amount '.$validated['amount'], $this->context->outletId());
        });

        return redirect()->route('expenses.index')->with('status', 'Expense recorded successfully.');
    }

    public function outlets(Request $request): View|Response
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 67, 'view')) {
            return response()->view('auth.access-denied', ['message' => 'Outlets access denied.'], 403);
        }

        $companyId = (int) $this->context->companyId();
        $outlets = DB::table('tbl_outlets')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('id')
            ->get(['id', 'outlet_name', 'outlet_code', 'phone', 'active_status']);

        return response()->view('outlets.index', [
            'outlets' => $outlets,
        ]);
    }

    public function users(Request $request): View|Response
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 291, 'view')) {
            return response()->view('auth.access-denied', ['message' => 'Users access denied.'], 403);
        }

        $companyId = (int) $this->context->companyId();
        $users = DB::table('tbl_users')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('id')
            ->get(['id', 'full_name', 'email_address', 'designation', 'role', 'active_status']);

        return response()->view('users.index', [
            'users' => $users,
        ]);
    }

    public function register(Request $request): View|Response
    {
        $companyId = (int) $this->context->companyId();
        $outletId = (int) $this->context->outletId();

        $activeRegister = DB::table('tbl_register')
            ->where('company_id', $companyId)
            ->where('outlet_id', $outletId)
            ->where('register_status', 1)
            ->orderByDesc('id')
            ->first();

        return $this->renderOutletView($request, 'register.index', [
            'activeRegister' => $activeRegister,
        ]);
    }

    public function subscriptionLocked(): View
    {
        return view('subscription.locked');
    }

    public function subscription(Request $request): View|Response
    {
        return $this->renderOutletView($request, 'subscription.index');
    }

    public function devices(Request $request): View|Response
    {
        return $this->renderOutletView($request, 'devices.index');
    }

    public function onlineOrder(): View
    {
        return view('online-order.index');
    }

    public function customerDisplay(): View
    {
        return view('pos.customer-display');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function renderOutletView(Request $request, string $view, array $data = []): View|Response
    {
        /** @var ZoloUser $user */
        $user = $request->user();
        $outletId = $this->context->outletId();
        if ($outletId === null || ! $this->rbac->canAccessOutlet($user, $outletId)) {
            return response()->view('auth.access-denied', ['message' => 'Outlet access denied.'], 403);
        }

        return response()->view($view, $data);
    }
}
