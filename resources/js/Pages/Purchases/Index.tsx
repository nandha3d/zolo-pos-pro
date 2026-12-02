import { Head, Link } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { MerchantShell } from '@/components/patterns/MerchantShell';
import { DataListPage, StatusBadge } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

interface PurchaseRow {
    id: number;
    reference_no?: string | null;
    date: string;
    supplier_name?: string | null;
    grand_total: string | number;
    paid: string | number;
    due: string | number;
}

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

export default function PurchasesIndex({
    purchases,
    links,
    canAdd,
    canViewDetails,
}: {
    purchases: PurchaseRow[];
    links: PaginationLink[];
    canAdd: boolean;
    canViewDetails: boolean;
}) {
    const [search, setSearch] = useState('');

    const filtered = useMemo(() => {
        const q = search.trim().toLowerCase();
        if (!q) {
            return purchases;
        }
        return purchases.filter(
            (p) =>
                (p.reference_no ?? String(p.id)).toLowerCase().includes(q) ||
                (p.supplier_name ?? '').toLowerCase().includes(q),
        );
    }, [purchases, search]);

    return (
        <MerchantShell header="Purchases">
            <Head title="Purchases" />
            <DataListPage
                title="Purchases"
                subtitle="Ingredient procurement invoices, stock receipts, and payable balances"
                cardTitle="Purchase History"
                searchValue={search}
                onSearchChange={setSearch}
                searchPlaceholder="Filter purchases by ref or supplier..."
                actions={
                    canAdd ? (
                        <Button size="sm" asChild>
                            <Link href="/purchases/create">
                                <ZoloIcon name="add" />
                                Record purchase
                            </Link>
                        </Button>
                    ) : null
                }
                footer={
                    links.length > 3 ? (
                        <div className="flex flex-wrap justify-end gap-1">
                            {links.map((link, idx) =>
                                link.url ? (
                                    <Button key={idx} variant={link.active ? 'default' : 'outline'} size="xs" asChild>
                                        <Link href={link.url}>{link.label.replace(/&laquo;|&raquo;/g, '').trim()}</Link>
                                    </Button>
                                ) : null,
                            )}
                        </div>
                    ) : null
                }
            >
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Reference</TableHead>
                            <TableHead>Date</TableHead>
                            <TableHead>Supplier</TableHead>
                            <TableHead className="text-right">Total</TableHead>
                            <TableHead className="text-right">Paid</TableHead>
                            <TableHead className="text-right">Due</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {filtered.length === 0 ? (
                            <TableRow>
                                <TableCell colSpan={6} className="py-8 text-center text-muted-foreground">
                                    No purchases recorded yet.
                                </TableCell>
                            </TableRow>
                        ) : (
                            filtered.map((purchase) => (
                                <TableRow key={purchase.id}>
                                    <TableCell className="font-mono font-semibold">
                                        {canViewDetails ? (
                                            <Button variant="link" size="xs" className="h-auto p-0" asChild>
                                                <Link href={`/purchases/${purchase.id}`}>
                                                    {purchase.reference_no || purchase.id}
                                                </Link>
                                            </Button>
                                        ) : (
                                            purchase.reference_no || purchase.id
                                        )}
                                    </TableCell>
                                    <TableCell>{purchase.date}</TableCell>
                                    <TableCell>{purchase.supplier_name ?? '—'}</TableCell>
                                    <TableCell className="text-right font-mono">{Number(purchase.grand_total).toFixed(2)}</TableCell>
                                    <TableCell className="text-right font-mono">{Number(purchase.paid).toFixed(2)}</TableCell>
                                    <TableCell className="text-right font-mono">
                                        {Number(purchase.due) > 0 ? (
                                            <StatusBadge tone="warning">{Number(purchase.due).toFixed(2)}</StatusBadge>
                                        ) : (
                                            Number(purchase.due).toFixed(2)
                                        )}
                                    </TableCell>
                                </TableRow>
                            ))
                        )}
                    </TableBody>
                </Table>
            </DataListPage>
        </MerchantShell>
    );
}
