<?php

namespace App\Http\Controllers\Web;

use App\Domain\Finance\Support\Money;
use App\Domain\Identity\Models\Company;
use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use App\Domain\Identity\Services\RbacService;
use App\Domain\Identity\Services\TenantContext;
use App\Domain\Reports\Services\ReportService;
use App\Domain\Settings\Services\TenantSettingsResolver;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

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
            'counterId' => $counter->id ?? null,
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
        /** @var ZoloUser $actor */
        $actor = $request->user();
        abort_unless($this->policy->accessModule($actor, 234, 'view') && $this->policy->accessModule($actor, 229, 'view'), 403);
        $companyId = $this->context->requireCompanyId();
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
        /** @var ZoloUser $actor */
        $actor = $request->user();
        abort_unless($this->policy->accessModule($actor, 129, 'view'), 403);
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();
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
            'canAdd' => $this->policy->accessModule($actor, 249, 'add'),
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
            $id = DB::table('tbl_customers')->insertGetId(array_merge($validated, [
                'user_id' => $actor->id,
                'company_id' => $companyId,
                'del_status' => 'Live',
                'default_discount' => '0',
            ]));
            $this->rbac->recordAudit($actor->id, 'Customer Created', "Customer ID {$id}", $this->context->requireOutletId());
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
            'canAdd' => $this->policy->accessModule($actor, 142, 'add'),
        ]);
    }

    public function storeExpense(Request $request): RedirectResponse|Response
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 142, 'add')) {
            return response()->view('auth.access-denied', ['message' => 'Expense create denied.'], 403);
        }

        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();
        $validated = $request->validate([
            'category_id' => ['required', 'integer', Rule::exists('tbl_expense_items', 'id')->where('company_id', $companyId)->where('del_status', 'Live')],
            'payment_id' => ['required', 'integer', Rule::exists('tbl_payment_methods', 'id')->where('company_id', $companyId)->where('del_status', 'Live')],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        DB::transaction(function () use ($validated, $actor, $outletId): void {
            $id = DB::table('tbl_expenses')->insertGetId([
                'date' => now()->format('Y-m-d'),
                'amount' => Money::normalize((string) $validated['amount']),
                'category_id' => (int) $validated['category_id'],
                'employee_id' => $actor->id,
                'note' => $validated['note'] ?? '',
                'user_id' => $actor->id,
                'outlet_id' => $outletId,
                'payment_id' => (int) $validated['payment_id'],
                'del_status' => 'Live',
            ]);
            $this->rbac->recordAudit($actor->id, 'Expense Recorded', "Expense ID {$id}", $outletId);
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
