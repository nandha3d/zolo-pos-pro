import { Head, usePage } from '@inertiajs/react';
import { MerchantShell, type SharedPageProps } from '@/components/patterns/MerchantShell';
import { PageHeader, StatusBadge } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { Button } from '@/components/ui/button';
import { ButtonGroup, DangerButton } from '@/components/ui/button-group';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { ProgressBar } from '@/components/patterns/ProgressBar';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

interface RecentSale {
    id: number;
    sale_no: string;
    total_payable: string | number;
    paid_amount: string | number;
    sale_date: string;
    total_items: number;
    customer_name: string | null;
}

interface TopMenu {
    name?: string;
    menu_name?: string;
    qty?: number;
    total_qty?: number;
    revenue?: string | number;
    total_amount?: string | number;
}

export default function DashboardIndex({
    siteName,
    currency,
    dailySummary,
    lowStockCount,
    topMenus,
    recentSales,
}: {
    siteName: string;
    currency: string;
    dailySummary: {
        total_sales?: string | number;
        sale_count?: number;
        total_vat?: string | number;
    };
    lowStockCount: number;
    topMenus: TopMenu[];
    recentSales: RecentSale[];
}) {
    const { props } = usePage<SharedPageProps>();
    const user = props.auth?.user;
    const displayName = user?.fullName || user?.email || 'User';
    const parts = displayName.trim().split(/\s+/);
    const initials = ((parts[0]?.[0] ?? 'Z') + (parts[1]?.[0] ?? parts[0]?.[1] ?? 'P')).toUpperCase();

    const maxMenuQty = Math.max(
        1,
        ...topMenus.map((m) => Number(m.qty ?? m.total_qty ?? 0)),
    );

    return (
        <MerchantShell header="Dashboard">
            <Head title={siteName || 'Dashboard'} />

            <div className="mb-4 flex flex-wrap items-center justify-between gap-2" role="navigation" aria-label="Operational Quick Screens">
                <ButtonGroup ariaLabel="Operational Quick Screens">
                    <Button variant="default" size="sm" asChild>
                        <a href="/dashboard">
                            <ZoloIcon name="dashboard" />
                            Dashboard
                        </a>
                    </Button>
                    <Button variant="outline" size="sm" asChild>
                        <a href="/pos">
                            <ZoloIcon name="cart" />
                            POS Screen
                        </a>
                    </Button>
                    <Button variant="outline" size="sm" asChild>
                        <a href="/waiter">
                            <ZoloIcon name="waiter" />
                            Waiter Screen
                        </a>
                    </Button>
                    <Button variant="outline" size="sm" asChild>
                        <a href="/kitchen">
                            <ZoloIcon name="kitchen" />
                            Kitchen Panel
                        </a>
                    </Button>
                </ButtonGroup>
            </div>

            <PageHeader
                title="Dashboard"
                subtitle="Operational summary from authoritative reports"
            />

            <div className="mb-6 grid gap-4 md:grid-cols-3">
                <Card className="border-border/60 shadow-2xs" data-testid="dashboard-total-sales">
                    <CardHeader className="pb-2">
                        <CardTitle className="text-xs font-medium text-muted-foreground uppercase">
                            Today&apos;s Sales
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <div className="font-mono text-2xl font-bold">
                            {currency}
                            {Number(dailySummary?.total_sales ?? 0).toFixed(2)}
                        </div>
                    </CardContent>
                </Card>

                <Card className="border-border/60 shadow-2xs" data-testid="dashboard-sale-count">
                    <CardHeader className="pb-2">
                        <CardTitle className="text-xs font-medium text-muted-foreground uppercase">
                            Transactions Today
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <div className="font-mono text-2xl font-bold">
                            {Number(dailySummary?.sale_count ?? 0)}
                        </div>
                    </CardContent>
                </Card>

                <Card className="border-border/60 shadow-2xs" data-testid="dashboard-low-stock">
                    <CardHeader className="pb-2">
                        <CardTitle className="text-xs font-medium text-muted-foreground uppercase">
                            Low Stock Alerts
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="flex items-center justify-between">
                        <div className="font-mono text-2xl font-bold">{lowStockCount}</div>
                        <StatusBadge tone={lowStockCount > 0 ? 'warning' : 'live'}>
                            {lowStockCount > 0 ? 'Restock Needed' : 'Healthy'}
                        </StatusBadge>
                    </CardContent>
                </Card>
            </div>

            <div className="mb-6 grid gap-6 lg:grid-cols-12">
                <Card className="min-w-0 border-border/60 shadow-2xs lg:col-span-4">
                    <CardHeader className="border-b border-border/60 pb-4">
                        <CardTitle className="text-base font-semibold">Operator Profile</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-4 pt-5">
                        <div className="flex items-center gap-3">
                            <span className="inline-flex size-10 items-center justify-center rounded-full bg-primary text-sm font-bold text-primary-foreground">
                                {initials}
                            </span>
                            <div className="min-w-0">
                                <div className="truncate font-semibold">{displayName}</div>
                                <div className="truncate text-xs text-muted-foreground">
                                    {user?.email} · {user?.designation}
                                </div>
                            </div>
                        </div>

                        <div className="grid gap-1.5">
                            <Button variant="ghost" size="sm" className="justify-start" asChild>
                                <a href="/settings">
                                    <ZoloIcon name="sliders" />
                                    Store &amp; Tax Settings
                                </a>
                            </Button>
                            <Button variant="ghost" size="sm" className="justify-start" asChild>
                                <a href="/reports">
                                    <ZoloIcon name="reports" />
                                    Reports Explorer
                                </a>
                            </Button>
                            <Button variant="ghost" size="sm" className="justify-start" asChild>
                                <a href="/register">
                                    <ZoloIcon name="wallet" />
                                    Cash Register Status
                                </a>
                            </Button>
                            <form method="POST" action="/logout" className="mt-2">
                                <Input type="hidden" name="_token" value={props.csrfToken} />
                                <DangerButton
                                    mode="soft"
                                    type="submit"
                                    className="w-full justify-center"
                                    icon={<ZoloIcon name="logout" />}
                                >
                                    Logout
                                </DangerButton>
                            </form>
                        </div>
                    </CardContent>
                </Card>

                <Card className="min-w-0 border-border/60 shadow-2xs lg:col-span-8">
                    <CardHeader className="border-b border-border/60 pb-4">
                        <CardTitle className="text-base font-semibold">Recent Sales</CardTitle>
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
                                        <TableCell colSpan={7} className="py-8 text-center text-muted-foreground">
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
            </div>

            <Card className="border-border/60 shadow-2xs">
                <CardHeader className="border-b border-border/60 pb-4">
                    <CardTitle className="text-base font-semibold">Top Selling Items (Authoritative Month Summary)</CardTitle>
                </CardHeader>
                <CardContent className="pt-5">
                    {topMenus.length === 0 ? (
                        <p className="text-sm text-muted-foreground">No menu sales data for this month yet.</p>
                    ) : (
                        <div className="space-y-3">
                            {topMenus.map((item, idx) => {
                                const label = item.name ?? item.menu_name ?? `Item #${idx + 1}`;
                                const qty = Number(item.qty ?? item.total_qty ?? 0);
                                const pct = Math.min(100, Math.round((qty / maxMenuQty) * 100));
                                return (
                                    <div key={`${label}-${idx}`} className="space-y-1">
                                        <div className="flex items-center justify-between text-sm">
                                            <span className="font-medium">{label}</span>
                                            <span className="font-mono text-xs text-muted-foreground">{qty} sold</span>
                                        </div>
                                        <ProgressBar percent={pct} />
                                    </div>
                                );
                            })}
                        </div>
                    )}
                </CardContent>
            </Card>
        </MerchantShell>
    );
}
