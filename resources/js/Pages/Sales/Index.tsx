import { Head, Link, router, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { MerchantShell } from '@/components/patterns/MerchantShell';
import { DataListPage, FormField } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { ActionButton } from '@/components/ui/button-group';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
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
import { apiRequest } from '@/lib/http';

interface SaleRow {
    id: number;
    sale_no: string;
    sale_date: string;
    order_type: number;
    order_status: number;
    customer_name: string;
    payment_method_display: string;
    total_payable: string;
    paid_amount: string;
    due_amount: string;
}

interface SaleDetailLine {
    sale_detail_id: number;
    menu_name: string;
    qty: number;
    unit_price: number;
    line_total: number;
}

interface SelectOption {
    id: string;
    name: string;
}

interface InvoicePayload {
    sale?: { sale_no?: string; sale_date?: string; total_payable?: string; paid_amount?: string; vat?: string };
    items?: Array<{ menu_name?: string; qty?: number; menu_price_with_discount?: string }>;
    company?: { business_name?: string; tax_registration_no?: string; currency?: string; invoice_footer?: string };
    outlet?: { outlet_name?: string; address?: string; phone?: string };
}

interface SharedProps {
    csrfToken: string;
    [key: string]: unknown;
}

export default function SalesIndex({
    currency,
    sales,
    detailsBySale,
    paymentOptions,
    canRefund,
    canVoid,
    canViewInvoice,
}: {
    currency: string;
    sales: SaleRow[];
    detailsBySale: Record<number, SaleDetailLine[]>;
    paymentOptions: SelectOption[];
    canRefund: boolean;
    canVoid: boolean;
    canViewInvoice: boolean;
}) {
    usePage<SharedProps>();
    const [search, setSearch] = useState('');
    const [statusMsg, setStatusMsg] = useState<{ tone: 'default' | 'destructive'; text: string } | null>(null);
    const [invoiceSale, setInvoiceSale] = useState<SaleRow | null>(null);
    const [invoiceData, setInvoiceData] = useState<InvoicePayload | null>(null);

    const [refundSale, setRefundSale] = useState<SaleRow | null>(null);
    const [refundQtyMap, setRefundQtyMap] = useState<Record<number, string>>({});
    const [refundPaymentId, setRefundPaymentId] = useState(paymentOptions[0]?.id ?? '');
    const [refundReason, setRefundReason] = useState('');

    const [voidSale, setVoidSale] = useState<SaleRow | null>(null);
    const [voidReason, setVoidReason] = useState('');
    const [busy, setBusy] = useState(false);

    const filtered = useMemo(() => {
        const q = search.trim().toLowerCase();
        if (!q) return sales;
        return sales.filter(
            (s) =>
                s.sale_no.toLowerCase().includes(q) ||
                s.customer_name.toLowerCase().includes(q) ||
                s.payment_method_display.toLowerCase().includes(q),
        );
    }, [sales, search]);

    const orderTypeLabel = (t: number) => (t === 2 ? 'Take Away' : t === 3 ? 'Delivery' : 'Dine In');

    const openInvoice = async (row: SaleRow) => {
        setInvoiceSale(row);
        setInvoiceData(null);
        setStatusMsg(null);
        try {
            const res = await apiRequest<{ data: InvoicePayload }>(`/api/v1/pos/sales/${row.id}/invoice`, { method: 'GET' });
            setInvoiceData(res.data);
        } catch (err) {
            setStatusMsg({ tone: 'destructive', text: err instanceof Error ? err.message : 'Unable to load invoice.' });
        }
    };

    const submitReprint = async (saleId: number) => {
        try {
            await apiRequest(`/api/v1/pos/sales/${saleId}/reprint`, {
                method: 'POST',
                body: JSON.stringify({ reason: 'Operator reprint from Sale List' }),
            });
            setStatusMsg({ tone: 'default', text: 'Reprint job queued for Print Bridge.' });
        } catch (err) {
            setStatusMsg({ tone: 'destructive', text: err instanceof Error ? err.message : 'Reprint failed.' });
        }
    };

    const openRefund = (row: SaleRow) => {
        setRefundSale(row);
        setRefundReason('');
        const initial: Record<number, string> = {};
        for (const d of detailsBySale[row.id] ?? []) {
            initial[d.sale_detail_id] = String(Math.max(1, Math.floor(d.qty)));
        }
        setRefundQtyMap(initial);
    };

    const submitRefund = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!refundSale) return;
        const lines = (detailsBySale[refundSale.id] ?? [])
            .map((d) => ({
                sale_detail_id: d.sale_detail_id,
                qty: Number(refundQtyMap[d.sale_detail_id] ?? 0),
            }))
            .filter((x) => x.qty > 0);
        if (lines.length === 0) {
            setStatusMsg({ tone: 'destructive', text: 'Specify at least 1 quantity to refund.' });
            return;
        }
        setBusy(true);
        try {
            await apiRequest(`/api/v1/pos/sales/${refundSale.id}/refund`, {
                method: 'POST',
                idempotencyKey: crypto.randomUUID(),
                body: JSON.stringify({
                    payment_method_id: Number(refundPaymentId),
                    reason: refundReason,
                    items: lines,
                }),
            });
            setRefundSale(null);
            setStatusMsg({ tone: 'default', text: `Refund processed for ${refundSale.sale_no}.` });
            router.reload();
        } catch (err) {
            setStatusMsg({ tone: 'destructive', text: err instanceof Error ? err.message : 'Refund failed.' });
        } finally {
            setBusy(false);
        }
    };

    const submitVoid = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!voidSale) return;
        setBusy(true);
        try {
            await apiRequest(`/api/v1/pos/sales/${voidSale.id}`, {
                method: 'DELETE',
                body: JSON.stringify({ reason: voidReason }),
            });
            setVoidSale(null);
            setStatusMsg({ tone: 'default', text: `Sale ${voidSale.sale_no} voided.` });
            router.reload();
        } catch (err) {
            setStatusMsg({ tone: 'destructive', text: err instanceof Error ? err.message : 'Unable to void sale.' });
        } finally {
            setBusy(false);
        }
    };

    return (
        <MerchantShell header="Sale List">
            <Head title="Sale List" />
            <div className="space-y-4">
                {statusMsg ? (
                    <Alert variant={statusMsg.tone}>
                        <AlertDescription>{statusMsg.text}</AlertDescription>
                    </Alert>
                ) : null}

                <DataListPage
                    title="Sale List"
                    subtitle="Completed outlet invoices, partial refunds, voids, and thermal reprints"
                    cardTitle={`Sales History (${filtered.length})`}
                    searchValue={search}
                    onSearchChange={setSearch}
                    searchPlaceholder="Filter invoice #, customer, method..."
                    actions={
                        <Button variant="default" size="sm" asChild>
                            <Link href="/pos">
                                <ZoloIcon name="pos" />
                                New POS Sale
                            </Link>
                        </Button>
                    }
                >
                    <Table id="sales-list-table">
                        <TableHeader>
                            <TableRow>
                                <TableHead>Sale No</TableHead>
                                <TableHead>Date</TableHead>
                                <TableHead>Type</TableHead>
                                <TableHead>Customer</TableHead>
                                <TableHead>Payment</TableHead>
                                <TableHead className="text-right">Total Payable</TableHead>
                                <TableHead className="text-right">Actions</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {filtered.length === 0 ? (
                                <TableRow>
                                    <TableCell colSpan={7} className="h-24 text-center text-muted-foreground">
                                        No sales found.
                                    </TableCell>
                                </TableRow>
                            ) : (
                                filtered.map((sale) => (
                                    <TableRow key={sale.id}>
                                        <TableCell className="font-mono text-xs font-semibold">{sale.sale_no}</TableCell>
                                        <TableCell className="font-mono text-xs">{sale.sale_date}</TableCell>
                                        <TableCell>
                                            <Badge variant="secondary">{orderTypeLabel(sale.order_type)}</Badge>
                                        </TableCell>
                                        <TableCell>{sale.customer_name}</TableCell>
                                        <TableCell className="text-xs text-muted-foreground">{sale.payment_method_display}</TableCell>
                                        <TableCell className="text-right font-mono font-semibold tabular-nums">
                                            {currency} {sale.total_payable}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <div className="inline-flex items-center justify-end gap-1.5">
                                                {canViewInvoice ? (
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() => void openInvoice(sale)}
                                                    >
                                                        Invoice
                                                    </Button>
                                                ) : null}
                                                {canRefund ? (
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() => openRefund(sale)}
                                                    >
                                                        Refund
                                                    </Button>
                                                ) : null}
                                                {canVoid ? (
                                                    <Button
                                                        type="button"
                                                        variant="destructive"
                                                        size="sm"
                                                        onClick={() => {
                                                            setVoidSale(sale);
                                                            setVoidReason('');
                                                        }}
                                                    >
                                                        Void
                                                    </Button>
                                                ) : null}
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </DataListPage>
            </div>

            <Dialog open={invoiceSale !== null} onOpenChange={(open) => !open && setInvoiceSale(null)}>
                <DialogContent className="max-w-lg">
                    <DialogHeader>
                        <DialogTitle>Invoice {invoiceSale?.sale_no}</DialogTitle>
                    </DialogHeader>
                    {invoiceData ? (
                        <div className="space-y-3 text-sm">
                            <div className="border-b border-border/60 pb-2 text-center">
                                <div className="font-bold">{invoiceData.company?.business_name}</div>
                                <div className="text-xs text-muted-foreground">
                                    {invoiceData.outlet?.outlet_name} — {invoiceData.outlet?.phone}
                                </div>
                            </div>
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Item</TableHead>
                                        <TableHead className="text-right">Qty</TableHead>
                                        <TableHead className="text-right">Total</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {(invoiceData.items ?? []).map((item, idx) => (
                                        <TableRow key={idx}>
                                            <TableCell>{item.menu_name}</TableCell>
                                            <TableCell className="text-right font-mono">{item.qty}</TableCell>
                                            <TableCell className="text-right font-mono">{item.menu_price_with_discount}</TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                            <div className="flex justify-between border-t border-border/60 pt-2 font-semibold">
                                <span>Total Payable</span>
                                <span className="font-mono">
                                    {invoiceData.company?.currency ?? currency} {invoiceData.sale?.total_payable ?? '0.00'}
                                </span>
                            </div>
                        </div>
                    ) : (
                        <p className="text-sm text-muted-foreground">Loading invoice...</p>
                    )}
                    <DialogFooter className="gap-2">
                        {invoiceSale ? (
                            <Button type="button" variant="outline" size="sm" onClick={() => void submitReprint(invoiceSale.id)}>
                                Queue Reprint
                            </Button>
                        ) : null}
                        <ActionButton type="button" size="sm" icon={<ZoloIcon name="print" />} onClick={() => window.print()}>
                            Print Browser Receipt
                        </ActionButton>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={refundSale !== null} onOpenChange={(open) => !open && setRefundSale(null)}>
                <DialogContent className="max-w-lg">
                    <DialogHeader>
                        <DialogTitle>Refund Items — {refundSale?.sale_no}</DialogTitle>
                    </DialogHeader>
                    <form onSubmit={submitRefund} className="space-y-4">
                        <div className="max-h-56 space-y-2 overflow-y-auto rounded-lg border border-border/60 p-3">
                            {(refundSale ? detailsBySale[refundSale.id] ?? [] : []).map((d) => (
                                <div key={d.sale_detail_id} className="flex items-center justify-between gap-2 text-xs">
                                    <span>
                                        {d.menu_name} (sold {d.qty})
                                    </span>
                                    <Input
                                        aria-label={`Refund qty for ${d.menu_name}`}
                                        type="number"
                                        min="0"
                                        max={Math.floor(d.qty)}
                                        className="w-20 font-mono"
                                        value={refundQtyMap[d.sale_detail_id] ?? '0'}
                                        onChange={(e) =>
                                            setRefundQtyMap((prev) => ({ ...prev, [d.sale_detail_id]: e.target.value }))
                                        }
                                    />
                                </div>
                            ))}
                        </div>
                        <FormField id="ref_pm" label="Refund Payment Method" required>
                            <NativeSelect id="ref_pm" value={refundPaymentId} onChange={(e) => setRefundPaymentId(e.target.value)}>
                                {paymentOptions.map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </FormField>
                        <FormField id="ref_reason" label="Refund Reason" required>
                            <Input
                                id="ref_reason"
                                required
                                maxLength={250}
                                value={refundReason}
                                onChange={(e) => setRefundReason(e.target.value)}
                            />
                        </FormField>
                        <DialogFooter>
                            <ActionButton type="submit" disabled={busy} icon={<ZoloIcon name="check" />}>
                                Issue Refund
                            </ActionButton>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={voidSale !== null} onOpenChange={(open) => !open && setVoidSale(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Void Sale {voidSale?.sale_no}</DialogTitle>
                    </DialogHeader>
                    <form onSubmit={submitVoid} className="space-y-4">
                        <FormField id="void_reason" label="Void Reason (audited)" required>
                            <Input
                                id="void_reason"
                                required
                                maxLength={250}
                                value={voidReason}
                                onChange={(e) => setVoidReason(e.target.value)}
                            />
                        </FormField>
                        <DialogFooter>
                            <Button type="button" variant="outline" size="sm" onClick={() => setVoidSale(null)}>
                                Cancel
                            </Button>
                            <Button type="submit" variant="destructive" size="sm" disabled={busy}>
                                Confirm Void
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </MerchantShell>
    );
}
