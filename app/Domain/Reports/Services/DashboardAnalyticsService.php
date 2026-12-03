<?php

namespace App\Domain\Reports\Services;

use App\Domain\Finance\Support\Money;
use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Provides tenant- and outlet-scoped Home hub outlet insights and full
 * multi-panel Dashboard analytics backed by authoritative operational tables.
 */
final class DashboardAnalyticsService
{
    public function __construct(
        private readonly ReportService $reports,
        private readonly TenantResourcePolicy $policy,
    ) {}

    /**
     * @param  list<int>  $accessibleOutletIds
     * @return list<array<string, mixed>>
     */
    public function outletInsights(int $companyId, int $activeOutletId, array $accessibleOutletIds): array
    {
        if ($accessibleOutletIds === []) {
            return [];
        }

        $today = now()->format('Y-m-d');

        $outlets = DB::table('tbl_outlets')
            ->where('company_id', $companyId)
            ->whereIn('id', $accessibleOutletIds)
            ->where('del_status', 'Live')
            ->orderBy('id')
            ->get(['id', 'outlet_name', 'outlet_code', 'phone', 'address', 'active_status']);

        $salesToday = DB::table('tbl_sales')
            ->where('company_id', $companyId)
            ->whereIn('outlet_id', $accessibleOutletIds)
            ->where('del_status', 'Live')
            ->where('sale_date', $today)
            ->groupBy('outlet_id')
            ->selectRaw('outlet_id, COUNT(*) AS orders_count, COALESCE(SUM(total_payable), 0) AS total_sales')
            ->get()
            ->keyBy('outlet_id');

        $runningByOutlet = DB::table('tbl_kitchen_sales')
            ->where('company_id', $companyId)
            ->whereIn('outlet_id', $accessibleOutletIds)
            ->where('del_status', 'Live')
            ->whereIn('order_status', [1, 2])
            ->groupBy('outlet_id')
            ->selectRaw('outlet_id, COUNT(*) AS running_count')
            ->pluck('running_count', 'outlet_id');

        $tablesByOutlet = DB::table('tbl_tables')
            ->where('company_id', $companyId)
            ->whereIn('outlet_id', $accessibleOutletIds)
            ->where('del_status', 'Live')
            ->groupBy('outlet_id')
            ->selectRaw('outlet_id, COUNT(*) AS table_count')
            ->pluck('table_count', 'outlet_id');

        $openRegisters = DB::table('tbl_register')
            ->where('company_id', $companyId)
            ->whereIn('outlet_id', $accessibleOutletIds)
            ->where('register_status', 1)
            ->pluck('outlet_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $out = [];
        foreach ($outlets as $o) {
            $oid = (int) $o->id;
            $stat = $salesToday->get($oid);
            $lowAlerts = $this->reports->generate('inventory-alert', $companyId, $oid);

            $out[] = [
                'id' => $oid,
                'outlet_name' => (string) $o->outlet_name,
                'outlet_code' => (string) ($o->outlet_code ?? "OUT-{$oid}"),
                'phone' => (string) ($o->phone ?? ''),
                'address' => (string) ($o->address ?? ''),
                'active_status' => (string) ($o->active_status ?? 'active'),
                'is_selected' => $oid === $activeOutletId,
                'today_sales' => Money::normalize((string) ($stat->total_sales ?? '0'), 2),
                'today_orders' => (int) ($stat->orders_count ?? 0),
                'running_orders' => (int) ($runningByOutlet[$oid] ?? 0),
                'table_count' => (int) ($tablesByOutlet[$oid] ?? 0),
                'low_stock_count' => (int) ($lowAlerts['summary']['count'] ?? 0),
                'register_open' => in_array($oid, $openRegisters, true),
            ];
        }

        return $out;
    }

    /**
     * @param  list<int>  $accessibleOutletIds
     * @return array<string, mixed>
     */
    public function buildDashboard(
        ZoloUser $actor,
        int $companyId,
        int $outletId,
        array $accessibleOutletIds,
        string $startDate,
        string $endDate,
        string $granularity = 'day',
    ): array {
        $today = now()->format('Y-m-d');
        $daily = $this->reports->generate('daily-summary', $companyId, $outletId, ['date' => $today]);
        $profitLoss = $this->reports->generate('profit-loss', $companyId, $outletId, [
            'start_date' => $startDate,
            'end_date' => $endDate,
        ]);
        $alerts = $this->reports->generate('inventory-alert', $companyId, $outletId);
        $topMenusReport = $this->reports->generate('food-menu-sales', $companyId, $outletId, [
            'start_date' => $startDate,
            'end_date' => $endDate,
        ]);

        $salesRange = DB::table('tbl_sales')
            ->where('company_id', $companyId)
            ->where('outlet_id', $outletId)
            ->where('del_status', 'Live')
            ->whereBetween('sale_date', [$startDate, $endDate])
            ->selectRaw('COUNT(*) AS tx_count, COUNT(DISTINCT customer_id) AS customer_count, COALESCE(SUM(total_payable), 0) AS revenue')
            ->first();

        $txCount = (int) ($salesRange->tx_count ?? 0);
        $revenue = Money::normalize((string) ($salesRange->revenue ?? '0'), 2);
        $avgReceipt = $txCount > 0 ? Money::div($revenue, (string) $txCount, 2) : '0.00';

        // Order type breakdown: 1=Dine In, 2=Take Away, 3=Delivery
        $byOrderType = DB::table('tbl_sales')
            ->where('company_id', $companyId)
            ->where('outlet_id', $outletId)
            ->where('del_status', 'Live')
            ->whereBetween('sale_date', [$startDate, $endDate])
            ->groupBy('order_type')
            ->selectRaw('order_type, COUNT(*) AS orders_count, COALESCE(SUM(total_payable), 0) AS amount')
            ->get()
            ->keyBy('order_type');

        $typeSpecs = [
            1 => 'Dine In',
            2 => 'Take Away',
            3 => 'Delivery',
        ];
        $orderTypes = [];
        foreach ($typeSpecs as $typeKey => $label) {
            $row = $byOrderType->get($typeKey);
            $cnt = (int) ($row->orders_count ?? 0);
            $amt = Money::normalize((string) ($row->amount ?? '0'), 2);
            $share = $txCount > 0 ? (int) round(($cnt / $txCount) * 100) : 0;
            $orderTypes[] = [
                'type' => $typeKey,
                'label' => $label,
                'count' => $cnt,
                'amount' => $amt,
                'sharePct' => $share,
            ];
        }

        // Operational Comparison (6 bars: Purchase, Sale, Waste, Expense, Cust Rcv, Supp Pay)
        $purchasesSum = (string) DB::table('tbl_purchase')
            ->where('outlet_id', $outletId)->where('del_status', 'Live')
            ->whereBetween('date', [$startDate, $endDate])->sum('grand_total');
        $wastesSum = (string) DB::table('tbl_wastes')
            ->where('outlet_id', $outletId)->where('del_status', 'Live')
            ->whereBetween('date', [$startDate, $endDate])->sum('total_loss');
        $expensesSum = (string) DB::table('tbl_expenses')
            ->where('outlet_id', $outletId)->where('del_status', 'Live')
            ->whereBetween('date', [$startDate, $endDate])->sum('amount');
        $custRcvSum = (string) DB::table('tbl_customer_due_receives')
            ->where('company_id', $companyId)->where('outlet_id', $outletId)
            ->where('del_status', 'Live')->whereBetween('only_date', [$startDate, $endDate])->sum('amount');
        $suppPaySum = (string) DB::table('tbl_supplier_payments')
            ->where('outlet_id', $outletId)->where('del_status', 'Live')
            ->whereBetween('date', [$startDate, $endDate])->sum('amount');

        $operationalComparison = [
            ['key' => 'purchase', 'label' => 'Purchase', 'amount' => Money::normalize($purchasesSum, 2)],
            ['key' => 'sale', 'label' => 'Sale', 'amount' => $revenue],
            ['key' => 'waste', 'label' => 'Waste', 'amount' => Money::normalize($wastesSum, 2)],
            ['key' => 'expense', 'label' => 'Expense', 'amount' => Money::normalize($expensesSum, 2)],
            ['key' => 'cust_rcv', 'label' => 'Cust Rcv', 'amount' => Money::normalize($custRcvSum, 2)],
            ['key' => 'supp_pay', 'label' => 'Supp Pay', 'amount' => Money::normalize($suppPaySum, 2)],
        ];

        // Top 10 Customers
        $topCustomers = DB::table('tbl_sales AS s')
            ->leftJoin('tbl_customers AS c', function ($join) use ($companyId): void {
                $join->on('c.id', '=', 's.customer_id')->where('c.company_id', '=', $companyId);
            })
            ->where('s.company_id', $companyId)
            ->where('s.outlet_id', $outletId)
            ->where('s.del_status', 'Live')
            ->whereBetween('s.sale_date', [$startDate, $endDate])
            ->groupBy('s.customer_id')
            ->selectRaw('s.customer_id, COALESCE(MAX(c.name), "Walk-in Customer") AS customer_name, COALESCE(MAX(c.phone), "") AS phone, COALESCE(SUM(s.total_payable), 0) AS total_amount')
            ->orderByDesc('total_amount')
            ->limit(10)
            ->get()
            ->map(static fn (object $row): array => [
                'id' => (string) ($row->customer_id ?? '0'),
                'name' => (string) $row->customer_name,
                'phone' => (string) $row->phone,
                'amount' => Money::normalize((string) $row->total_amount, 2),
            ])
            ->values()->all();

        // Customer Receivables & Supplier Payables (positive balances only)
        $customerDueReport = $this->reports->generate('customer-due', $companyId, $outletId);
        $customerReceivables = [];
        $totalReceivable = '0.00';
        foreach ($customerDueReport['rows'] as $r) {
            if (Money::compare((string) $r['net_due'], '0.00', 2) > 0) {
                $customerReceivables[] = [
                    'id' => $r['customer_id'],
                    'name' => $r['customer_name'],
                    'amount' => $r['net_due'],
                ];
                $totalReceivable = Money::add($totalReceivable, (string) $r['net_due'], 2);
            }
        }

        $supplierDueReport = $this->reports->generate('supplier-due', $companyId, $outletId);
        $supplierPayables = [];
        $totalPayable = '0.00';
        foreach ($supplierDueReport['rows'] as $r) {
            if (Money::compare((string) $r['net_due'], '0.00', 2) > 0) {
                $supplierPayables[] = [
                    'id' => $r['supplier_id'],
                    'name' => $r['supplier_name'],
                    'amount' => $r['net_due'],
                ];
                $totalPayable = Money::add($totalPayable, (string) $r['net_due'], 2);
            }
        }

        // Revenue Trend series (Day / Week / Month)
        $revenueSeries = $this->buildRevenueSeries($companyId, $outletId, $startDate, $endDate, $granularity);

        // Monthly Sale Comparison (Last 12 Months)
        $monthlyComparison = $this->buildLast12MonthsSeries($companyId, $outletId);

        // Recent Sales (top 10)
        $recentSales = DB::table('tbl_sales as s')
            ->leftJoin('tbl_customers as c', function ($join) use ($companyId): void {
                $join->on('c.id', '=', 's.customer_id')->where('c.company_id', '=', $companyId);
            })
            ->where('s.company_id', $companyId)
            ->where('s.outlet_id', $outletId)
            ->where('s.del_status', 'Live')
            ->orderByDesc('s.id')
            ->limit(10)
            ->get(['s.id', 's.sale_no', 's.total_payable', 's.paid_amount', 's.sale_date', 's.total_items', 'c.name as customer_name'])
            ->values()->all();

        $outlets = DB::table('tbl_outlets')
            ->where('company_id', $companyId)
            ->whereIn('id', $accessibleOutletIds)
            ->where('del_status', 'Live')
            ->orderBy('id')
            ->get(['id', 'outlet_name', 'outlet_code'])
            ->map(static fn (object $o): array => [
                'id' => (int) $o->id,
                'name' => (string) $o->outlet_name,
                'code' => (string) ($o->outlet_code ?? ''),
            ])
            ->values()->all();

        return [
            'dailySummary' => $daily['summary'],
            'lowStockCount' => (int) ($alerts['summary']['count'] ?? 0),
            'lowStockItems' => array_slice($alerts['rows'], 0, 15),
            'topMenus' => array_slice($topMenusReport['rows'], 0, 10),
            'topCustomers' => $topCustomers,
            'customerReceivables' => array_slice($customerReceivables, 0, 10),
            'totalReceivable' => $totalReceivable,
            'supplierPayables' => array_slice($supplierPayables, 0, 10),
            'totalPayable' => $totalPayable,
            'recentSales' => $recentSales,
            'outlets' => $outlets,
            'filters' => [
                'outletId' => $outletId,
                'startDate' => $startDate,
                'endDate' => $endDate,
                'granularity' => $granularity,
            ],
            'kpis' => [
                'dateLabel' => CarbonImmutable::parse($startDate)->format('d, M Y'),
                'revenue' => $revenue,
                'netProfit' => (string) ($profitLoss['summary']['net_profit'] ?? '0.00'),
                'transactions' => $txCount,
                'customers' => (int) ($salesRange->customer_count ?? 0),
                'averageReceipt' => $avgReceipt,
            ],
            'revenueSeries' => $revenueSeries,
            'orderTypes' => $orderTypes,
            'operationalComparison' => $operationalComparison,
            'monthlyComparison' => $monthlyComparison,
            'quickLinks' => $this->quickLinksFor($actor),
        ];
    }

    /**
     * @return list<array{label: string, amount: string}>
     */
    private function buildRevenueSeries(int $companyId, int $outletId, string $startDate, string $endDate, string $granularity): array
    {
        $rows = DB::table('tbl_sales')
            ->where('company_id', $companyId)
            ->where('outlet_id', $outletId)
            ->where('del_status', 'Live')
            ->whereBetween('sale_date', [$startDate, $endDate])
            ->orderBy('sale_date')
            ->get(['sale_date', 'total_payable']);

        $buckets = [];
        if ($granularity === 'day') {
            $cursor = CarbonImmutable::parse($startDate);
            $end = CarbonImmutable::parse($endDate);
            $steps = 0;
            while ($cursor->lte($end) && $steps < 31) {
                $key = $cursor->format('Y-m-d');
                $buckets[$key] = ['label' => $cursor->format('d M'), 'amount' => '0.00'];
                $cursor = $cursor->addDay();
                $steps++;
            }
            foreach ($rows as $r) {
                $key = substr((string) $r->sale_date, 0, 10);
                if (isset($buckets[$key])) {
                    $buckets[$key]['amount'] = Money::add($buckets[$key]['amount'], (string) $r->total_payable, 2);
                }
            }

            return array_values($buckets);
        }

        if ($granularity === 'week') {
            foreach ($rows as $r) {
                $dt = CarbonImmutable::parse((string) $r->sale_date);
                $key = $dt->format('o-\WW');
                if (! isset($buckets[$key])) {
                    $buckets[$key] = ['label' => $dt->startOfWeek()->format('d M'), 'amount' => '0.00'];
                }
                $buckets[$key]['amount'] = Money::add($buckets[$key]['amount'], (string) $r->total_payable, 2);
            }

            return $buckets !== [] ? array_values($buckets) : [['label' => CarbonImmutable::parse($startDate)->format('d M'), 'amount' => '0.00']];
        }

        foreach ($rows as $r) {
            $dt = CarbonImmutable::parse((string) $r->sale_date);
            $key = $dt->format('Y-m');
            if (! isset($buckets[$key])) {
                $buckets[$key] = ['label' => $dt->format('M Y'), 'amount' => '0.00'];
            }
            $buckets[$key]['amount'] = Money::add($buckets[$key]['amount'], (string) $r->total_payable, 2);
        }

        return $buckets !== [] ? array_values($buckets) : [['label' => CarbonImmutable::parse($startDate)->format('M Y'), 'amount' => '0.00']];
    }

    /**
     * @return list<array{label: string, amount: string}>
     */
    private function buildLast12MonthsSeries(int $companyId, int $outletId): array
    {
        $start = now()->startOfMonth()->subMonths(11)->format('Y-m-d');
        $end = now()->endOfMonth()->format('Y-m-d');

        $rows = DB::table('tbl_sales')
            ->where('company_id', $companyId)
            ->where('outlet_id', $outletId)
            ->where('del_status', 'Live')
            ->whereBetween('sale_date', [$start, $end])
            ->get(['sale_date', 'paid_amount']);

        $buckets = [];
        for ($i = 11; $i >= 0; $i--) {
            $m = CarbonImmutable::now()->startOfMonth()->subMonths($i);
            $buckets[$m->format('Y-m')] = ['label' => $m->format('M y'), 'amount' => '0.00'];
        }

        foreach ($rows as $r) {
            $key = substr((string) $r->sale_date, 0, 7);
            if (isset($buckets[$key])) {
                $buckets[$key]['amount'] = Money::add($buckets[$key]['amount'], (string) $r->paid_amount, 2);
            }
        }

        return array_values($buckets);
    }

    /**
     * @return list<array{label: string, href: string, icon: string, tone: string}>
     */
    private function quickLinksFor(ZoloUser $actor): array
    {
        $catalog = [
            ['label' => 'Food Menu', 'href' => '/catalog', 'icon' => 'catalog', 'module' => 234, 'action' => 'view', 'tone' => 'info'],
            ['label' => 'Daily Summary Report', 'href' => '/reports/daily-summary', 'icon' => 'reports', 'module' => 161, 'action' => 'view', 'tone' => 'purple'],
            ['label' => 'Setting', 'href' => '/settings', 'icon' => 'settings', 'module' => 31, 'action' => 'view', 'tone' => 'secondary'],
            ['label' => 'Supplier Payment', 'href' => '/finance/supplier-payments', 'icon' => 'wallet', 'module' => 147, 'action' => 'view', 'tone' => 'warning'],
            ['label' => 'Register Report', 'href' => '/reports/register', 'icon' => 'receipt', 'module' => 159, 'action' => 'view', 'tone' => 'info'],
            ['label' => 'Stock', 'href' => '/inventory', 'icon' => 'inventory', 'module' => 129, 'action' => 'view', 'tone' => 'success'],
            ['label' => 'POS', 'href' => '/pos', 'icon' => 'cart', 'module' => 73, 'action' => 'pos_1', 'tone' => 'confirm'],
            ['label' => 'Profit Loss Report', 'href' => '/reports/profit-loss', 'icon' => 'reports', 'module' => 175, 'action' => 'view', 'tone' => 'purple'],
            ['label' => 'Stock Adjustment', 'href' => '/inventory/adjustments', 'icon' => 'sliders', 'module' => 131, 'action' => 'view', 'tone' => 'warning'],
            ['label' => 'Expense', 'href' => '/expenses', 'icon' => 'expense', 'module' => 142, 'action' => 'view', 'tone' => 'destructive'],
            ['label' => 'Sale Report', 'href' => '/reports/sales-by-date', 'icon' => 'sales', 'module' => 165, 'action' => 'view', 'tone' => 'info'],
            ['label' => 'Customer Receive', 'href' => '/finance/customer-dues', 'icon' => 'user', 'module' => 151, 'action' => 'view', 'tone' => 'success'],
            ['label' => 'Purchase', 'href' => '/purchases', 'icon' => 'purchase', 'module' => 106, 'action' => 'view', 'tone' => 'secondary'],
            ['label' => 'Food Sales Report', 'href' => '/reports/food-menu-sales', 'icon' => 'utensils', 'module' => 163, 'action' => 'view', 'tone' => 'purple'],
            ['label' => 'Attendance', 'href' => '/attendance', 'icon' => 'attendance', 'module' => 310, 'action' => 'view', 'tone' => 'info'],
        ];

        $visible = [];
        foreach ($catalog as $entry) {
            if ($this->policy->accessModule($actor, $entry['module'], $entry['action'])) {
                $visible[] = [
                    'label' => $entry['label'],
                    'href' => $entry['href'],
                    'icon' => $entry['icon'],
                    'tone' => $entry['tone'],
                ];
            }
        }

        return $visible;
    }
}
