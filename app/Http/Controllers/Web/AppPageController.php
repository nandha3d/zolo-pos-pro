<?php

namespace App\Http\Controllers\Web;

use App\Domain\Identity\Models\Company;
use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use App\Domain\Identity\Services\QrTokenService;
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
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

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
        private readonly QrTokenService $qrTokens,
    ) {}

    public function home(Request $request): JsonResponse|Response|View|InertiaResponse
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

    public function dashboard(Request $request): View|Response|InertiaResponse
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

        return Inertia::render('Dashboard/Index', [
            'recentSalesHeading' => 'Recent Sales',
            'siteName' => (string) ($settings['business_name'] ?? 'Zolo POS Pro'),
            'currency' => (string) ($settings['currency'] ?? '$'),
            'dailySummary' => $daily['summary'],
            'lowStockCount' => (int) ($alerts['summary']['count'] ?? 0),
            'topMenus' => array_slice($topMenus['rows'], 0, 8),
            'recentSales' => $recentSales->values()->all(),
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

        $waiters = DB::table('tbl_users')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->where('active_status', 'Active')
            ->orderBy('full_name')
            ->get(['id', 'full_name'])
            ->map(static fn (object $row): array => [
                'id' => (int) $row->id,
                'name' => (string) $row->full_name,
            ])
            ->all();

        $customers = DB::table('tbl_customers')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('name')
            ->limit(100)
            ->get(['id', 'name'])
            ->map(static fn (object $row): array => [
                'id' => (int) $row->id,
                'name' => (string) $row->name,
            ])
            ->all();

        return response()->view('pos.index', [
            'companyId' => $companyId,
            'outletId' => $outletId,
            'userId' => $user->id,
            'outletName' => (string) ($outlet->outlet_name ?? 'Main Outlet'),
            'counterName' => (string) ($counter->name ?? 'Counter 1'),
            'counterId' => $counter->id ?? null,
            'canApplyDiscount' => $canApplyDiscount,
            'categories' => $categories,
            'waiters' => $waiters,
            'customers' => $customers,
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

        $deliveryPartners = DB::table('tbl_delivery_partners')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('name')
            ->get(['id', 'name', 'description']);

        $plugins = DB::table('tbl_plugins')
            ->where('del_status', 'Live')
            ->orderBy('name')
            ->get(['id', 'name', 'active_status']);

        return response()->view('settings.index', [
            'siteName' => (string) ($whiteLabel['site_name'] ?? $resolved['business_name'] ?? 'Zolo POS Pro'),
            'currency' => (string) ($resolved['currency'] ?? '$'),
            'collectTax' => ! empty($resolved['collect_tax']) ? 'Yes' : 'No',
            'taxIsGst' => ! empty($resolved['tax_is_gst']) ? 'Yes' : 'No',
            'secondaryLanguage' => (string) ($resolved['invoice_secondary_language'] ?? 'none'),
            'zatcaStatus' => 'unknown',
            'zatcaEnvironment' => 'sandbox',
            'saveAction' => route('settings.save'),
            'deliveryPartners' => $deliveryPartners,
            'plugins' => $plugins,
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
            'currency' => ['nullable', 'string', 'max:50'],
            'collect_tax' => ['nullable', 'in:Yes,No'],
            'tax_is_gst' => ['nullable', 'in:Yes,No'],
        ]);

        /** @var Company $company */
        $company = Company::query()->live()->findOrFail((int) $this->context->companyId());
        $current = json_decode((string) ($company->white_label ?? '{}'), true) ?: [];
        $company->white_label = json_encode(array_merge($current, [
            'site_name' => $validated['site_name'],
            'invoice_secondary_language' => $validated['invoice_secondary_language'],
        ]), JSON_THROW_ON_ERROR);
        if (isset($validated['currency']) && $validated['currency'] !== '') {
            $company->currency = $validated['currency'];
        }
        if (isset($validated['collect_tax'])) {
            $company->collect_tax = $validated['collect_tax'];
        }
        if (isset($validated['tax_is_gst'])) {
            $company->tax_is_gst = $validated['tax_is_gst'];
        }
        $company->save();

        $this->rbac->recordAudit($actor->id, 'Settings Updated', 'Updated web settings.', $this->context->outletId());

        return redirect()->route('settings')->with('status', 'Settings updated successfully.');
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

    public function onlineOrder(Request $request): View
    {
        $rawToken = trim((string) $request->query('token', ''));
        $rawStorefront = strtolower(trim((string) $request->query('storefront', '')));

        $company = null;
        if ($rawToken !== '') {
            $qr = $this->qrTokens->resolve($rawToken, 'online_order')
                ?? $this->qrTokens->resolve($rawToken, 'self_order');
            abort_if($qr === null, 403, 'Invalid or expired online ordering token.');

            $company = DB::table('tbl_companies')
                ->where('id', (int) data_get($qr, 'company_id'))
                ->where('del_status', 'Live')
                ->first(['id', 'business_name', 'currency', 'sos_enable_online_order', 'lifecycle_status']);
            abort_if($company === null || ($company->lifecycle_status ?? 'active') !== 'active', 404);
        } elseif ($rawStorefront !== '') {
            $company = DB::table('tbl_companies')
                ->where('slug', $rawStorefront)
                ->where('del_status', 'Live')
                ->where('lifecycle_status', 'active')
                ->where('sos_enable_online_order', 'Yes')
                ->first(['id', 'business_name', 'currency']);
            abort_if($company === null, 404);
        }

        if ($company === null) {
            return view('online-order.index', [
                'siteName' => 'Online Order — Zolo POS Pro',
                'currency' => '$',
                'menus' => collect(),
            ]);
        }

        $companyId = (int) $company->id;
        $menus = DB::table('tbl_food_menus')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('name')
            ->limit(60)
            ->get(['id', 'code', 'name', 'sale_price', 'description']);

        return view('online-order.index', [
            'siteName' => 'Online Order — '.$company->business_name,
            'currency' => (string) ($company->currency ?? '$'),
            'menus' => $menus,
        ]);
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
