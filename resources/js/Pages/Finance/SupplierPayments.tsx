import { Head, router, useForm } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { MerchantShell } from '@/components/patterns/MerchantShell';
import { ConfirmDangerDialog, FormField, PageHeader } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { ActionButton } from '@/components/ui/button-group';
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

interface PaymentRow {
    id: number;
    date: string;
    supplier_name?: string | null;
    payment_name?: string | null;
    amount: string | number;
    note?: string | null;
}

interface SelectOption {
    id: string;
    name: string;
}

export default function FinanceSupplierPayments({
    currency,
    payments,
    supplierOptions,
    paymentOptions,
    canAdd,
    canDelete,
}: {
    currency: string;
    payments: PaymentRow[];
    supplierOptions: SelectOption[];
    paymentOptions: SelectOption[];
    canAdd: boolean;
    canDelete: boolean;
}) {
    const [search, setSearch] = useState('');
    const form = useForm({
        supplier_id: supplierOptions[0]?.id ?? '',
        payment_id: paymentOptions[0]?.id ?? '',
        amount: '',
        note: '',
    });

    const filtered = useMemo(() => {
        const q = search.trim().toLowerCase();
        if (!q) return payments;
        return payments.filter(
            (p) =>
                (p.supplier_name ?? '').toLowerCase().includes(q) ||
                (p.note ?? '').toLowerCase().includes(q),
        );
    }, [payments, search]);

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post('/finance/supplier-payments', {
            onSuccess: () => form.setData({ ...form.data, amount: '', note: '' }),
        });
    };

    return (
        <MerchantShell header="Supplier Due Payments">
            <Head title="Supplier Due Payments" />
            <PageHeader
                title="Supplier Due Payments"
                subtitle="Record vendor balance settlements across outlet payment methods"
            />

            <div className="grid gap-6 lg:grid-cols-12">
                {canAdd ? (
                    <Card className="border-border/60 shadow-2xs lg:col-span-4">
                        <CardHeader className="border-b border-border/60 pb-4">
                            <CardTitle className="text-base font-semibold">Record Supplier Payment</CardTitle>
                        </CardHeader>
                        <CardContent className="pt-5">
                            <form onSubmit={handleSubmit} className="space-y-4">
                                <FormField id="sp_supplier" label="Supplier" required error={form.errors.supplier_id}>
                                    <NativeSelect
                                        id="sp_supplier"
                                        value={form.data.supplier_id}
                                        onChange={(e) => form.setData('supplier_id', e.target.value)}
                                    >
                                        {supplierOptions.map((s) => (
                                            <option key={s.id} value={s.id}>
                                                {s.name}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </FormField>
                                <FormField id="sp_payment" label="Payment Method" required error={form.errors.payment_id}>
                                    <NativeSelect
                                        id="sp_payment"
                                        value={form.data.payment_id}
                                        onChange={(e) => form.setData('payment_id', e.target.value)}
                                    >
                                        {paymentOptions.map((p) => (
                                            <option key={p.id} value={p.id}>
                                                {p.name}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </FormField>
                                <FormField id="sp_amount" label="Amount" required error={form.errors.amount}>
                                    <Input
                                        id="sp_amount"
                                        type="number"
                                        step="0.01"
                                        min="0.01"
                                        required
                                        value={form.data.amount}
                                        onChange={(e) => form.setData('amount', e.target.value)}
                                    />
                                </FormField>
                                <FormField id="sp_note" label="Note" error={form.errors.note}>
                                    <Input
                                        id="sp_note"
                                        maxLength={200}
                                        value={form.data.note}
                                        onChange={(e) => form.setData('note', e.target.value)}
                                    />
                                </FormField>
                                <ActionButton type="submit" disabled={form.processing} icon={<ZoloIcon name="check" />}>
                                    Save Payment
                                </ActionButton>
                            </form>
                        </CardContent>
                    </Card>
                ) : null}

                <Card className={`border-border/60 shadow-2xs ${canAdd ? 'lg:col-span-8' : 'lg:col-span-12'}`}>
                    <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-3 space-y-0 border-b border-border/60 pb-4">
                        <CardTitle className="text-base font-semibold">Payment Ledger ({filtered.length})</CardTitle>
                        <div className="w-full max-w-xs">
                            <Input
                                type="search"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Search supplier or note..."
                                aria-label="Search supplier payments"
                            />
                        </div>
                    </CardHeader>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Date</TableHead>
                                    <TableHead>Supplier</TableHead>
                                    <TableHead>Method</TableHead>
                                    <TableHead className="text-right">Amount</TableHead>
                                    <TableHead>Note</TableHead>
                                    <TableHead className="text-right">Actions</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {filtered.length === 0 ? (
                                    <TableRow>
                                        <TableCell colSpan={6} className="h-24 text-center text-muted-foreground">
                                            No supplier payments recorded.
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    filtered.map((row) => (
                                        <TableRow key={row.id}>
                                            <TableCell className="font-mono text-xs">{row.date}</TableCell>
                                            <TableCell className="font-medium">{row.supplier_name || '—'}</TableCell>
                                            <TableCell className="text-xs text-muted-foreground">{row.payment_name || '—'}</TableCell>
                                            <TableCell className="text-right font-mono tabular-nums font-semibold">
                                                {currency} {Number(row.amount ?? 0).toFixed(2)}
                                            </TableCell>
                                            <TableCell className="text-muted-foreground">{row.note || '—'}</TableCell>
                                            <TableCell className="text-right">
                                                {canDelete ? (
                                                    <ConfirmDangerDialog
                                                        triggerLabel="Reverse"
                                                        title="Reverse this supplier payment?"
                                                        description="Reversal marks the payment reversed with an immutable audit entry."
                                                        confirmLabel="Reverse Payment"
                                                        onConfirm={() => router.delete(`/finance/supplier-payments/${row.id}`)}
                                                    />
                                                ) : null}
                                            </TableCell>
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
