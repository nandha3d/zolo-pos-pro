<?php

namespace App\Http\Controllers\Web;

use App\Domain\Identity\Models\Company;
use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use App\Domain\Identity\Services\QrTokenService;
use App\Domain\Identity\Services\RbacService;
use App\Domain\Identity\Services\TenantContext;
use App\Domain\Reports\Services\DashboardAnalyticsService;
use App\Domain\Settings\Services\TenantSettingsResolver;
use App\Http\Controllers\Controller;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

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
        private readonly DashboardAnalyticsService $analytics,
        private readonly QrTokenService $qrTokens,
    ) {}

    public function home(Request $request): JsonResponse|Response|InertiaResponse|SymfonyResponse
    {
        if ($request->expectsJson() || ! $request->acceptsHtml()) {
            return response()->json([
                'service' => 'Zolo POS Pro',
                'version' => config('zolo.version'),
                'status' => 'ready',
            ]);
        }

        $user = $request->user();
        if ($user instanceof ZoloUser) {
            $sessionOutlet = $request->hasSession() ? $this->parsePositiveInt($request->session()->get('outlet_id')) : null;
            $requestedOutlet = $this->parsePositiveInt($request->query('outlet_id')) ?? $sessionOutlet;

            try {
                $this->context->resolveForUser($user, null, $requestedOutlet, 'session');
                $companyId = $this->context->requireCompanyId();
                $outletId = $this->context->requireOutletId();

                if ($request->hasSession()) {
                    $request->session()->put('outlet_id', $outletId);
                }

                $accessibleOutletIds = $this->accessibleOutletIds($user, $companyId);
                $outletInsights = $this->analytics->outletInsights($companyId, $outletId, $accessibleOutletIds);
                $settings = $this->settingsResolver->resolve($companyId, $outletId);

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
                    ->get(['s.id', 's.sale_no', 's.total_payable', 's.paid_amount', 's.sale_date', 's.total_items', 'c.name as customer_name'])
                    ->values()
                    ->all();

                return Inertia::render('Home/Index', [
                    'siteName' => (string) ($settings['business_name'] ?? 'Zolo POS Pro'),
                    'currency' => (string) ($settings['currency'] ?? '₹'),
                    'activeOutletId' => $outletId,
                    'outlets' => $outletInsights,
                    'recentSales' => $recentSales,
                    'canOpenPos' => $this->policy->accessModule($user, 73, 'pos_1'),
                    'canOpenDashboard' => $this->policy->accessModule($user, 1, 'view') || $this->policy->accessModule($user, 161, 'view'),
                    'canEditSettings' => $this->policy->accessModule($user, 31, 'update'),
                ])->toResponse($request);
            } catch (AuthorizationException $e) {
                return Inertia::render('Auth/AccessDenied', [
                    'message' => $e->getMessage(),
                ])->toResponse($request)->setStatusCode(403);
            } finally {
                $this->context->clear();
            }
        }

        return Inertia::render('Auth/Login', [
            'siteName' => 'Zolo POS Pro',
            'submitLabel' => 'Login to Continue',
        ]);
    }

    public function loginForm(Request $request): InertiaResponse|RedirectResponse
    {
        if ($request->user() instanceof ZoloUser) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('Auth/Login', [
            'siteName' => 'Zolo POS Pro',
            'submitLabel' => 'Login to Continue',
        ]);
    }

    public function forgotPasswordForm(): InertiaResponse
    {
        return Inertia::render('Auth/ForgotPassword', [
            'heading' => 'Reset Password',
        ]);
    }

    public function signupForm(): InertiaResponse
    {
        $plans = DB::table('saas_plans as p')
            ->join('saas_plan_versions as pv', 'pv.plan_id', '=', 'p.id')
            ->where('p.status', 'active')
            ->where('pv.state', 'published')
            ->orderBy('pv.price_minor')
            ->get(['p.id', 'p.code', 'p.name', 'pv.currency_code', 'pv.billing_interval', 'pv.price_minor', 'pv.trial_days'])
            ->values()
            ->all();

        return Inertia::render('Auth/Signup', [
            'heading' => 'Create Your Zolo POS Pro Workspace',
            'plans' => $plans,
        ]);
    }

    public function accessDenied(): SymfonyResponse
    {
        return Inertia::render('Auth/AccessDenied', [
            'heading' => 'Access Denied',
        ])->toResponse(request())->setStatusCode(403);
    }

    public function dashboard(Request $request): Response|InertiaResponse
    {
        /** @var ZoloUser $user */
        $user = $request->user();
        $companyId = $this->context->companyId();
        $outletId = $this->context->outletId();

        if ($companyId === null || $outletId === null || ! $this->rbac->canAccessOutlet($user, $outletId)) {
            return response()->view('auth.access-denied', ['message' => 'Outlet access denied.'], 403);
        }

        $accessibleOutletIds = $this->accessibleOutletIds($user, $companyId);
        $requestedOutlet = $this->parsePositiveInt($request->query('outlet_id'));
        if ($requestedOutlet !== null) {
            if (! in_array($requestedOutlet, $accessibleOutletIds, true) || ! $this->rbac->canAccessOutlet($user, $requestedOutlet)) {
                return response()->view('auth.access-denied', ['message' => 'Outlet access denied.'], 403);
            }
            $outletId = $requestedOutlet;
            if ($request->hasSession()) {
                $request->session()->put('outlet_id', $outletId);
            }
        }

        $startDate = is_string($request->query('start_date')) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->query('start_date')) === 1
            ? $request->query('start_date')
            : now()->startOfMonth()->format('Y-m-d');
        $endDate = is_string($request->query('end_date')) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->query('end_date')) === 1
            ? $request->query('end_date')
            : now()->endOfMonth()->format('Y-m-d');
        if ($startDate > $endDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }

        $rawGranularity = (string) $request->query('granularity', 'day');
        $granularity = in_array($rawGranularity, ['day', 'week', 'month'], true) ? $rawGranularity : 'day';

        $settings = $this->settingsResolver->resolve($companyId, $outletId);
        $payload = $this->analytics->buildDashboard(
            $user,
            $companyId,
            $outletId,
            $accessibleOutletIds,
            $startDate,
            $endDate,
            $granularity,
        );

        return Inertia::render('Dashboard/Index', array_merge($payload, [
            'recentSalesHeading' => 'Recent Sales',
            'siteName' => (string) ($settings['business_name'] ?? 'Zolo POS Pro'),
            'currency' => (string) ($settings['currency'] ?? '₹'),
        ]));
    }

    public function pos(Request $request): InertiaResponse|SymfonyResponse
    {
        /** @var ZoloUser $user */
        $user = $request->user();
        $companyId = $this->context->companyId();
        $outletId = $this->context->outletId();

        if ($companyId === null || $outletId === null || ! $this->rbac->canAccessOutlet($user, $outletId)) {
            return Inertia::render('Auth/AccessDenied', ['message' => 'Outlet access denied.'])
                ->toResponse($request)->setStatusCode(403);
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
            ->values()->all();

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
            ->values()->all();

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
            ->values()->all();

        $paymentMethods = DB::table('tbl_payment_methods')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('order_by')
            ->get(['id', 'name'])
            ->map(static fn (object $row): array => [
                'id' => (int) $row->id,
                'name' => (string) $row->name,
            ])
            ->values()->all();

        $denominations = DB::table('tbl_denominations')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderByDesc('amount')
            ->get(['id', 'amount', 'description'])
            ->values()->all();

        $deliveryPartners = DB::table('tbl_delivery_partners')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(static fn (object $row): array => [
                'id' => (int) $row->id,
                'name' => (string) $row->name,
            ])
            ->values()->all();

        $currency = (string) (DB::table('tbl_companies')->where('id', $companyId)->value('currency') ?? '₹');

        return Inertia::render('Pos/Index', [
            'heading' => 'Order Cart',
            'companyId' => $companyId,
            'outletId' => $outletId,
            'userId' => $user->id,
            'outletName' => (string) ($outlet->outlet_name ?? 'Main Outlet'),
            'counterName' => (string) ($counter->name ?? 'Counter 1'),
            'counterId' => $counter->id ?? null,
            'currency' => $currency,
            'canApplyDiscount' => $canApplyDiscount,
            'categories' => $categories,
            'waiters' => $waiters,
            'customers' => $customers,
            'paymentMethods' => $paymentMethods,
            'denominations' => $denominations,
            'deliveryPartners' => $deliveryPartners,
        ]);
    }

    public function kitchen(Request $request): InertiaResponse|SymfonyResponse
    {
        return $this->renderOutletInertia($request, 'Stations/Kitchen', [
            'stationName' => 'Kitchen Display',
        ]);
    }

    public function bar(Request $request): InertiaResponse|SymfonyResponse
    {
        return $this->renderOutletInertia($request, 'Stations/Bar', [
            'stationName' => 'Bar Display',
        ]);
    }

    public function waiter(Request $request): InertiaResponse|SymfonyResponse
    {
        /** @var ZoloUser $user */
        $user = $request->user();

        return $this->renderOutletInertia($request, 'Stations/Waiter', [
            'waiterName' => 'Waiter Panel — '.$user->full_name,
        ]);
    }

    public function sales(Request $request): InertiaResponse|SymfonyResponse
    {
        /** @var ZoloUser $user */
        $user = $request->user();
        $companyId = (int) $this->context->companyId();
        $outletId = (int) $this->context->outletId();

        if (! $this->rbac->canAccessOutlet($user, $outletId)) {
            return Inertia::render('Auth/AccessDenied', ['message' => 'Outlet access denied.'])
                ->toResponse($request)->setStatusCode(403);
        }

        $saleRecords = DB::table('tbl_sales as s')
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
            ->limit(150)
            ->get([
                's.id',
                's.sale_no',
                's.sale_date',
                's.order_type',
                's.order_status',
                's.total_payable',
                's.paid_amount',
                's.due_amount',
                'c.name as customer_name',
                'pm.name as payment_name',
            ]);

        $saleIds = $saleRecords->pluck('id')->all();
        $detailsBySale = [];
        if ($saleIds !== []) {
            $detailRows = DB::table('tbl_sales_details')
                ->whereIn('sales_id', $saleIds)
                ->where('del_status', 'Live')
                ->get(['id', 'sales_id', 'menu_name', 'qty', 'menu_unit_price', 'menu_price_with_discount']);

            foreach ($detailRows as $d) {
                $detailsBySale[(int) $d->sales_id][] = [
                    'sale_detail_id' => (int) $d->id,
                    'menu_name' => (string) $d->menu_name,
                    'qty' => (float) $d->qty,
                    'unit_price' => (float) $d->menu_unit_price,
                    'line_total' => (float) $d->menu_price_with_discount,
                ];
            }
        }

        $rows = $saleRecords->map(static fn (object $row): array => [
            'id' => (int) $row->id,
            'sale_no' => (string) $row->sale_no,
            'sale_date' => (string) $row->sale_date,
            'order_type' => (int) ($row->order_type ?? 1),
            'order_status' => (int) ($row->order_status ?? 3),
            'customer_name' => (string) ($row->customer_name ?? 'Walk-in'),
            'payment_method_display' => (string) ($row->payment_name ?? 'Cash'),
            'total_payable' => number_format((float) $row->total_payable, 2, '.', ''),
            'paid_amount' => number_format((float) ($row->paid_amount ?? 0), 2, '.', ''),
            'due_amount' => number_format((float) ($row->due_amount ?? 0), 2, '.', ''),
        ])->values()->all();

        $paymentOptions = DB::table('tbl_payment_methods')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('order_by')
            ->get(['id', 'name'])
            ->map(static fn (object $row): array => ['id' => (string) $row->id, 'name' => (string) $row->name])
            ->values()->all();

        return Inertia::render('Sales/Index', [
            'heading' => 'Sale List',
            'currency' => (string) (DB::table('tbl_companies')->where('id', $companyId)->value('currency') ?? '₹'),
            'sales' => $rows,
            'detailsBySale' => $detailsBySale,
            'paymentOptions' => $paymentOptions,
            'canRefund' => $this->policy->accessModule($user, 123, 'refund'),
            'canVoid' => $this->policy->accessModule($user, 123, 'delete'),
            'canViewInvoice' => $this->policy->accessModule($user, 123, 'view_invoice'),
        ]);
    }

    public function settings(Request $request): InertiaResponse|Response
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
            ->get(['id', 'name', 'description'])
            ->values()
            ->all();

        $plugins = DB::table('tbl_plugins')
            ->where('del_status', 'Live')
            ->orderBy('name')
            ->get(['id', 'name', 'active_status'])
            ->values()
            ->all();

        return Inertia::render('Settings/Index', [
            'heading' => 'System & ZATCA Settings',
            'siteName' => (string) ($whiteLabel['site_name'] ?? $resolved['business_name'] ?? 'Zolo POS Pro'),
            'currency' => (string) ($resolved['currency'] ?? '₹'),
            'collectTax' => ! empty($resolved['collect_tax']) ? 'Yes' : 'No',
            'taxIsGst' => ! empty($resolved['tax_is_gst']) ? 'Yes' : 'No',
            'secondaryLanguage' => (string) ($resolved['invoice_secondary_language'] ?? 'none'),
            'smsEnabled' => ! empty($whiteLabel['sms_enabled']),
            'whatsappEnabled' => ! empty($whiteLabel['whatsapp_enabled']),
            'smsSenderId' => (string) ($whiteLabel['sms_sender_id'] ?? ''),
            'zatcaStatus' => (string) ($whiteLabel['zatca_status'] ?? 'unknown'),
            'zatcaEnvironment' => (string) ($whiteLabel['zatca_environment'] ?? 'sandbox'),
            'deliveryPartners' => $deliveryPartners,
            'plugins' => $plugins,
            'canEdit' => $this->policy->accessModule($actor, 31, 'update'),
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
            'sms_enabled' => ['nullable', 'boolean'],
            'whatsapp_enabled' => ['nullable', 'boolean'],
            'sms_sender_id' => ['nullable', 'string', 'max:60'],
            'zatca_environment' => ['nullable', 'in:sandbox,simulation,production'],
        ]);

        /** @var Company $company */
        $company = Company::query()->live()->findOrFail((int) $this->context->companyId());
        $current = json_decode((string) ($company->white_label ?? '{}'), true) ?: [];
        $company->white_label = json_encode(array_merge($current, [
            'site_name' => $validated['site_name'],
            'invoice_secondary_language' => $validated['invoice_secondary_language'],
            'sms_enabled' => (bool) ($validated['sms_enabled'] ?? ($current['sms_enabled'] ?? false)),
            'whatsapp_enabled' => (bool) ($validated['whatsapp_enabled'] ?? ($current['whatsapp_enabled'] ?? false)),
            'sms_sender_id' => (string) ($validated['sms_sender_id'] ?? ($current['sms_sender_id'] ?? '')),
            'zatca_environment' => (string) ($validated['zatca_environment'] ?? ($current['zatca_environment'] ?? 'sandbox')),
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

    public function togglePlugin(Request $request, int $plugin): RedirectResponse|Response
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 31, 'update')) {
            return response()->view('auth.access-denied', ['message' => 'Plugin update denied.'], 403);
        }

        $companyId = $this->context->requireCompanyId();
        $nextActive = $this->settingsResolver->togglePlugin($companyId, $plugin);
        $this->rbac->recordAudit($actor->id, 'Plugin Toggled', "Plugin #{$plugin} -> ".($nextActive ? 'Active' : 'Inactive'), $this->context->outletId());

        return redirect()->route('settings')->with('status', 'Plugin status updated.');
    }

    public function subscriptionLocked(): InertiaResponse
    {
        return Inertia::render('Auth/SubscriptionLocked', [
            'heading' => 'Subscription Renewal Required',
        ]);
    }

    public function subscription(Request $request): InertiaResponse|Response
    {
        /** @var ZoloUser $user */
        $user = $request->user();
        $outletId = $this->context->outletId();
        if ($outletId === null || ! $this->rbac->canAccessOutlet($user, $outletId)) {
            return response()->view('auth.access-denied', ['message' => 'Outlet access denied.'], 403);
        }

        return Inertia::render('Settings/Subscription', [
            'heading' => 'Subscription & Billing',
        ]);
    }

    public function devices(Request $request): InertiaResponse|Response
    {
        /** @var ZoloUser $user */
        $user = $request->user();
        $outletId = $this->context->outletId();
        if ($outletId === null || ! $this->rbac->canAccessOutlet($user, $outletId)) {
            return response()->view('auth.access-denied', ['message' => 'Outlet access denied.'], 403);
        }

        return Inertia::render('Settings/Devices', [
            'heading' => 'POS Devices & Offline Leases',
        ]);
    }

    public function onlineOrder(Request $request): InertiaResponse
    {
        $rawToken = trim((string) $request->query('token', ''));
        $rawStorefront = strtolower(trim((string) $request->query('storefront', '')));

        $company = null;
        $tokenOutletId = null;
        $tokenTableId = null;
        if ($rawToken !== '') {
            $qr = $this->qrTokens->resolve($rawToken, 'online_order')
                ?? $this->qrTokens->resolve($rawToken, 'self_order');
            abort_if($qr === null, 403, 'Invalid or expired online ordering token.');

            $tokenOutletId = data_get($qr, 'outlet_id') !== null ? (int) data_get($qr, 'outlet_id') : null;
            $tokenTableId = data_get($qr, 'table_id') !== null ? (int) data_get($qr, 'table_id') : null;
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
            return Inertia::render('Public/OnlineOrder', [
                'siteName' => 'Online Order — Zolo POS Pro',
                'currency' => '₹',
                'menus' => [],
                'categories' => [],
                'token' => '',
                'tableId' => null,
                'emptyMessage' => 'No published menu items are available for this storefront yet.',
            ]);
        }

        $companyId = (int) $company->id;
        $menus = DB::table('tbl_food_menus')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('name')
            ->limit(120)
            ->get(['id', 'code', 'name', 'category_id', 'sale_price', 'description'])
            ->values()->all();

        $categories = DB::table('tbl_food_menu_categories')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('order_by')
            ->get(['id', 'category_name'])
            ->values()->all();

        return Inertia::render('Public/OnlineOrder', [
            'siteName' => 'Online Order — '.$company->business_name,
            'currency' => (string) ($company->currency ?? '₹'),
            'menus' => $menus,
            'categories' => $categories,
            'token' => $rawToken,
            'outletId' => $tokenOutletId,
            'tableId' => $tokenTableId,
        ]);
    }

    public function customerDisplay(): InertiaResponse
    {
        return Inertia::render('Pos/CustomerDisplay', [
            'heading' => 'Order Summary',
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function renderOutletInertia(Request $request, string $component, array $data = []): InertiaResponse|SymfonyResponse
    {
        /** @var ZoloUser $user */
        $user = $request->user();
        $outletId = $this->context->outletId();
        if ($outletId === null || ! $this->rbac->canAccessOutlet($user, $outletId)) {
            return Inertia::render('Auth/AccessDenied', ['message' => 'Outlet access denied.'])
                ->toResponse($request)->setStatusCode(403);
        }

        return Inertia::render($component, $data);
    }

    /**
     * @return list<int>
     */
    private function accessibleOutletIds(ZoloUser $actor, int $companyId): array
    {
        return DB::table('tenant_membership_outlets as tmo')
            ->join('tenant_memberships as tm', function ($join): void {
                $join->on('tm.id', '=', 'tmo.membership_id')
                    ->on('tm.company_id', '=', 'tmo.company_id');
            })
            ->where('tm.company_id', $companyId)
            ->where('tm.user_id', $actor->id)
            ->where('tm.state', 'active')
            ->whereNull('tm.revoked_at')
            ->pluck('tmo.outlet_id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    private function parsePositiveInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (is_string($value) && preg_match('/^[1-9][0-9]*$/', trim($value)) === 1) {
            return (int) trim($value);
        }

        return null;
    }
}
