import { Head, router, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { MerchantShell, type SharedPageProps } from '@/components/patterns/MerchantShell';
import { PageHeader, StatusBadge } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DangerButton } from '@/components/ui/button-group';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

interface OutletInsight {
    id: number;
    outlet_name: string;
    outlet_code: string;
    phone: string;
    address: string;
    active_status: string;
    is_selected: boolean;
    today_sales: string;
    today_orders: number;
    running_orders: number;
    table_count: number;
    low_stock_count: number;
    register_open: boolean;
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

export default function HomeHub({
    currency = '₹',
    outlets = [],
    recentSales = [],
    canOpenPos = true,
    canOpenDashboard = true,
    canEditSettings = false,
}: {
    siteName?: string;
    currency?: string;
    activeOutletId?: number;
    outlets?: OutletInsight[];
    recentSales?: RecentSale[];
    canOpenPos?: boolean;
    canOpenDashboard?: boolean;
    canEditSettings?: boolean;
}) {
    const { props } = usePage<SharedPageProps>();
    const user = props.auth?.user;
    const [search, setSearch] = useState('');
    const [switchingId, setSwitchingId] = useState<number | null>(null);

    const displayName = user?.fullName || 'Operator';
    const initials = displayName
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((p) => p[0]?.toUpperCase() ?? '')
        .join('') || 'ZP';

    const filteredSales = useMemo(() => {
        const q = search.trim().toLowerCase();
        if (!q) return recentSales;
        return recentSales.filter(
            (s) =>
                s.sale_no.toLowerCase().includes(q) ||
                (s.customer_name ?? 'Walk-in Customer').toLowerCase().includes(q) ||
                String(s.sale_date).toLowerCase().includes(q),
        );
    }, [recentSales, search]);

    const handleSelectOutlet = (outletId: number) => {
        setSwitchingId(outletId);
        router.post(
            `/outlets/${outletId}/switch`,
            {},
            {
                preserveScroll: true,
                onFinish: () => setSwitchingId(null),
            },
        );
    };

    return (
        <MerchantShell header="Home & Outlet Selector">
            <Head title="Home — Outlets & Profile" />

            <PageHeader
                title="Home"
                subtitle="Select an active outlet to inspect live insights or launch POS"
                actions={
                    <div className="flex flex-wrap items-center gap-1.5">
                        {canOpenDashboard ? (
                            <Button variant="info" size="xs" asChild>
                                <a href="/dashboard">
                                    <ZoloIcon name="dashboard" />
                                    Dashboard
                                </a>
                            </Button>
                        ) : null}
                        {canOpenPos ? (
                            <Button variant="confirm" size="xs" asChild>
                                <a href="/pos">
                                    <ZoloIcon name="cart" />
                                    Open POS
                                </a>
                            </Button>
                        ) : null}
                    </div>
                }
            />

            {/* Authorized Outlets + Key Live Insights */}
            <section aria-label="Authorized Outlets" className="mb-6">
                <div className="mb-2.5 flex items-center justify-between">
                    <h2 className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                        Outlets ({outlets.length})
                    </h2>
                </div>

                {outlets.length === 0 ? (
                    <Card className="border-border/60 shadow-2xs">
                        <CardContent className="py-6 text-sm text-muted-foreground">
                            No active outlets are assigned to this operator yet.
                        </CardContent>
                    </Card>
                ) : (
                    <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                        {outlets.map((outlet) => (
                            <Card
                                key={outlet.id}
                                data-testid={`home-outlet-card-${outlet.id}`}
                                className={
                                    outlet.is_selected
                                        ? 'border-primary/70 bg-card shadow-xs'
                                        : 'border-border/60 bg-card shadow-2xs'
                                }
                            >
                                <CardHeader className="pb-2.5">
                                    <div className="flex items-start justify-between gap-2">
                                        <div className="min-w-0">
                                            <CardTitle className="truncate text-sm font-semibold">
                                                {outlet.outlet_name}
                                            </CardTitle>
                                            <CardDescription className="truncate text-xs">
                                                {outlet.outlet_code}
                                                {outlet.address ? ` · ${outlet.address}` : ''}
                                            </CardDescription>
                                        </div>
                                        <StatusBadge tone={outlet.is_selected ? 'live' : 'neutral'}>
                                            {outlet.is_selected ? 'Active Outlet' : 'Available'}
                                        </StatusBadge>
                                    </div>
                                </CardHeader>

                                <CardContent className="space-y-3 pt-0">
                                    <div className="grid grid-cols-2 gap-2 rounded-md border border-border/60 bg-muted/30 p-2.5 text-xs">
                                        <div>
                                            <div className="text-[11px] text-muted-foreground">Today Sales</div>
                                            <div className="font-mono text-sm font-bold">
                                                {currency}
                                                {Number(outlet.today_sales).toFixed(2)}
                                            </div>
                                        </div>
                                        <div>
                                            <div className="text-[11px] text-muted-foreground">Orders Today</div>
                                            <div className="font-mono text-sm font-bold">{outlet.today_orders}</div>
                                        </div>
                                        <div>
                                            <div className="text-[11px] text-muted-foreground">Running KOT</div>
                                            <div className="font-mono font-semibold">{outlet.running_orders}</div>
                                        </div>
                                        <div>
                                            <div className="text-[11px] text-muted-foreground">Tables · Low Stock</div>
                                            <div className="font-mono font-semibold">
                                                {outlet.table_count} · {outlet.low_stock_count}
                                            </div>
                                        </div>
                                    </div>

                                    <div className="flex flex-wrap items-center justify-between gap-1.5">
                                        <Badge variant={outlet.register_open ? 'secondary' : 'outline'} className="text-[11px]">
                                            Register: {outlet.register_open ? 'Open' : 'Closed'}
                                        </Badge>

                                        <div className="flex items-center gap-1.5">
                                            <Button
                                                type="button"
                                                size="xs"
                                                variant={outlet.is_selected ? 'soft-success' : 'default'}
                                                disabled={outlet.is_selected || switchingId === outlet.id}
                                                onClick={() => handleSelectOutlet(outlet.id)}
                                            >
                                                <ZoloIcon name={outlet.is_selected ? 'check' : 'outlets'} />
                                                {outlet.is_selected ? 'Selected' : 'Select Outlet'}
                                            </Button>
                                            {canOpenPos ? (
                                                <Button size="xs" variant="info" asChild>
                                                    <a href="/pos">POS</a>
                                                </Button>
                                            ) : null}
                                        </div>
                                    </div>
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}
            </section>

            {/* Profile Card + Recent Sales (mirrors CodeIgniter Home cleanly with compact buttons) */}
            <div className="grid gap-4 lg:grid-cols-12">
                <Card className="min-w-0 border-border/60 shadow-2xs lg:col-span-4">
                    <CardHeader className="border-b border-border/60 pb-3">
                        <div className="flex items-center gap-3">
                            <span className="inline-flex size-10 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-bold text-primary-foreground">
                                {initials}
                            </span>
                            <div className="min-w-0">
                                <CardTitle className="truncate text-sm font-semibold">{displayName}</CardTitle>
                                <CardDescription className="truncate text-xs">
                                    {user?.email} · {user?.designation || 'Staff'}
                                </CardDescription>
                            </div>
                        </div>
                    </CardHeader>

                    <CardContent className="space-y-2 pt-3">
                        <div className="grid grid-cols-2 gap-1.5">
                            {canEditSettings ? (
                                <Button variant="soft-purple" size="xs" className="justify-start" asChild>
                                    <a href="/settings">
                                        <ZoloIcon name="sliders" />
                                        Store Settings
                                    </a>
                                </Button>
                            ) : null}
                            {canOpenDashboard ? (
                                <Button variant="soft-info" size="xs" className="justify-start" asChild>
                                    <a href="/dashboard">
                                        <ZoloIcon name="dashboard" />
                                        Full Dashboard
                                    </a>
                                </Button>
                            ) : null}
                            <Button variant="soft-success" size="xs" className="justify-start" asChild>
                                <a href="/register">
                                    <ZoloIcon name="wallet" />
                                    Cash Register
                                </a>
                            </Button>
                            <Button variant="soft-warning" size="xs" className="justify-start" asChild>
                                <a href="/reports">
                                    <ZoloIcon name="reports" />
                                    Reports
                                </a>
                            </Button>
                        </div>

                        <form method="POST" action="/logout" className="pt-1">
                            <Input type="hidden" name="_token" value={props.csrfToken} />
                            <DangerButton
                                mode="soft"
                                type="submit"
                                size="xs"
                                className="w-full justify-center"
                                icon={<ZoloIcon name="logout" />}
                            >
                                Logout
                            </DangerButton>
                        </form>
                    </CardContent>
                </Card>

                <Card className="min-w-0 border-border/60 shadow-2xs lg:col-span-8">
                    <CardHeader className="flex flex-wrap items-center justify-between gap-2 border-b border-border/60 pb-3">
                        <CardTitle className="text-sm font-semibold">Recent Sales</CardTitle>
                        <div className="w-full sm:w-56">
                            <Input
                                type="search"
                                className="h-8 text-xs"
                                placeholder="Search sale # or customer..."
                                aria-label="Filter recent sales"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                            />
                        </div>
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
                                {filteredSales.length === 0 ? (
                                    <TableRow>
                                        <TableCell colSpan={7} className="py-8 text-center text-muted-foreground">
                                            No data available in table
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    filteredSales.map((sale, idx) => (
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
        </MerchantShell>
    );
}
