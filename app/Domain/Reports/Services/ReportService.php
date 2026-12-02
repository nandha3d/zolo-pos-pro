<?php

namespace App\Domain\Reports\Services;

use App\Domain\Finance\Support\Money;
use App\Domain\Inventory\Services\InventoryStockService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Reproduces all Zolo POS v7.8 financial, operational, tax, audit, loyalty,
 * and inventory reports under strict MySQL 8.4 ONLY_FULL_GROUP_BY rules.
 */
final class ReportService
{
    public function __construct(
        private readonly InventoryStockService $inventory,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array{report: string, title: string, headers: array<int, string>, rows: array<int, array<int|string, mixed>>, summary: array<string, mixed>}
     */
    public function generate(string $reportKey, int $companyId, int $outletId, array $filters = []): array
    {
        $outletValid = DB::table('tbl_outlets')
            ->where('id', $outletId)
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->exists();
        if (! $outletValid) {
            throw new AuthorizationException('Outlet does not belong to target company.');
        }

        $from = (string) ($filters['start_date'] ?? $filters['date'] ?? now()->startOfMonth()->format('Y-m-d'));
        $to = (string) ($filters['end_date'] ?? $filters['date'] ?? now()->format('Y-m-d'));
        $singleDate = (string) ($filters['date'] ?? now()->format('Y-m-d'));

        return match ($reportKey) {
            'daily-summary' => $this->dailySummary($companyId, $outletId, $singleDate),
            'z-report' => $this->zReport($companyId, $outletId, $from, $to),
            'register' => $this->registerReport($companyId, $outletId, $from, $to),
            'today' => $this->todayReport($companyId, $outletId),
            'inventory' => $this->inventoryReport($companyId, $outletId, false),
            'inventory-alert' => $this->inventoryReport($companyId, $outletId, true),
            'inventory-food-menu' => $this->inventoryFoodMenuReport($companyId, $outletId),
            'sales-by-month' => $this->salesByMonth($companyId, $outletId, $from, $to),
            'sales-by-date' => $this->salesByDate($companyId, $outletId, $from, $to),
            'detailed-sale' => $this->detailedSale($companyId, $outletId, $from, $to),
            'food-menu-sales' => $this->foodMenuSales($companyId, $outletId, $from, $to),
            'food-menu-sales-by-category' => $this->foodMenuSalesByCategory($companyId, $outletId, $from, $to),
            'food-menu-sale-details-by-category' => $this->foodMenuSaleDetailsByCategory($companyId, $outletId, $from, $to),
            'product-analysis' => $this->productAnalysis($companyId, $outletId, $from, $to),
            'vat' => $this->vatReport($companyId, $outletId, $from, $to),
            'tips' => $this->tipsReport($companyId, $outletId, $from, $to),
            'profit-loss' => $this->profitLoss($companyId, $outletId, $from, $to),
            'consumption' => $this->consumptionReport($companyId, $outletId, $from, $to),
            'service-delivery-charge' => $this->serviceDeliveryChargeReport($companyId, $outletId, $from, $to),
            'purchase-by-month' => $this->purchaseByMonth($outletId, $from, $to),
            'purchase-by-date' => $this->purchaseByDate($outletId, $from, $to),
            'purchase-by-ingredient' => $this->purchaseByIngredient($companyId, $outletId, $from, $to),
            'detailed-purchase' => $this->detailedPurchase($companyId, $outletId, $from, $to),
            'waste' => $this->wasteReport($outletId, $from, $to),
            'expense' => $this->expenseReport($companyId, $outletId, $from, $to),
            'kitchen-performance' => $this->kitchenPerformance($companyId, $outletId, $from, $to),
            'supplier-ledger' => $this->supplierLedger($companyId, $outletId, $from, $to, isset($filters['supplier_id']) ? (int) $filters['supplier_id'] : null),
            'supplier-due' => $this->supplierDue($companyId, $outletId),
            'customer-ledger' => $this->customerLedger($companyId, $outletId, $from, $to, isset($filters['customer_id']) ? (int) $filters['customer_id'] : null),
            'customer-due' => $this->customerDue($companyId, $outletId),
            'loyalty-available' => $this->loyaltyAvailable($companyId),
            'loyalty-usage' => $this->loyaltyUsage($companyId, $outletId, $from, $to),
            'attendance' => $this->attendanceReport($companyId, $from, $to),
            'audit-log' => $this->auditLogReport($companyId, $outletId, $from, $to),
            'transfer' => $this->transferReport($outletId, $from, $to),
            'production' => $this->productionReport($outletId, $from, $to),
            default => throw new NotFoundHttpException("Unknown report key: {$reportKey}"),
        };
    }

    private function dailySummary(int $companyId, int $outletId, string $date): array
    {
        $sales = DB::table('tbl_sales')
            ->where('company_id', $companyId)->where('outlet_id', $outletId)->where('del_status', 'Live')
            ->where('sale_date', $date)
            ->selectRaw('COUNT(*) AS orders_count, COALESCE(SUM(total_payable), 0) AS total_sales, COALESCE(SUM(vat), 0) AS total_vat, COALESCE(SUM(paid_amount), 0) AS total_paid, COALESCE(SUM(due_amount), 0) AS total_due, COALESCE(SUM(total_refund), 0) AS total_refund')
            ->first();

        $purchases = (float) DB::table('tbl_purchase')
            ->where('outlet_id', $outletId)->where('del_status', 'Live')->where('date', $date)->sum('grand_total');
        $expenses = (float) DB::table('tbl_expenses')
            ->where('outlet_id', $outletId)->where('del_status', 'Live')->where('date', $date)->sum('amount');
        $wastes = (float) DB::table('tbl_wastes')
            ->where('outlet_id', $outletId)->where('del_status', 'Live')->where('date', $date)->sum('total_loss');

        $rows = [[
            'date' => $date,
            'orders_count' => (int) ($sales->orders_count ?? 0),
            'total_sales' => Money::normalize((string) ($sales->total_sales ?? '0'), 2),
            'total_vat' => Money::normalize((string) ($sales->total_vat ?? '0'), 2),
            'total_paid' => Money::normalize((string) ($sales->total_paid ?? '0'), 2),
            'total_due' => Money::normalize((string) ($sales->total_due ?? '0'), 2),
            'total_refund' => Money::normalize((string) ($sales->total_refund ?? '0'), 2),
            'total_purchases' => Money::normalize((string) $purchases, 2),
            'total_expenses' => Money::normalize((string) $expenses, 2),
            'total_wastes' => Money::normalize((string) $wastes, 2),
        ]];

        return $this->pack('daily-summary', "Daily Summary ({$date})", ['Date', 'Orders', 'Sales', 'VAT', 'Paid', 'Due', 'Refund', 'Purchases', 'Expenses', 'Wastes'], $rows, $rows[0]);
    }

    private function zReport(int $companyId, int $outletId, string $from, string $to): array
    {
        $byPayment = DB::table('tbl_sale_payments AS sp')
            ->join('tbl_sales AS s', 's.id', '=', 'sp.sale_id')
            ->where('s.company_id', $companyId)
            ->where('s.outlet_id', $outletId)
            ->where('s.del_status', 'Live')
            ->where('sp.del_status', 'Live')
            ->whereBetween('s.sale_date', [$from, $to])
            ->groupBy('sp.payment_id', 'sp.payment_name')
            ->selectRaw('sp.payment_id, MAX(sp.payment_name) AS payment_name, COUNT(*) AS payment_count, COALESCE(SUM(sp.amount), 0) AS total_amount')
            ->orderBy('sp.payment_id')
            ->get();

        $totals = DB::table('tbl_sales')
            ->where('company_id', $companyId)->where('outlet_id', $outletId)->where('del_status', 'Live')
            ->whereBetween('sale_date', [$from, $to])
            ->selectRaw('COUNT(*) AS invoice_count, COALESCE(SUM(sub_total), 0) AS sub_total, COALESCE(SUM(vat), 0) AS vat_total, COALESCE(SUM(total_payable), 0) AS gross_total, COALESCE(SUM(total_refund), 0) AS refund_total')
            ->first();

        $rows = [];
        foreach ($byPayment as $r) {
            $rows[] = [
                'payment_id' => (int) $r->payment_id,
                'payment_name' => (string) ($r->payment_name ?? 'Cash'),
                'payment_count' => (int) $r->payment_count,
                'total_amount' => Money::normalize((string) $r->total_amount, 2),
            ];
        }

        $net = Money::sub((string) ($totals->gross_total ?? '0'), (string) ($totals->refund_total ?? '0'), 2);

        return $this->pack('z-report', 'Z-Report', ['Payment ID', 'Method', 'Count', 'Total'], $rows, [
            'invoice_count' => (int) ($totals->invoice_count ?? 0),
            'sub_total' => Money::normalize((string) ($totals->sub_total ?? '0'), 2),
            'vat_total' => Money::normalize((string) ($totals->vat_total ?? '0'), 2),
            'gross_total' => Money::normalize((string) ($totals->gross_total ?? '0'), 2),
            'refund_total' => Money::normalize((string) ($totals->refund_total ?? '0'), 2),
            'net_total' => $net,
        ]);
    }

    private function registerReport(int $companyId, int $outletId, string $from, string $to): array
    {
        $regs = DB::table('tbl_register AS r')
            ->leftJoin('tbl_users AS u', function (JoinClause $join) use ($companyId): void {
                $join->on('u.id', '=', 'r.user_id')->where('u.company_id', $companyId);
            })
            ->where('r.company_id', $companyId)
            ->where('r.outlet_id', $outletId)
            ->whereRaw('DATE(r.opening_balance_date_time) BETWEEN ? AND ?', [$from, $to])
            ->select(
                'r.id', 'r.counter_id', 'u.full_name AS cashier', 'r.opening_balance_date_time',
                'r.closing_balance_date_time', 'r.opening_balance', 'r.sale_paid_amount',
                'r.refund_amount', 'r.closing_balance', 'r.register_status'
            )
            ->orderByDesc('r.id')
            ->get();

        $rows = [];
        foreach ($regs as $r) {
            $rows[] = [
                'id' => (int) $r->id,
                'counter_id' => (int) $r->counter_id,
                'cashier' => (string) ($r->cashier ?? ''),
                'opened_at' => (string) $r->opening_balance_date_time,
                'closed_at' => (string) ($r->closing_balance_date_time ?? ''),
                'opening_balance' => Money::normalize((string) $r->opening_balance, 2),
                'sale_paid_amount' => Money::normalize((string) $r->sale_paid_amount, 2),
                'refund_amount' => Money::normalize((string) $r->refund_amount, 2),
                'closing_balance' => Money::normalize((string) $r->closing_balance, 2),
                'status' => (int) $r->register_status === 1 ? 'open' : 'closed',
            ];
        }

        return $this->pack('register', 'Register Report', ['ID', 'Counter', 'Cashier', 'Opened', 'Closed', 'Opening', 'Sales Paid', 'Refunds', 'Closing', 'Status'], $rows, ['registers' => count($rows)]);
    }

    private function todayReport(int $companyId, int $outletId): array
    {
        return $this->dailySummary($companyId, $outletId, now()->format('Y-m-d'));
    }

    private function inventoryReport(int $companyId, int $outletId, bool $onlyAlerts): array
    {
        $stock = $this->inventory->getStockReport($companyId, $outletId);
        if ($onlyAlerts) {
            $stock = array_values(array_filter($stock, static fn (array $r): bool => (bool) $r['low_stock_alert']));
        }

        $rows = array_map(static fn (array $r): array => [
            'ingredient_id' => $r['ingredient_id'],
            'code' => $r['code'],
            'name' => $r['name'],
            'category' => $r['category_name'],
            'stock' => $r['consumption_unit_stock'],
            'unit' => $r['consumption_unit'],
            'alert_quantity' => $r['alert_quantity'],
            'low_stock_alert' => $r['low_stock_alert'] ? 'Yes' : 'No',
        ], $stock);

        return $this->pack(
            $onlyAlerts ? 'inventory-alert' : 'inventory',
            $onlyAlerts ? 'Low Stock Alert Report' : 'Inventory Report',
            ['ID', 'Code', 'Name', 'Category', 'Stock', 'Unit', 'Alert Qty', 'Low Alert'],
            $rows,
            ['count' => count($rows)]
        );
    }

    private function inventoryFoodMenuReport(int $companyId, int $outletId): array
    {
        $menus = DB::table('tbl_food_menus AS fm')
            ->where('fm.company_id', $companyId)
            ->where('fm.del_status', 'Live')
            ->select('fm.id', 'fm.code', 'fm.name', 'fm.sale_price', 'fm.total_cost')
            ->orderBy('fm.id')
            ->get();

        $soldQty = DB::table('tbl_sales_details AS sd')
            ->join('tbl_sales AS s', 's.id', '=', 'sd.sales_id')
            ->where('s.company_id', $companyId)
            ->where('s.outlet_id', $outletId)
            ->where('s.del_status', 'Live')
            ->where('sd.del_status', 'Live')
            ->groupBy('sd.food_menu_id')
            ->selectRaw('sd.food_menu_id, COALESCE(SUM(sd.qty), 0) AS sold_qty')
            ->pluck('sold_qty', 'food_menu_id')
            ->all();

        $rows = [];
        foreach ($menus as $m) {
            $rows[] = [
                'food_menu_id' => (int) $m->id,
                'code' => (string) ($m->code ?? ''),
                'name' => (string) $m->name,
                'sale_price' => Money::normalize((string) $m->sale_price, 2),
                'total_cost' => Money::normalize((string) ($m->total_cost ?? '0'), 2),
                'sold_qty' => (float) ($soldQty[(int) $m->id] ?? 0),
            ];
        }

        return $this->pack('inventory-food-menu', 'Food Menu Inventory Report', ['ID', 'Code', 'Name', 'Sale Price', 'Cost', 'Sold Qty'], $rows, ['menus' => count($rows)]);
    }

    private function salesByMonth(int $companyId, int $outletId, string $from, string $to): array
    {
        $recs = DB::table('tbl_sales')
            ->where('company_id', $companyId)->where('outlet_id', $outletId)->where('del_status', 'Live')
            ->whereBetween('sale_date', [$from, $to])
            ->groupByRaw("DATE_FORMAT(sale_date, '%Y-%m')")
            ->selectRaw("DATE_FORMAT(sale_date, '%Y-%m') AS sale_month, COUNT(*) AS orders_count, COALESCE(SUM(total_payable), 0) AS total_payable, COALESCE(SUM(vat), 0) AS total_vat, COALESCE(SUM(paid_amount), 0) AS paid_amount")
            ->orderBy('sale_month')
            ->get();

        $rows = [];
        $sum = '0.00';
        foreach ($recs as $r) {
            $amt = Money::normalize((string) $r->total_payable, 2);
            $sum = Money::add($sum, $amt, 2);
            $rows[] = [
                'sale_month' => (string) $r->sale_month,
                'orders_count' => (int) $r->orders_count,
                'total_payable' => $amt,
                'total_vat' => Money::normalize((string) $r->total_vat, 2),
                'paid_amount' => Money::normalize((string) $r->paid_amount, 2),
            ];
        }

        return $this->pack('sales-by-month', 'Sales by Month', ['Month', 'Orders', 'Total Payable', 'VAT', 'Paid'], $rows, ['total_sales' => $sum]);
    }

    private function salesByDate(int $companyId, int $outletId, string $from, string $to): array
    {
        $recs = DB::table('tbl_sales')
            ->where('company_id', $companyId)->where('outlet_id', $outletId)->where('del_status', 'Live')
            ->whereBetween('sale_date', [$from, $to])
            ->groupBy('sale_date')
            ->selectRaw('sale_date, COUNT(*) AS orders_count, COALESCE(SUM(total_payable), 0) AS total_payable, COALESCE(SUM(vat), 0) AS total_vat, COALESCE(SUM(total_discount_amount), 0) AS total_discount')
            ->orderBy('sale_date')
            ->get();

        $rows = [];
        $sum = '0.00';
        foreach ($recs as $r) {
            $amt = Money::normalize((string) $r->total_payable, 2);
            $sum = Money::add($sum, $amt, 2);
            $rows[] = [
                'sale_date' => (string) $r->sale_date,
                'orders_count' => (int) $r->orders_count,
                'total_payable' => $amt,
                'total_vat' => Money::normalize((string) $r->total_vat, 2),
                'total_discount' => Money::normalize((string) $r->total_discount, 2),
            ];
        }

        return $this->pack('sales-by-date', 'Sales by Date', ['Date', 'Orders', 'Total Payable', 'VAT', 'Discount'], $rows, ['total_sales' => $sum]);
    }

    private function detailedSale(int $companyId, int $outletId, string $from, string $to): array
    {
        $recs = DB::table('tbl_sales AS s')
            ->leftJoin('tbl_customers AS c', function (JoinClause $join) use ($companyId): void {
                $join->on('c.id', '=', 's.customer_id')->where('c.company_id', $companyId);
            })
            ->where('s.company_id', $companyId)->where('s.outlet_id', $outletId)->where('s.del_status', 'Live')
            ->whereBetween('s.sale_date', [$from, $to])
            ->select('s.id', 's.sale_no', 's.sale_date', 'c.name AS customer_name', 's.total_items', 's.sub_total', 's.total_discount_amount', 's.vat', 's.total_payable', 's.paid_amount', 's.due_amount')
            ->orderBy('s.id')
            ->get();

        $rows = [];
        foreach ($recs as $r) {
            $rows[] = [
                'sale_id' => (int) $r->id,
                'sale_no' => (string) $r->sale_no,
                'sale_date' => (string) $r->sale_date,
                'customer_name' => (string) ($r->customer_name ?? 'Walk-in'),
                'total_items' => (int) $r->total_items,
                'sub_total' => Money::normalize((string) $r->sub_total, 2),
                'discount' => Money::normalize((string) $r->total_discount_amount, 2),
                'vat' => Money::normalize((string) $r->vat, 2),
                'total_payable' => Money::normalize((string) $r->total_payable, 2),
                'paid_amount' => Money::normalize((string) $r->paid_amount, 2),
                'due_amount' => Money::normalize((string) $r->due_amount, 2),
            ];
        }

        return $this->pack('detailed-sale', 'Detailed Sale Report', ['ID', 'Sale No', 'Date', 'Customer', 'Items', 'Sub Total', 'Discount', 'VAT', 'Total Payable', 'Paid', 'Due'], $rows, ['invoices' => count($rows)]);
    }

    private function foodMenuSales(int $companyId, int $outletId, string $from, string $to): array
    {
        $recs = DB::table('tbl_sales_details AS sd')
            ->join('tbl_sales AS s', 's.id', '=', 'sd.sales_id')
            ->where('s.company_id', $companyId)->where('s.outlet_id', $outletId)
            ->where('s.del_status', 'Live')->where('sd.del_status', 'Live')
            ->whereBetween('s.sale_date', [$from, $to])
            ->groupBy('sd.food_menu_id')
            ->selectRaw('sd.food_menu_id, MAX(sd.menu_name) AS menu_name, COALESCE(SUM(sd.qty), 0) AS total_qty, COALESCE(SUM(sd.menu_price_with_discount * sd.qty), 0) AS total_amount')
            ->orderByDesc('total_qty')
            ->get();

        $rows = [];
        foreach ($recs as $r) {
            $rows[] = [
                'food_menu_id' => (int) $r->food_menu_id,
                'menu_name' => (string) ($r->menu_name ?? ''),
                'total_qty' => (float) $r->total_qty,
                'total_amount' => Money::normalize((string) $r->total_amount, 2),
            ];
        }

        return $this->pack('food-menu-sales', 'Food Menu Sales', ['Menu ID', 'Menu Name', 'Qty Sold', 'Amount'], $rows, ['items' => count($rows)]);
    }

    private function foodMenuSalesByCategory(int $companyId, int $outletId, string $from, string $to): array
    {
        $recs = DB::table('tbl_sales_details AS sd')
            ->join('tbl_sales AS s', 's.id', '=', 'sd.sales_id')
            ->join('tbl_food_menus AS fm', function (JoinClause $join) use ($companyId): void {
                $join->on('fm.id', '=', 'sd.food_menu_id')->where('fm.company_id', $companyId);
            })
            ->leftJoin('tbl_food_menu_categories AS cat', function (JoinClause $join) use ($companyId): void {
                $join->on('cat.id', '=', 'fm.category_id')->where('cat.company_id', $companyId);
            })
            ->where('s.company_id', $companyId)->where('s.outlet_id', $outletId)
            ->where('s.del_status', 'Live')->where('sd.del_status', 'Live')
            ->whereBetween('s.sale_date', [$from, $to])
            ->groupBy('fm.category_id')
            ->selectRaw('fm.category_id, COALESCE(MAX(cat.category_name), "Uncategorized") AS category_name, COALESCE(SUM(sd.qty), 0) AS total_qty, COALESCE(SUM(sd.menu_price_with_discount * sd.qty), 0) AS total_amount')
            ->orderByDesc('total_amount')
            ->get();

        $rows = [];
        foreach ($recs as $r) {
            $rows[] = [
                'category_id' => (int) ($r->category_id ?? 0),
                'category_name' => (string) $r->category_name,
                'total_qty' => (float) $r->total_qty,
                'total_amount' => Money::normalize((string) $r->total_amount, 2),
            ];
        }

        return $this->pack('food-menu-sales-by-category', 'Food Menu Sales by Category', ['Category ID', 'Category', 'Qty', 'Amount'], $rows, ['categories' => count($rows)]);
    }

    private function foodMenuSaleDetailsByCategory(int $companyId, int $outletId, string $from, string $to): array
    {
        $recs = DB::table('tbl_sales_details AS sd')
            ->join('tbl_sales AS s', 's.id', '=', 'sd.sales_id')
            ->join('tbl_food_menus AS fm', function (JoinClause $join) use ($companyId): void {
                $join->on('fm.id', '=', 'sd.food_menu_id')->where('fm.company_id', $companyId);
            })
            ->leftJoin('tbl_food_menu_categories AS cat', function (JoinClause $join) use ($companyId): void {
                $join->on('cat.id', '=', 'fm.category_id')->where('cat.company_id', $companyId);
            })
            ->where('s.company_id', $companyId)->where('s.outlet_id', $outletId)
            ->where('s.del_status', 'Live')->where('sd.del_status', 'Live')
            ->whereBetween('s.sale_date', [$from, $to])
            ->select('s.sale_no', 's.sale_date', 'cat.category_name', 'sd.menu_name', 'sd.qty', 'sd.menu_price_with_discount')
            ->orderBy('s.id')
            ->get();

        $rows = [];
        foreach ($recs as $r) {
            $rows[] = [
                'sale_no' => (string) $r->sale_no,
                'sale_date' => (string) $r->sale_date,
                'category_name' => (string) ($r->category_name ?? 'Uncategorized'),
                'menu_name' => (string) $r->menu_name,
                'qty' => (float) $r->qty,
                'line_total' => Money::mul((string) $r->menu_price_with_discount, (string) $r->qty, 2),
            ];
        }

        return $this->pack('food-menu-sale-details-by-category', 'Food Menu Sale Details by Category', ['Sale No', 'Date', 'Category', 'Menu', 'Qty', 'Line Total'], $rows, ['lines' => count($rows)]);
    }

    private function productAnalysis(int $companyId, int $outletId, string $from, string $to): array
    {
        $recs = DB::table('tbl_sales_details AS sd')
            ->join('tbl_sales AS s', 's.id', '=', 'sd.sales_id')
            ->join('tbl_food_menus AS fm', function (JoinClause $join) use ($companyId): void {
                $join->on('fm.id', '=', 'sd.food_menu_id')->where('fm.company_id', $companyId);
            })
            ->where('s.company_id', $companyId)->where('s.outlet_id', $outletId)
            ->where('s.del_status', 'Live')->where('sd.del_status', 'Live')
            ->whereBetween('s.sale_date', [$from, $to])
            ->groupBy('sd.food_menu_id', 'fm.total_cost')
            ->selectRaw('sd.food_menu_id, MAX(sd.menu_name) AS menu_name, COALESCE(SUM(sd.qty), 0) AS qty_sold, COALESCE(SUM(sd.menu_price_with_discount * sd.qty), 0) AS revenue, COALESCE(fm.total_cost, 0) AS unit_cost')
            ->orderByDesc('revenue')
            ->get();

        $rows = [];
        foreach ($recs as $r) {
            $rev = Money::normalize((string) $r->revenue, 2);
            $cost = Money::mul((string) $r->unit_cost, (string) $r->qty_sold, 2);
            $rows[] = [
                'food_menu_id' => (int) $r->food_menu_id,
                'menu_name' => (string) $r->menu_name,
                'qty_sold' => (float) $r->qty_sold,
                'revenue' => $rev,
                'estimated_cost' => $cost,
                'gross_margin' => Money::sub($rev, $cost, 2),
            ];
        }

        return $this->pack('product-analysis', 'Product Analysis Report', ['Menu ID', 'Menu Name', 'Qty', 'Revenue', 'Cost', 'Gross Margin'], $rows, ['products' => count($rows)]);
    }

    private function vatReport(int $companyId, int $outletId, string $from, string $to): array
    {
        $recs = DB::table('tbl_sales')
            ->where('company_id', $companyId)->where('outlet_id', $outletId)->where('del_status', 'Live')
            ->whereBetween('sale_date', [$from, $to])
            ->select('sale_no', 'sale_date', 'sub_total', 'vat', 'total_payable')
            ->orderBy('id')
            ->get();

        $rows = [];
        $totalVat = '0.00';
        foreach ($recs as $r) {
            $vat = Money::normalize((string) $r->vat, 2);
            $totalVat = Money::add($totalVat, $vat, 2);
            $rows[] = [
                'sale_no' => (string) $r->sale_no,
                'sale_date' => (string) $r->sale_date,
                'sub_total' => Money::normalize((string) $r->sub_total, 2),
                'vat' => $vat,
                'total_payable' => Money::normalize((string) $r->total_payable, 2),
            ];
        }

        return $this->pack('vat', 'VAT / Tax Report', ['Sale No', 'Date', 'Sub Total', 'VAT', 'Total Payable'], $rows, ['total_vat' => $totalVat]);
    }

    private function tipsReport(int $companyId, int $outletId, string $from, string $to): array
    {
        $recs = DB::table('tbl_sales AS s')
            ->leftJoin('tbl_users AS w', function (JoinClause $join) use ($companyId): void {
                $join->on('w.id', '=', 's.waiter_id')->where('w.company_id', $companyId);
            })
            ->where('s.company_id', $companyId)->where('s.outlet_id', $outletId)->where('s.del_status', 'Live')
            ->whereBetween('s.sale_date', [$from, $to])
            ->where('s.tips_amount', '>', 0)
            ->select('s.sale_no', 's.sale_date', 'w.full_name AS waiter_name', 's.tips_amount')
            ->orderBy('s.id')
            ->get();

        $rows = [];
        $totalTips = '0.00';
        foreach ($recs as $r) {
            $tip = Money::normalize((string) $r->tips_amount, 2);
            $totalTips = Money::add($totalTips, $tip, 2);
            $rows[] = [
                'sale_no' => (string) $r->sale_no,
                'sale_date' => (string) $r->sale_date,
                'waiter_name' => (string) ($r->waiter_name ?? ''),
                'tips_amount' => $tip,
            ];
        }

        return $this->pack('tips', 'Tips Report', ['Sale No', 'Date', 'Waiter', 'Tips Amount'], $rows, ['total_tips' => $totalTips]);
    }

    private function profitLoss(int $companyId, int $outletId, string $from, string $to): array
    {
        $sales = (string) DB::table('tbl_sales')
            ->where('company_id', $companyId)->where('outlet_id', $outletId)->where('del_status', 'Live')
            ->whereBetween('sale_date', [$from, $to])->sum('total_payable');
        $refunds = (string) DB::table('tbl_sales')
            ->where('company_id', $companyId)->where('outlet_id', $outletId)->where('del_status', 'Live')
            ->whereBetween('sale_date', [$from, $to])->sum('total_refund');
        $vat = (string) DB::table('tbl_sales')
            ->where('company_id', $companyId)->where('outlet_id', $outletId)->where('del_status', 'Live')
            ->whereBetween('sale_date', [$from, $to])->sum('vat');
        $cogsMenu = (string) (DB::table('tbl_sale_consumptions_of_menus AS sc')
            ->join('tbl_sales AS s', 's.id', '=', 'sc.sales_id')
            ->where('s.company_id', $companyId)->where('s.outlet_id', $outletId)
            ->where('s.del_status', 'Live')->where('sc.del_status', 'Live')
            ->whereBetween('s.sale_date', [$from, $to])
            ->selectRaw('COALESCE(SUM(sc.consumption * sc.cost), 0) AS cogs')
            ->value('cogs') ?? 0);
        $expenses = (string) DB::table('tbl_expenses')
            ->where('outlet_id', $outletId)->where('del_status', 'Live')
            ->whereBetween('date', [$from, $to])->sum('amount');
        $wastes = (string) DB::table('tbl_wastes')
            ->where('outlet_id', $outletId)->where('del_status', 'Live')
            ->whereBetween('date', [$from, $to])->sum('total_loss');

        $netSales = Money::sub(Money::sub($sales, $refunds, 2), $vat, 2);
        $netProfit = Money::sub(Money::sub(Money::sub($netSales, $cogsMenu, 2), $expenses, 2), $wastes, 2);

        $summary = [
            'gross_sales' => Money::normalize($sales, 2),
            'refunds' => Money::normalize($refunds, 2),
            'vat' => Money::normalize($vat, 2),
            'net_sales_ex_vat' => $netSales,
            'cogs' => Money::normalize($cogsMenu, 2),
            'expenses' => Money::normalize($expenses, 2),
            'wastes' => Money::normalize($wastes, 2),
            'net_profit' => $netProfit,
        ];

        return $this->pack('profit-loss', 'Profit & Loss Report', ['Gross Sales', 'Refunds', 'VAT', 'Net Sales', 'COGS', 'Expenses', 'Wastes', 'Net Profit'], [$summary], $summary);
    }

    private function consumptionReport(int $companyId, int $outletId, string $from, string $to): array
    {
        $recs = DB::table('tbl_sale_consumptions_of_menus AS sc')
            ->join('tbl_sales AS s', 's.id', '=', 'sc.sales_id')
            ->join('tbl_ingredients AS i', function (JoinClause $join) use ($companyId): void {
                $join->on('i.id', '=', 'sc.ingredient_id')->where('i.company_id', $companyId);
            })
            ->where('s.company_id', $companyId)->where('s.outlet_id', $outletId)->where('sc.outlet_id', $outletId)
            ->where('s.del_status', 'Live')->where('sc.del_status', 'Live')
            ->whereBetween('s.sale_date', [$from, $to])
            ->groupBy('sc.ingredient_id')
            ->selectRaw('sc.ingredient_id, MAX(i.name) AS ingredient_name, COALESCE(SUM(sc.consumption), 0) AS total_consumption, COALESCE(SUM(sc.consumption * sc.cost), 0) AS total_cost')
            ->orderByDesc('total_consumption')
            ->get();

        $rows = [];
        foreach ($recs as $r) {
            $rows[] = [
                'ingredient_id' => (int) $r->ingredient_id,
                'ingredient_name' => (string) $r->ingredient_name,
                'total_consumption' => (float) $r->total_consumption,
                'total_cost' => Money::normalize((string) $r->total_cost, 2),
            ];
        }

        return $this->pack('consumption', 'Ingredient Consumption Report', ['Ingredient ID', 'Ingredient', 'Consumed Qty', 'Cost'], $rows, ['ingredients' => count($rows)]);
    }

    private function serviceDeliveryChargeReport(int $companyId, int $outletId, string $from, string $to): array
    {
        $recs = DB::table('tbl_sales')
            ->where('company_id', $companyId)->where('outlet_id', $outletId)->where('del_status', 'Live')
            ->whereBetween('sale_date', [$from, $to])
            ->where('delivery_charge', '>', 0)
            ->select('sale_no', 'sale_date', 'charge_type', 'delivery_charge')
            ->orderBy('id')
            ->get();

        $rows = [];
        $total = '0.00';
        foreach ($recs as $r) {
            $amt = Money::normalize((string) $r->delivery_charge, 2);
            $total = Money::add($total, $amt, 2);
            $rows[] = [
                'sale_no' => (string) $r->sale_no,
                'sale_date' => (string) $r->sale_date,
                'charge_type' => (string) ($r->charge_type ?? 'delivery'),
                'charge_amount' => $amt,
            ];
        }

        return $this->pack('service-delivery-charge', 'Service & Delivery Charge Report', ['Sale No', 'Date', 'Type', 'Amount'], $rows, ['total_charge' => $total]);
    }

    private function purchaseByMonth(int $outletId, string $from, string $to): array
    {
        $recs = DB::table('tbl_purchase')
            ->where('outlet_id', $outletId)->where('del_status', 'Live')->whereBetween('date', [$from, $to])
            ->groupByRaw("DATE_FORMAT(date, '%Y-%m')")
            ->selectRaw("DATE_FORMAT(date, '%Y-%m') AS purchase_month, COUNT(*) AS purchase_count, COALESCE(SUM(grand_total), 0) AS grand_total, COALESCE(SUM(paid), 0) AS paid, COALESCE(SUM(due), 0) AS due")
            ->orderBy('purchase_month')
            ->get();

        $rows = [];
        foreach ($recs as $r) {
            $rows[] = [
                'purchase_month' => (string) $r->purchase_month,
                'purchase_count' => (int) $r->purchase_count,
                'grand_total' => Money::normalize((string) $r->grand_total, 2),
                'paid' => Money::normalize((string) $r->paid, 2),
                'due' => Money::normalize((string) $r->due, 2),
            ];
        }

        return $this->pack('purchase-by-month', 'Purchase by Month', ['Month', 'Count', 'Grand Total', 'Paid', 'Due'], $rows, ['months' => count($rows)]);
    }

    private function purchaseByDate(int $outletId, string $from, string $to): array
    {
        $recs = DB::table('tbl_purchase')
            ->where('outlet_id', $outletId)->where('del_status', 'Live')->whereBetween('date', [$from, $to])
            ->groupBy('date')
            ->selectRaw('date, COUNT(*) AS purchase_count, COALESCE(SUM(grand_total), 0) AS grand_total, COALESCE(SUM(paid), 0) AS paid, COALESCE(SUM(due), 0) AS due')
            ->orderBy('date')
            ->get();

        $rows = [];
        foreach ($recs as $r) {
            $rows[] = [
                'date' => (string) $r->date,
                'purchase_count' => (int) $r->purchase_count,
                'grand_total' => Money::normalize((string) $r->grand_total, 2),
                'paid' => Money::normalize((string) $r->paid, 2),
                'due' => Money::normalize((string) $r->due, 2),
            ];
        }

        return $this->pack('purchase-by-date', 'Purchase by Date', ['Date', 'Count', 'Grand Total', 'Paid', 'Due'], $rows, ['days' => count($rows)]);
    }

    private function purchaseByIngredient(int $companyId, int $outletId, string $from, string $to): array
    {
        $recs = DB::table('tbl_purchase_ingredients AS pi')
            ->join('tbl_purchase AS p', 'p.id', '=', 'pi.purchase_id')
            ->join('tbl_ingredients AS i', 'i.id', '=', 'pi.ingredient_id')
            ->where('i.company_id', $companyId)->where('p.outlet_id', $outletId)->where('pi.outlet_id', $outletId)
            ->where('p.del_status', 'Live')->where('pi.del_status', 'Live')
            ->whereBetween('p.date', [$from, $to])
            ->groupBy('pi.ingredient_id')
            ->selectRaw('pi.ingredient_id, MAX(i.name) AS ingredient_name, COALESCE(SUM(pi.quantity_amount), 0) AS total_qty, COALESCE(SUM(pi.total), 0) AS total_cost')
            ->orderByDesc('total_cost')
            ->get();

        $rows = [];
        foreach ($recs as $r) {
            $rows[] = [
                'ingredient_id' => (int) $r->ingredient_id,
                'ingredient_name' => (string) $r->ingredient_name,
                'total_qty' => (float) $r->total_qty,
                'total_cost' => Money::normalize((string) $r->total_cost, 2),
            ];
        }

        return $this->pack('purchase-by-ingredient', 'Purchase by Ingredient', ['Ingredient ID', 'Ingredient', 'Qty', 'Total Cost'], $rows, ['items' => count($rows)]);
    }

    private function detailedPurchase(int $companyId, int $outletId, string $from, string $to): array
    {
        $recs = DB::table('tbl_purchase AS p')
            ->leftJoin('tbl_suppliers AS s', function (JoinClause $join) use ($companyId): void {
                $join->on('s.id', '=', 'p.supplier_id')->where('s.company_id', $companyId);
            })
            ->where('p.outlet_id', $outletId)->where('p.del_status', 'Live')
            ->whereBetween('p.date', [$from, $to])
            ->select('p.id', 'p.reference_no', 'p.date', 's.name AS supplier_name', 'p.grand_total', 'p.paid', 'p.due')
            ->orderBy('p.id')
            ->get();

        $rows = [];
        foreach ($recs as $r) {
            $rows[] = [
                'id' => (int) $r->id,
                'reference_no' => (string) $r->reference_no,
                'date' => (string) $r->date,
                'supplier_name' => (string) ($r->supplier_name ?? ''),
                'grand_total' => Money::normalize((string) $r->grand_total, 2),
                'paid' => Money::normalize((string) $r->paid, 2),
                'due' => Money::normalize((string) $r->due, 2),
            ];
        }

        return $this->pack('detailed-purchase', 'Detailed Purchase Report', ['ID', 'Reference', 'Date', 'Supplier', 'Grand Total', 'Paid', 'Due'], $rows, ['purchases' => count($rows)]);
    }

    private function wasteReport(int $outletId, string $from, string $to): array
    {
        $recs = DB::table('tbl_wastes')
            ->where('outlet_id', $outletId)->where('del_status', 'Live')
            ->whereBetween('date', [$from, $to])
            ->select('id', 'reference_no', 'date', 'total_loss', 'note')
            ->orderBy('id')
            ->get();

        $rows = [];
        $total = '0.00';
        foreach ($recs as $r) {
            $loss = Money::normalize((string) ($r->total_loss ?? '0'), 2);
            $total = Money::add($total, $loss, 2);
            $rows[] = [
                'id' => (int) $r->id,
                'reference_no' => (string) $r->reference_no,
                'date' => (string) $r->date,
                'total_loss' => $loss,
                'note' => (string) ($r->note ?? ''),
            ];
        }

        return $this->pack('waste', 'Waste Report', ['ID', 'Reference', 'Date', 'Total Loss', 'Note'], $rows, ['total_loss' => $total]);
    }

    private function expenseReport(int $companyId, int $outletId, string $from, string $to): array
    {
        $recs = DB::table('tbl_expenses AS e')
            ->leftJoin('tbl_expense_items AS ei', function (JoinClause $join) use ($companyId): void {
                $join->on('ei.id', '=', 'e.category_id')->where('ei.company_id', $companyId);
            })
            ->where('e.outlet_id', $outletId)->where('e.del_status', 'Live')
            ->whereBetween('e.date', [$from, $to])
            ->select('e.id', 'e.date', 'ei.name AS category_name', 'e.amount', 'e.note')
            ->orderBy('e.id')
            ->get();

        $rows = [];
        $total = '0.00';
        foreach ($recs as $r) {
            $amt = Money::normalize((string) ($r->amount ?? '0'), 2);
            $total = Money::add($total, $amt, 2);
            $rows[] = [
                'id' => (int) $r->id,
                'date' => (string) $r->date,
                'category_name' => (string) ($r->category_name ?? 'General'),
                'amount' => $amt,
                'note' => (string) ($r->note ?? ''),
            ];
        }

        return $this->pack('expense', 'Expense Report', ['ID', 'Date', 'Category', 'Amount', 'Note'], $rows, ['total_expense' => $total]);
    }

    private function kitchenPerformance(int $companyId, int $outletId, string $from, string $to): array
    {
        $recs = DB::table('tbl_sales')
            ->where('company_id', $companyId)->where('outlet_id', $outletId)->where('del_status', 'Live')
            ->whereBetween('sale_date', [$from, $to])
            ->select('sale_no', 'sale_date', 'order_time', 'cooking_start_time', 'cooking_done_time')
            ->orderBy('id')
            ->get();

        $rows = [];
        foreach ($recs as $r) {
            $rows[] = [
                'sale_no' => (string) $r->sale_no,
                'sale_date' => (string) $r->sale_date,
                'order_time' => (string) ($r->order_time ?? ''),
                'cooking_start_time' => (string) ($r->cooking_start_time ?? ''),
                'cooking_done_time' => (string) ($r->cooking_done_time ?? ''),
            ];
        }

        return $this->pack('kitchen-performance', 'Kitchen Performance Report', ['Sale No', 'Date', 'Order Time', 'Cooking Start', 'Cooking Done'], $rows, ['orders' => count($rows)]);
    }

    private function supplierLedger(int $companyId, int $outletId, string $from, string $to, ?int $supplierId): array
    {
        $pQ = DB::table('tbl_purchase')
            ->where('outlet_id', $outletId)->where('del_status', 'Live')->whereBetween('date', [$from, $to]);
        $payQ = DB::table('tbl_supplier_payments')
            ->where('outlet_id', $outletId)->where('del_status', 'Live')->whereBetween('date', [$from, $to]);

        if ($supplierId !== null) {
            $pQ->where('supplier_id', $supplierId);
            $payQ->where('supplier_id', $supplierId);
        }

        $rows = [];
        foreach ($pQ->select('date', 'reference_no', 'grand_total', 'paid', 'due')->get() as $p) {
            $rows[] = ['type' => 'purchase', 'date' => (string) $p->date, 'reference' => (string) $p->reference_no, 'debit' => Money::normalize((string) $p->grand_total, 2), 'credit' => Money::normalize((string) $p->paid, 2)];
        }
        foreach ($payQ->select('id', 'date', 'amount')->get() as $pay) {
            $rows[] = ['type' => 'payment', 'date' => (string) $pay->date, 'reference' => 'SPAY-'.$pay->id, 'debit' => '0.00', 'credit' => Money::normalize((string) $pay->amount, 2)];
        }

        return $this->pack('supplier-ledger', 'Supplier Ledger', ['Type', 'Date', 'Reference', 'Debit', 'Credit'], $rows, ['entries' => count($rows)]);
    }

    private function supplierDue(int $companyId, int $outletId): array
    {
        $suppliers = DB::table('tbl_suppliers')->where('company_id', $companyId)->where('del_status', 'Live')->get();
        $dues = DB::table('tbl_purchase')->where('outlet_id', $outletId)->where('del_status', 'Live')->groupBy('supplier_id')->selectRaw('supplier_id, COALESCE(SUM(due), 0) AS total_due')->pluck('total_due', 'supplier_id')->all();
        $paid = DB::table('tbl_supplier_payments')->where('outlet_id', $outletId)->where('del_status', 'Live')->groupBy('supplier_id')->selectRaw('supplier_id, COALESCE(SUM(amount), 0) AS total_paid')->pluck('total_paid', 'supplier_id')->all();

        $rows = [];
        foreach ($suppliers as $s) {
            $balance = Money::sub((string) ($dues[(int) $s->id] ?? '0'), (string) ($paid[(int) $s->id] ?? '0'), 2);
            $rows[] = [
                'supplier_id' => (int) $s->id,
                'supplier_name' => (string) $s->name,
                'net_due' => $balance,
            ];
        }

        return $this->pack('supplier-due', 'Supplier Due Report', ['Supplier ID', 'Supplier', 'Net Due'], $rows, ['suppliers' => count($rows)]);
    }

    private function customerLedger(int $companyId, int $outletId, string $from, string $to, ?int $customerId): array
    {
        $sQ = DB::table('tbl_sales')->where('company_id', $companyId)->where('outlet_id', $outletId)->where('del_status', 'Live')->whereBetween('sale_date', [$from, $to]);
        $rQ = DB::table('tbl_customer_due_receives')->where('company_id', $companyId)->where('outlet_id', $outletId)->where('del_status', 'Live')->whereBetween('only_date', [$from, $to]);

        if ($customerId !== null) {
            $sQ->where('customer_id', (string) $customerId);
            $rQ->where('customer_id', $customerId);
        }

        $rows = [];
        foreach ($sQ->select('sale_date', 'sale_no', 'total_payable', 'paid_amount')->get() as $s) {
            $rows[] = ['type' => 'sale', 'date' => (string) $s->sale_date, 'reference' => (string) $s->sale_no, 'debit' => Money::normalize((string) $s->total_payable, 2), 'credit' => Money::normalize((string) $s->paid_amount, 2)];
        }
        foreach ($rQ->select('only_date', 'reference_no', 'amount')->get() as $rec) {
            $rows[] = ['type' => 'due_receive', 'date' => (string) $rec->only_date, 'reference' => (string) ($rec->reference_no ?? ''), 'debit' => '0.00', 'credit' => Money::normalize((string) $rec->amount, 2)];
        }

        return $this->pack('customer-ledger', 'Customer Ledger', ['Type', 'Date', 'Reference', 'Debit', 'Credit'], $rows, ['entries' => count($rows)]);
    }

    private function customerDue(int $companyId, int $outletId): array
    {
        $customers = DB::table('tbl_customers')->where('company_id', $companyId)->where('del_status', 'Live')->get();
        $dues = DB::table('tbl_sales')->where('company_id', $companyId)->where('outlet_id', $outletId)->where('del_status', 'Live')->groupBy('customer_id')->selectRaw('customer_id, COALESCE(SUM(due_amount), 0) AS total_due')->pluck('total_due', 'customer_id')->all();
        $received = DB::table('tbl_customer_due_receives')->where('company_id', $companyId)->where('outlet_id', $outletId)->where('del_status', 'Live')->groupBy('customer_id')->selectRaw('customer_id, COALESCE(SUM(amount), 0) AS total_rec')->pluck('total_rec', 'customer_id')->all();

        $rows = [];
        foreach ($customers as $c) {
            $balance = Money::sub((string) ($dues[(string) $c->id] ?? '0'), (string) ($received[(int) $c->id] ?? '0'), 2);
            $rows[] = [
                'customer_id' => (int) $c->id,
                'customer_name' => (string) $c->name,
                'net_due' => $balance,
            ];
        }

        return $this->pack('customer-due', 'Customer Due Report', ['Customer ID', 'Customer', 'Net Due'], $rows, ['customers' => count($rows)]);
    }

    private function loyaltyAvailable(int $companyId): array
    {
        $recs = DB::table('tbl_sales_details AS sd')
            ->join('tbl_sales AS s', 's.id', '=', 'sd.sales_id')
            ->join('tbl_customers AS c', function (JoinClause $join) use ($companyId): void {
                $join->on('c.id', '=', 's.customer_id')->where('c.company_id', $companyId);
            })
            ->where('s.company_id', $companyId)->where('s.del_status', 'Live')->where('sd.del_status', 'Live')
            ->groupBy('c.id', 'c.name')
            ->selectRaw('c.id AS customer_id, c.name AS customer_name, COALESCE(SUM(sd.loyalty_point_earn), 0) AS earned_points')
            ->get();

        $used = DB::table('tbl_sales')
            ->where('company_id', $companyId)->where('del_status', 'Live')
            ->groupBy('customer_id')
            ->selectRaw('customer_id, COALESCE(SUM(used_loyalty_point), 0) AS used_points')
            ->pluck('used_points', 'customer_id')
            ->all();

        $rows = [];
        foreach ($recs as $r) {
            $u = (float) ($used[(string) $r->customer_id] ?? 0);
            $rows[] = [
                'customer_id' => (int) $r->customer_id,
                'customer_name' => (string) $r->customer_name,
                'earned_points' => (float) $r->earned_points,
                'used_points' => $u,
                'available_points' => round((float) $r->earned_points - $u, 2),
            ];
        }

        return $this->pack('loyalty-available', 'Available Loyalty Points Report', ['Customer ID', 'Customer', 'Earned', 'Used', 'Available'], $rows, ['customers' => count($rows)]);
    }

    private function loyaltyUsage(int $companyId, int $outletId, string $from, string $to): array
    {
        $recs = DB::table('tbl_sales AS s')
            ->leftJoin('tbl_customers AS c', function (JoinClause $join) use ($companyId): void {
                $join->on('c.id', '=', 's.customer_id')->where('c.company_id', $companyId);
            })
            ->where('s.company_id', $companyId)->where('s.outlet_id', $outletId)->where('s.del_status', 'Live')
            ->whereBetween('s.sale_date', [$from, $to])
            ->where('s.used_loyalty_point', '>', 0)
            ->select('s.sale_no', 's.sale_date', 'c.name AS customer_name', 's.used_loyalty_point')
            ->orderBy('s.id')
            ->get();

        $rows = [];
        foreach ($recs as $r) {
            $rows[] = [
                'sale_no' => (string) $r->sale_no,
                'sale_date' => (string) $r->sale_date,
                'customer_name' => (string) ($r->customer_name ?? ''),
                'used_loyalty_point' => (float) $r->used_loyalty_point,
            ];
        }

        return $this->pack('loyalty-usage', 'Loyalty Usage Report', ['Sale No', 'Date', 'Customer', 'Points Used'], $rows, ['entries' => count($rows)]);
    }

    private function attendanceReport(int $companyId, string $from, string $to): array
    {
        $recs = DB::table('tbl_attendance AS a')
            ->leftJoin('tbl_users AS u', function (JoinClause $join) use ($companyId): void {
                $join->on('u.id', '=', 'a.employee_id')->where('u.company_id', $companyId);
            })
            ->where('a.company_id', $companyId)->where('a.del_status', 'Live')
            ->whereBetween('a.date', [$from, $to])
            ->select('a.id', 'a.reference_no', 'u.full_name AS employee_name', 'a.date', 'a.in_time', 'a.out_time')
            ->orderBy('a.id')
            ->get();

        $rows = [];
        foreach ($recs as $r) {
            $rows[] = [
                'id' => (int) $r->id,
                'reference_no' => (string) ($r->reference_no ?? ''),
                'employee_name' => (string) ($r->employee_name ?? ''),
                'date' => (string) $r->date,
                'in_time' => (string) ($r->in_time ?? ''),
                'out_time' => (string) ($r->out_time ?? ''),
            ];
        }

        return $this->pack('attendance', 'Attendance Report', ['ID', 'Reference', 'Employee', 'Date', 'In Time', 'Out Time'], $rows, ['entries' => count($rows)]);
    }

    private function auditLogReport(int $companyId, int $outletId, string $from, string $to): array
    {
        $recs = DB::table('tbl_audit_logs AS a')
            ->leftJoin('tbl_users AS u', function ($join) use ($companyId): void {
                $join->on('u.id', '=', 'a.user_id')
                    ->where('u.company_id', '=', $companyId);
            })
            ->where('a.outlet_id', $outletId)->where('a.del_status', 'Live')
            ->whereBetween('a.date', [$from, $to])
            ->select('a.id', 'u.full_name AS actor', 'a.event_title', 'a.date_time', 'a.details')
            ->orderByDesc('a.id')
            ->get();

        $rows = [];
        foreach ($recs as $r) {
            $rows[] = [
                'id' => (int) $r->id,
                'actor' => (string) ($r->actor ?? ''),
                'event_title' => (string) $r->event_title,
                'date_time' => (string) $r->date_time,
                'details' => (string) $r->details,
            ];
        }

        return $this->pack('audit-log', 'Audit Log Report', ['ID', 'Actor', 'Event', 'Timestamp', 'Details'], $rows, ['events' => count($rows)]);
    }

    private function transferReport(int $outletId, string $from, string $to): array
    {
        $recs = DB::table('tbl_transfer')
            ->where(static function ($q) use ($outletId): void {
                $q->where('from_outlet_id', $outletId)->orWhere('to_outlet_id', $outletId);
            })
            ->where('del_status', 'Live')
            ->whereBetween('date', [$from, $to])
            ->select('id', 'reference_no', 'date', 'from_outlet_id', 'to_outlet_id', 'status')
            ->orderByDesc('id')
            ->get();

        $rows = [];
        foreach ($recs as $r) {
            $rows[] = [
                'id' => (int) $r->id,
                'reference_no' => (string) $r->reference_no,
                'date' => (string) $r->date,
                'from_outlet_id' => (int) $r->from_outlet_id,
                'to_outlet_id' => (int) $r->to_outlet_id,
                'status' => match ((int) $r->status) {
                    1 => 'received',
                    3 => 'rejected',
                    default => 'in_transit',
                },
            ];
        }

        return $this->pack('transfer', 'Transfer Report', ['ID', 'Reference', 'Date', 'From Outlet', 'To Outlet', 'Status'], $rows, ['transfers' => count($rows)]);
    }

    private function productionReport(int $outletId, string $from, string $to): array
    {
        $recs = DB::table('tbl_production')
            ->where('outlet_id', $outletId)->where('del_status', 'Live')
            ->whereBetween('date', [$from, $to])
            ->select('id', 'reference_no', 'date', 'status')
            ->orderByDesc('id')
            ->get();

        $rows = [];
        foreach ($recs as $r) {
            $rows[] = [
                'id' => (int) $r->id,
                'reference_no' => (string) $r->reference_no,
                'date' => (string) $r->date,
                'status' => (int) $r->status === 1 ? 'finalized' : 'draft',
            ];
        }

        return $this->pack('production', 'Production Report', ['ID', 'Reference', 'Date', 'Status'], $rows, ['productions' => count($rows)]);
    }

    /**
     * @param  array<int, string>  $headers
     * @param  array<int, array<int|string, mixed>>  $rows
     * @param  array<string, mixed>  $summary
     * @return array{report: string, title: string, headers: array<int, string>, rows: array<int, array<int|string, mixed>>, summary: array<string, mixed>}
     */
    private function pack(string $report, string $title, array $headers, array $rows, array $summary): array
    {
        return [
            'report' => $report,
            'title' => $title,
            'headers' => $headers,
            'rows' => $rows,
            'summary' => $summary,
        ];
    }
}
