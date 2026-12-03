import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { MerchantShell, type SharedPageProps } from '@/components/patterns/MerchantShell';
import { PageHeader, StatusBadge } from '@/components/patterns/PageTemplates';
import { ProgressBar } from '@/components/patterns/ProgressBar';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { Button } from '@/components/ui/button';
import { ButtonGroup, ToggleButton } from '@/components/ui/button-group';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { cn } from '@/lib/utils';

interface OutletOption {
    id: number;
    name: string;
    code: string;
}

interface SeriesPoint {
    label: string;
    amount: string;
}

interface ComparisonItem {
    key: string;
    label: string;
    amount: string;
}

interface OrderTypeBreakdown {
    type: number;
    label: string;
    count: number;
    amount: string;
    sharePct: number;
}

interface LowStockRow {
    ingredient_id: number;
    code: string;
    name: string;
    stock: number | string;
    unit: string;
    alert_quantity: number | string;
}

interface TopFoodRow {
    food_menu_id?: number;
    menu_name?: string;
    name?: string;
    total_qty?: number | string;
    qty?: number | string;
    total_amount?: string;
}

interface TopCustomerRow {
    id: string;
    name: string;
    phone: string;
    amount: string;
}

interface DueRow {
    id: number | string;
    name: string;
    amount: string;
}

interface RecentSale {
    id: number;
    sale_no: string;
    total_payable: string | number;
    paid_amount: string | number;
    sale_date: string;
    total_items: number;
    customer_name: string | null;
}

interface QuickLink {
    label: string;
    href: string;
    icon: string;
    tone: string;
}

function SvgBarChart({
    points,
    ariaLabel,
    currency,
    barClassName = 'fill-primary/80 hover:fill-primary',
}: {
    points: { label: string; amount: string }[];
    ariaLabel: string;
    currency: string;
    barClassName?: string;
}) {
    const safePoints = points.length > 0 ? points : [{ label: '—', amount: '0' }];
    const numeric = safePoints.map((p) => Math.max(0, Number(p.amount || 0)));
    const maxVal = Math.max(1, ...numeric);
    const width = 640;
    const height = 170;
    const padX = 24;
    const padTop = 14;
    const padBottom = 26;
    const plotW = width - padX * 2;
    const plotH = height - padTop - padBottom;
    const step = plotW / safePoints.length;
    const barW = Math.max(8, Math.min(34, step * 0.58));

    return (
        <div className="space-y-2">
            <svg viewBox={`0 0 ${width} ${height}`} className="h-44 w-full overflow-visible" role="img" aria-label={ariaLabel}>
                {[0, 0.25, 0.5, 0.75, 1].map((tick) => {
                    const y = padTop + plotH * (1 - tick);
                    return (
                        <line
                            key={tick}
                            x1={padX}
                            x2={width - padX}
                            y1={y}
                            y2={y}
                            strokeWidth="1"
                            className="stroke-border/60"
                        />
                    );
                })}
                {safePoints.map((pt, idx) => {
                    const val = numeric[idx] ?? 0;
                    const barH = Math.max(val > 0 ? 4 : 2, (val / maxVal) * plotH);
                    const x = padX + step * idx + (step - barW) / 2;
                    const y = padTop + plotH - barH;
                    const showLabel = safePoints.length <= 12 || idx % Math.ceil(safePoints.length / 8) === 0 || idx === safePoints.length - 1;
                    return (
                        <g key={`${pt.label}-${idx}`}>
                            <rect x={x} y={y} width={barW} height={barH} rx="4" className={cn('transition-colors', barClassName)}>
                                <title>{`${pt.label}: ${currency}${val.toFixed(2)}`}</title>
                            </rect>
                            {showLabel ? (
                                <text
                                    x={x + barW / 2}
                                    y={height - 6}
                                    textAnchor="middle"
                                    className="fill-muted-foreground text-[10px]"
                                >
                                    {pt.label}
                                </text>
                            ) : null}
                        </g>
                    );
                })}
            </svg>
        </div>
    );
}

function quickLinkVariant(tone: string): 'soft-info' | 'soft-purple' | 'soft-warning' | 'soft-success' | 'soft-destructive' | 'confirm' | 'secondary' {
    switch (tone) {
        case 'confirm':
            return 'confirm';
        case 'purple':
            return 'soft-purple';
        case 'warning':
            return 'soft-warning';
        case 'success':
            return 'soft-success';
        case 'destructive':
            return 'soft-destructive';
        case 'secondary':
            return 'secondary';
        default:
            return 'soft-info';
    }
}

export default function DashboardIndex({
    currency = '₹',
    dailySummary,
    lowStockCount = 0,
    lowStockItems = [],
    topMenus = [],
    topCustomers = [],
    customerReceivables = [],
    totalReceivable = '0.00',
    supplierPayables = [],
    totalPayable = '0.00',
    recentSales = [],
    outlets = [],
    filters = { outletId: 1, startDate: '', endDate: '', granularity: 'day' },
    kpis = { dateLabel: '', revenue: '0.00', netProfit: '0.00', transactions: 0, customers: 0, averageReceipt: '0.00' },
    revenueSeries = [],
    orderTypes = [],
    operationalComparison = [],
    monthlyComparison = [],
    quickLinks = [],
}: {
    recentSalesHeading?: string;
    siteName?: string;
    currency?: string;
    dailySummary?: { total_sales?: string | number; orders_count?: number; sale_count?: number };
    lowStockCount?: number;
    lowStockItems?: LowStockRow[];
    topMenus?: TopFoodRow[];
    topCustomers?: TopCustomerRow[];
    customerReceivables?: DueRow[];
    totalReceivable?: string;
    supplierPayables?: DueRow[];
    totalPayable?: string;
    recentSales?: RecentSale[];
    outlets?: OutletOption[];
    filters?: { outletId: number; startDate: string; endDate: string; granularity: string };
    kpis?: {
        dateLabel: string;
        revenue: string;
        netProfit: string;
        transactions: number;
        customers: number;
        averageReceipt: string;
    };
    revenueSeries?: SeriesPoint[];
    orderTypes?: OrderTypeBreakdown[];
    operationalComparison?: ComparisonItem[];
    monthlyComparison?: SeriesPoint[];
    quickLinks?: QuickLink[];
}) {
    const { props } = usePage<SharedPageProps>();
    const [outletId, setOutletId] = useState(String(filters.outletId || (outlets[0]?.id ?? '')));
    const [startDate, setStartDate] = useState(filters.startDate);
    const [endDate, setEndDate] = useState(filters.endDate);
    const [granularity, setGranularity] = useState(filters.granularity || 'day');

    const applyFilters = (nextGranularity = granularity, nextOutlet = outletId) => {
        router.get(
            '/dashboard',
            {
                outlet_id: nextOutlet || undefined,
                start_date: startDate || undefined,
                end_date: endDate || undefined,
                granularity: nextGranularity,
            },
            { preserveScroll: true, preserveState: true },
        );
    };

    return (
        <MerchantShell header="Dashboard">
            <Head title="Dashboard" />

            <PageHeader
                title="Dashboard"
                subtitle="Outlet revenue, profit, inventory alerts, and operational analytics"
                actions={
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            applyFilters();
                        }}
                        className="flex flex-wrap items-center gap-1.5"
                    >
                        {outlets.length > 0 ? (
                            <NativeSelect
                                aria-label="Dashboard Outlet"
                                className="h-8 w-44 text-xs"
                                value={outletId}
                                onChange={(e) => {
                                    setOutletId(e.target.value);
                                    applyFilters(granularity, e.target.value);
                                }}
                            >
                                {outlets.map((o) => (
                                    <option key={o.id} value={String(o.id)}>
                                        {o.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        ) : null}
                        <Input
                            type="date"
                            aria-label="Start Date"
                            className="h-8 w-36 text-xs"
                            value={startDate}
                            onChange={(e) => setStartDate(e.target.value)}
                        />
                        <Input
                            type="date"
                            aria-label="End Date"
                            className="h-8 w-36 text-xs"
                            value={endDate}
                            onChange={(e) => setEndDate(e.target.value)}
                        />
                        <Button type="submit" variant="info" size="xs">
                            <ZoloIcon name="search" />
                            Apply
                        </Button>
                        <Button variant="confirm" size="xs" asChild>
                            <a href="/pos">
                                <ZoloIcon name="cart" />
                                POS
                            </a>
                        </Button>
                    </form>
                }
            />

            {/* 6 KPI Summary Cards (Image 3 parity + preserved dashboard testids) */}
            <div className="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
                <Card className="min-w-0 border-border/60 shadow-2xs">
                    <CardHeader className="flex flex-row items-center justify-between pb-1.5">
                        <CardTitle className="text-xs font-medium text-muted-foreground">Period Start</CardTitle>
                        <span className="rounded-md bg-info/10 p-1.5 text-info">
                            <ZoloIcon name="calendar" className="size-3.5" />
                        </span>
                    </CardHeader>
                    <CardContent>
                        <div className="text-base font-bold">{kpis.dateLabel || 'Today'}</div>
                    </CardContent>
                </Card>

                <Card className="min-w-0 border-border/60 shadow-2xs" data-testid="dashboard-total-sales">
                    <CardHeader className="flex flex-row items-center justify-between pb-1.5">
                        <CardTitle className="text-xs font-medium text-muted-foreground">Revenue</CardTitle>
                        <span className="rounded-md bg-warning/10 p-1.5 text-warning">
                            <ZoloIcon name="wallet" className="size-3.5" />
                        </span>
                    </CardHeader>
                    <CardContent>
                        <div className="font-mono text-lg font-bold">
                            {currency}
                            {Number(kpis.revenue || dailySummary?.total_sales || 0).toFixed(2)}
                        </div>
                    </CardContent>
                </Card>

                <Card className="min-w-0 border-border/60 shadow-2xs">
                    <CardHeader className="flex flex-row items-center justify-between pb-1.5">
                        <CardTitle className="text-xs font-medium text-muted-foreground">Net Profit</CardTitle>
                        <span className="rounded-md bg-success/10 p-1.5 text-success">
                            <ZoloIcon name="reports" className="size-3.5" />
                        </span>
                    </CardHeader>
                    <CardContent>
                        <div className="font-mono text-lg font-bold">
                            {currency}
                            {Number(kpis.netProfit || 0).toFixed(2)}
                        </div>
                    </CardContent>
                </Card>

                <Card className="min-w-0 border-border/60 shadow-2xs" data-testid="dashboard-sale-count">
                    <CardHeader className="flex flex-row items-center justify-between pb-1.5">
                        <CardTitle className="text-xs font-medium text-muted-foreground">Transactions</CardTitle>
                        <span className="rounded-md bg-destructive/10 p-1.5 text-destructive">
                            <ZoloIcon name="sales" className="size-3.5" />
                        </span>
                    </CardHeader>
                    <CardContent>
                        <div className="font-mono text-lg font-bold">{kpis.transactions}</div>
                    </CardContent>
                </Card>

                <Card className="min-w-0 border-border/60 shadow-2xs">
                    <CardHeader className="flex flex-row items-center justify-between pb-1.5">
                        <CardTitle className="text-xs font-medium text-muted-foreground">Customers</CardTitle>
                        <span className="rounded-md bg-info/10 p-1.5 text-info">
                            <ZoloIcon name="users" className="size-3.5" />
                        </span>
                    </CardHeader>
                    <CardContent>
                        <div className="font-mono text-lg font-bold">{kpis.customers}</div>
                    </CardContent>
                </Card>

                <Card className="min-w-0 border-border/60 shadow-2xs" data-testid="dashboard-low-stock">
                    <CardHeader className="flex flex-row items-center justify-between pb-1.5">
                        <CardTitle className="text-xs font-medium text-muted-foreground">Avg Receipt · Alerts</CardTitle>
                        <span className="rounded-md bg-purple/10 p-1.5 text-purple">
                            <ZoloIcon name="receipt" className="size-3.5" />
                        </span>
                    </CardHeader>
                    <CardContent className="flex items-center justify-between gap-2">
                        <div className="font-mono text-base font-bold">
                            {currency}
                            {Number(kpis.averageReceipt || 0).toFixed(2)}
                        </div>
                        <StatusBadge tone={lowStockCount > 0 ? 'warning' : 'live'}>
                            {lowStockCount} Alert
                        </StatusBadge>
                    </CardContent>
                </Card>
            </div>

            {/* Revenue Trend Chart (Day | Week | Month) */}
            <Card className="mb-4 min-w-0 border-border/60 shadow-2xs">
                <CardHeader className="flex flex-wrap items-center justify-between gap-2 border-b border-border/60 pb-3">
                    <CardTitle className="text-sm font-semibold">Revenue Trend</CardTitle>
                    <ButtonGroup ariaLabel="Revenue Chart Granularity">
                        {(['day', 'week', 'month'] as const).map((g) => (
                            <ToggleButton
                                key={g}
                                size="xs"
                                pressed={granularity === g}
                                onClick={() => {
                                    setGranularity(g);
                                    applyFilters(g);
                                }}
                            >
                                {g === 'day' ? 'Day' : g === 'week' ? 'Week' : 'Month'}
                            </ToggleButton>
                        ))}
                    </ButtonGroup>
                </CardHeader>
                <CardContent className="pt-4">
                    <SvgBarChart
                        points={revenueSeries}
                        ariaLabel="Revenue Trend Chart"
                        currency={currency}
                        barClassName="fill-primary/85 hover:fill-primary"
                    />
                </CardContent>
            </Card>

            {/* Quick Links & Dine In / Take Away / Delivery (Image 4) */}
            <div className="mb-4 grid gap-4 lg:grid-cols-12">
                <Card className="min-w-0 border-border/60 shadow-2xs lg:col-span-6">
                    <CardHeader className="border-b border-border/60 pb-3">
                        <CardTitle className="text-sm font-semibold">Quick Links</CardTitle>
                    </CardHeader>
                    <CardContent className="pt-3">
                        <div className="grid grid-cols-2 gap-1.5 sm:grid-cols-3">
                            {quickLinks.map((ql) => (
                                <Button
                                    key={ql.href}
                                    variant={quickLinkVariant(ql.tone)}
                                    size="xs"
                                    className="justify-start truncate"
                                    asChild
                                >
                                    <a href={ql.href}>
                                        <ZoloIcon name={ql.icon} />
                                        <span className="truncate">{ql.label}</span>
                                    </a>
                                </Button>
                            ))}
                        </div>
                    </CardContent>
                </Card>

                <Card className="min-w-0 border-border/60 shadow-2xs lg:col-span-6">
                    <CardHeader className="border-b border-border/60 pb-3">
                        <CardTitle className="text-sm font-semibold">Dine In / Take Away / Delivery</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-3 pt-4">
                        {orderTypes.map((ot) => (
                            <div key={ot.type} className="space-y-1">
                                <div className="flex items-center justify-between text-xs">
                                    <span className="font-medium">
                                        {ot.label} ({ot.count} orders)
                                    </span>
                                    <span className="font-mono font-semibold">
                                        {currency}
                                        {Number(ot.amount).toFixed(2)} · {ot.sharePct}%
                                    </span>
                                </div>
                                <ProgressBar percent={ot.sharePct} label={`${ot.label} share`} />
                            </div>
                        ))}
                    </CardContent>
                </Card>
            </div>

            {/* Operational Comparison & Low Stock Alerts (Image 4) */}
            <div className="mb-4 grid gap-4 lg:grid-cols-12">
                <Card className="min-w-0 border-border/60 shadow-2xs lg:col-span-6">
                    <CardHeader className="border-b border-border/60 pb-3">
                        <CardTitle className="text-sm font-semibold">Operational Comparison</CardTitle>
                    </CardHeader>
                    <CardContent className="pt-4">
                        <SvgBarChart
                            points={operationalComparison.map((c) => ({ label: c.label, amount: c.amount }))}
                            ariaLabel="Operational Comparison Chart"
                            currency={currency}
                            barClassName="fill-info/80 hover:fill-info"
                        />
                    </CardContent>
                </Card>

                <Card className="min-w-0 border-border/60 shadow-2xs lg:col-span-6">
                    <CardHeader className="flex flex-row items-center justify-between border-b border-border/60 pb-3">
                        <CardTitle className="text-sm font-semibold">
                            Low Stock Alerts ({lowStockCount})
                        </CardTitle>
                        <Button variant="soft-warning" size="xs" asChild>
                            <a href="/inventory">View Stock</a>
                        </Button>
                    </CardHeader>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Ingredient Name</TableHead>
                                    <TableHead className="text-right">Current Stock</TableHead>
                                    <TableHead className="text-right">Alert Qty</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {lowStockItems.length === 0 ? (
                                    <TableRow>
                                        <TableCell colSpan={3} className="py-6 text-center text-muted-foreground">
                                            All ingredients are above alert levels.
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    lowStockItems.map((ing) => (
                                        <TableRow key={ing.ingredient_id}>
                                            <TableCell className="font-medium">{ing.name}</TableCell>
                                            <TableCell className="text-right font-mono">
                                                {ing.stock} {ing.unit}
                                            </TableCell>
                                            <TableCell className="text-right font-mono text-muted-foreground">
                                                {ing.alert_quantity}
                                            </TableCell>
                                        </TableRow>
                                    ))
                                )}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            </div>

            {/* Top 10 Food Items & Top 10 Customers (Image 4/5) */}
            <div className="mb-4 grid gap-4 lg:grid-cols-12">
                <Card className="min-w-0 border-border/60 shadow-2xs lg:col-span-6">
                    <CardHeader className="border-b border-border/60 pb-3">
                        <CardTitle className="text-sm font-semibold">Top 10 Food Items</CardTitle>
                    </CardHeader>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>SN</TableHead>
                                    <TableHead>Food Name</TableHead>
                                    <TableHead className="text-right">Count</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {topMenus.length === 0 ? (
                                    <TableRow>
                                        <TableCell colSpan={3} className="py-6 text-center text-muted-foreground">
                                            No food sales recorded in this period.
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    topMenus.map((item, idx) => (
                                        <TableRow key={`${item.food_menu_id ?? idx}`}>
                                            <TableCell>{idx + 1}</TableCell>
                                            <TableCell className="font-medium">{item.menu_name ?? item.name}</TableCell>
                                            <TableCell className="text-right font-mono">
                                                {Number(item.total_qty ?? item.qty ?? 0)}
                                            </TableCell>
                                        </TableRow>
                                    ))
                                )}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>

                <Card className="min-w-0 border-border/60 shadow-2xs lg:col-span-6">
                    <CardHeader className="border-b border-border/60 pb-3">
                        <CardTitle className="text-sm font-semibold">Top 10 Customers</CardTitle>
                    </CardHeader>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>SN</TableHead>
                                    <TableHead>Customer Name (Phone)</TableHead>
                                    <TableHead className="text-right">Sale Amount</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {topCustomers.length === 0 ? (
                                    <TableRow>
                                        <TableCell colSpan={3} className="py-6 text-center text-muted-foreground">
                                            No customer sales recorded in this period.
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    topCustomers.map((c, idx) => (
                                        <TableRow key={`${c.id}-${idx}`}>
                                            <TableCell>{idx + 1}</TableCell>
                                            <TableCell className="font-medium">
                                                {c.name}
                                                {c.phone ? ` (${c.phone})` : ''}
                                            </TableCell>
                                            <TableCell className="text-right font-mono">
                                                {currency}
                                                {Number(c.amount).toFixed(2)}
                                            </TableCell>
                                        </TableRow>
                                    ))
                                )}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            </div>

            {/* Customer Receivables & Supplier Payables (Image 5) */}
            <div className="mb-4 grid gap-4 lg:grid-cols-12">
                <Card className="min-w-0 border-border/60 shadow-2xs lg:col-span-6">
                    <CardHeader className="flex flex-row items-center justify-between border-b border-border/60 pb-3">
                        <CardTitle className="text-sm font-semibold">Customer Receivables</CardTitle>
                        <span className="font-mono text-xs font-bold text-success">
                            Total: {currency}
                            {Number(totalReceivable).toFixed(2)}
                        </span>
                    </CardHeader>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>SN</TableHead>
                                    <TableHead>Customer Name</TableHead>
                                    <TableHead className="text-right">Due Amount</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {customerReceivables.length === 0 ? (
                                    <TableRow>
                                        <TableCell colSpan={3} className="py-6 text-center text-muted-foreground">
                                            No pending customer receivables.
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    customerReceivables.map((row, idx) => (
                                        <TableRow key={row.id}>
                                            <TableCell>{idx + 1}</TableCell>
                                            <TableCell>{row.name}</TableCell>
                                            <TableCell className="text-right font-mono">
                                                {currency}
                                                {Number(row.amount).toFixed(2)}
                                            </TableCell>
                                        </TableRow>
                                    ))
                                )}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>

                <Card className="min-w-0 border-border/60 shadow-2xs lg:col-span-6">
                    <CardHeader className="flex flex-row items-center justify-between border-b border-border/60 pb-3">
                        <CardTitle className="text-sm font-semibold">Supplier Payables</CardTitle>
                        <span className="font-mono text-xs font-bold text-warning">
                            Total: {currency}
                            {Number(totalPayable).toFixed(2)}
                        </span>
                    </CardHeader>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>SN</TableHead>
                                    <TableHead>Supplier Name</TableHead>
                                    <TableHead className="text-right">Due Amount</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {supplierPayables.length === 0 ? (
                                    <TableRow>
                                        <TableCell colSpan={3} className="py-6 text-center text-muted-foreground">
                                            No pending supplier payables.
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    supplierPayables.map((row, idx) => (
                                        <TableRow key={row.id}>
                                            <TableCell>{idx + 1}</TableCell>
                                            <TableCell>{row.name}</TableCell>
                                            <TableCell className="text-right font-mono">
                                                {currency}
                                                {Number(row.amount).toFixed(2)}
                                            </TableCell>
                                        </TableRow>
                                    ))
                                )}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            </div>

            {/* Monthly Sale Comparison (Last 12 Months) (Image 5) */}
            <Card className="mb-4 min-w-0 border-border/60 shadow-2xs">
                <CardHeader className="border-b border-border/60 pb-3">
                    <CardTitle className="text-sm font-semibold">Monthly Sale Comparison (Paid — Last 12 Months)</CardTitle>
                </CardHeader>
                <CardContent className="pt-4">
                    <SvgBarChart
                        points={monthlyComparison}
                        ariaLabel="Monthly Sale Comparison Chart"
                        currency={currency}
                        barClassName="fill-purple/75 hover:fill-purple"
                    />
                </CardContent>
            </Card>

            {/* Recent Sales + Sign Out Compatibility */}
            <Card className="min-w-0 border-border/60 shadow-2xs">
                <CardHeader className="flex flex-wrap items-center justify-between gap-2 border-b border-border/60 pb-3">
                    <CardTitle className="text-sm font-semibold">Recent Sales</CardTitle>
                    <form method="POST" action="/logout" className="inline-flex">
                        <Input type="hidden" name="_token" value={props.csrfToken} />
                        <Button variant="soft-destructive" size="xs" type="submit">
                            <ZoloIcon name="logout" />
                            Logout
                        </Button>
                    </form>
                </CardHeader>
                <CardContent className="p-0">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>SN</TableHead>
                                <TableHead>Sale No</TableHead>
                                <TableHead>Customer</TableHead>
                                <TableHead>Items</TableHead>
                                <TableHead className="text-right">Total Payable</TableHead>
                                <TableHead className="text-right">Paid Amount</TableHead>
                                <TableHead>Sale Date</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {recentSales.length === 0 ? (
                                <TableRow>
                                    <TableCell colSpan={7} className="py-6 text-center text-muted-foreground">
                                        No sales recorded yet.
                                    </TableCell>
                                </TableRow>
                            ) : (
                                recentSales.map((sale, idx) => (
                                    <TableRow key={sale.id}>
                                        <TableCell>{idx + 1}</TableCell>
                                        <TableCell className="font-mono font-semibold">{sale.sale_no}</TableCell>
                                        <TableCell>{sale.customer_name ?? 'Walk-in Customer'}</TableCell>
                                        <TableCell>{Number(sale.total_items ?? 0)}</TableCell>
                                        <TableCell className="text-right font-mono">
                                            {currency}
                                            {Number(sale.total_payable).toFixed(2)}
                                        </TableCell>
                                        <TableCell className="text-right font-mono">
                                            {currency}
                                            {Number(sale.paid_amount).toFixed(2)}
                                        </TableCell>
                                        <TableCell>{sale.sale_date}</TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>
        </MerchantShell>
    );
}
