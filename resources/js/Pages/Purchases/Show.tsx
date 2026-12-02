import { Head, Link } from '@inertiajs/react';
import { MerchantShell } from '@/components/patterns/MerchantShell';
import { PageHeader, StatusBadge } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

interface PurchaseRecord {
    id: number;
    reference_no?: string | null;
    supplier_name?: string | null;
    date: string;
    subtotal: string | number;
    other: string | number;
    grand_total: string | number;
    paid: string | number;
    due: string | number;
    note?: string | null;
}

interface PurchaseLineRow {
    ingredient_id: number;
    ingredient_name?: string | null;
    quantity_amount: string | number;
    unit_price: string | number;
    total: string | number;
}

export default function PurchasesShow({
    purchase,
    items,
}: {
    purchase: PurchaseRecord;
    items: PurchaseLineRow[];
}) {
    const title = `Purchase ${purchase.reference_no || purchase.id}`;

    return (
        <MerchantShell header="Purchase details">
            <Head title={title} />
            <PageHeader
                title={title}
                subtitle={`Recorded ${purchase.date}`}
                actions={
                    <div className="flex items-center gap-2">
                        <Button variant="outline" size="sm" type="button" onClick={() => window.print()}>
                            <ZoloIcon name="printer" />
                            Print
                        </Button>
                        <Button variant="outline" size="sm" asChild>
                            <Link href="/purchases">
                                <ZoloIcon name="back" />
                                All purchases
                            </Link>
                        </Button>
                    </div>
                }
            />

            <div className="grid gap-6">
                <Card className="border-border/60 shadow-2xs">
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 border-b border-border/60 pb-4">
                        <CardTitle className="text-base font-semibold">Invoice Summary</CardTitle>
                        <StatusBadge tone={Number(purchase.due) > 0 ? 'warning' : 'live'}>
                            {Number(purchase.due) > 0 ? 'Partial Due' : 'Paid'}
                        </StatusBadge>
                    </CardHeader>
                    <CardContent className="pt-5">
                        <dl className="grid gap-4 sm:grid-cols-4">
                            <div>
                                <dt className="text-xs text-muted-foreground">Supplier</dt>
                                <dd className="mt-1 text-sm font-medium">{purchase.supplier_name ?? '—'}</dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">Date</dt>
                                <dd className="mt-1 text-sm">{purchase.date}</dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">Subtotal</dt>
                                <dd className="mt-1 font-mono text-sm">{Number(purchase.subtotal).toFixed(2)}</dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">Other charges</dt>
                                <dd className="mt-1 font-mono text-sm">{Number(purchase.other).toFixed(2)}</dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">Total</dt>
                                <dd className="mt-1 font-mono text-base font-semibold">{Number(purchase.grand_total).toFixed(2)}</dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">Paid</dt>
                                <dd className="mt-1 font-mono text-base">{Number(purchase.paid).toFixed(2)}</dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">Due</dt>
                                <dd className="mt-1 font-mono text-base font-semibold">{Number(purchase.due).toFixed(2)}</dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">Note</dt>
                                <dd className="mt-1 text-sm">{purchase.note || '—'}</dd>
                            </div>
                        </dl>
                    </CardContent>
                </Card>

                <Card className="border-border/60 shadow-2xs">
                    <CardHeader className="border-b border-border/60 pb-4">
                        <CardTitle className="text-base font-semibold">Line Items</CardTitle>
                    </CardHeader>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Ingredient</TableHead>
                                    <TableHead className="text-right">Quantity</TableHead>
                                    <TableHead className="text-right">Unit price</TableHead>
                                    <TableHead className="text-right">Total</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {items.map((item, idx) => (
                                    <TableRow key={idx}>
                                        <TableCell className="font-medium">
                                            {item.ingredient_name ?? item.ingredient_id}
                                        </TableCell>
                                        <TableCell className="text-right font-mono">{item.quantity_amount}</TableCell>
                                        <TableCell className="text-right font-mono">{item.unit_price}</TableCell>
                                        <TableCell className="text-right font-mono font-semibold">{item.total}</TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            </div>
        </MerchantShell>
    );
}
