import { Head, Link } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { MerchantShell } from '@/components/patterns/MerchantShell';
import { DataListPage } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { ButtonGroup } from '@/components/ui/button-group';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { NativeSelect } from '@/components/ui/native-select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

interface StockRow {
    ingredient_id: number;
    code: string;
    name: string;
    category_name?: string | null;
    consumption_unit?: string | null;
    purchase_unit?: string | null;
    conversion_rate: number;
    alert_quantity: number;
    consumption_unit_stock: number;
    purchase_unit_stock: number;
    low_stock_alert: boolean;
}

export default function InventoryStockOverview({
    stockRows,
    categories,
    canPurchase,
    canAdjust,
}: {
    stockRows: StockRow[];
    categories: string[];
    canPurchase: boolean;
    canAdjust: boolean;
}) {
    const [search, setSearch] = useState('');
    const [category, setCategory] = useState('');
    const [lowOnly, setLowOnly] = useState(false);

    const filtered = useMemo(() => {
        const needle = search.trim().toLowerCase();
        return stockRows.filter((row) => {
            if (category && row.category_name !== category) return false;
            if (lowOnly && !row.low_stock_alert) return false;
            if (!needle) return true;
            return (
                row.name.toLowerCase().includes(needle) ||
                row.code.toLowerCase().includes(needle) ||
                (row.category_name ?? '').toLowerCase().includes(needle)
            );
        });
    }, [stockRows, category, lowOnly, search]);

    const lowCount = useMemo(() => stockRows.filter((r) => r.low_stock_alert).length, [stockRows]);

    return (
        <MerchantShell header="Inventory">
            <Head title="Inventory" />
            <div className="space-y-6">
                <div className="grid gap-4 sm:grid-cols-3">
                    <Card className="border-border/60 shadow-2xs">
                        <CardHeader className="pb-2">
                            <CardTitle className="text-xs font-medium uppercase tracking-wide text-muted-foreground">
                                Tracked Ingredients
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="font-mono text-2xl font-semibold tabular-nums">{stockRows.length}</div>
                        </CardContent>
                    </Card>
                    <Card className="border-border/60 shadow-2xs">
                        <CardHeader className="pb-2">
                            <CardTitle className="text-xs font-medium uppercase tracking-wide text-muted-foreground">
                                Low Stock Alerts
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="font-mono text-2xl font-semibold tabular-nums">{lowCount}</div>
                        </CardContent>
                    </Card>
                    <Card className="border-border/60 shadow-2xs">
                        <CardHeader className="pb-2">
                            <CardTitle className="text-xs font-medium uppercase tracking-wide text-muted-foreground">
                                Healthy Items
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="font-mono text-2xl font-semibold tabular-nums">
                                {stockRows.length - lowCount}
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <DataListPage
                    title="Inventory"
                    subtitle="Live outlet stock balances by consumption and purchase units"
                    cardTitle={`Stock Ledger (${filtered.length})`}
                    searchValue={search}
                    onSearchChange={setSearch}
                    searchPlaceholder="Filter code or ingredient..."
                    actions={
                        <div className="flex flex-wrap items-center gap-2">
                            <NativeSelect
                                aria-label="Filter category"
                                value={category}
                                onChange={(e) => setCategory(e.target.value)}
                            >
                                <option value="">All Categories</option>
                                {categories.map((cat) => (
                                    <option key={cat} value={cat}>
                                        {cat}
                                    </option>
                                ))}
                            </NativeSelect>
                            <Button
                                type="button"
                                variant={lowOnly ? 'default' : 'outline'}
                                size="sm"
                                onClick={() => setLowOnly((v) => !v)}
                            >
                                {lowOnly ? 'Showing Low Stock' : 'Low Stock Only'}
                            </Button>
                            <ButtonGroup>
                                {canAdjust ? (
                                    <Button variant="outline" size="sm" asChild>
                                        <Link href="/inventory/adjustments">
                                            <ZoloIcon name="edit" />
                                            Adjustments
                                        </Link>
                                    </Button>
                                ) : null}
                                {canPurchase ? (
                                    <Button variant="default" size="sm" asChild>
                                        <Link href="/purchases/create">
                                            <ZoloIcon name="add" />
                                            New Purchase
                                        </Link>
                                    </Button>
                                ) : null}
                            </ButtonGroup>
                        </div>
                    }
                >
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Code</TableHead>
                                <TableHead>Ingredient</TableHead>
                                <TableHead>Category</TableHead>
                                <TableHead className="text-right">Consumption Balance</TableHead>
                                <TableHead className="text-right">Purchase Balance</TableHead>
                                <TableHead className="text-right">Alert Threshold</TableHead>
                                <TableHead>Status</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {filtered.length === 0 ? (
                                <TableRow>
                                    <TableCell colSpan={7} className="h-24 text-center text-muted-foreground">
                                        No matching stock records.
                                    </TableCell>
                                </TableRow>
                            ) : (
                                filtered.map((row) => (
                                    <TableRow key={row.ingredient_id}>
                                        <TableCell className="font-mono text-xs">{row.code}</TableCell>
                                        <TableCell className="font-medium">{row.name}</TableCell>
                                        <TableCell className="text-muted-foreground">{row.category_name || '—'}</TableCell>
                                        <TableCell className="text-right font-mono tabular-nums">
                                            {row.consumption_unit_stock.toFixed(2)} {row.consumption_unit ?? ''}
                                        </TableCell>
                                        <TableCell className="text-right font-mono tabular-nums text-muted-foreground">
                                            {row.purchase_unit_stock.toFixed(2)} {row.purchase_unit ?? ''}
                                        </TableCell>
                                        <TableCell className="text-right font-mono tabular-nums">
                                            {row.alert_quantity.toFixed(2)}
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant={row.low_stock_alert ? 'destructive' : 'default'}>
                                                {row.low_stock_alert ? 'Low Stock' : 'In Stock'}
                                            </Badge>
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </DataListPage>
            </div>
        </MerchantShell>
    );
}
