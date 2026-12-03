import { Head, router, useForm } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { MerchantShell } from '@/components/patterns/MerchantShell';
import { ConfirmDangerDialog, FormField, PageHeader, StatusBadge } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { ActionButton } from '@/components/ui/button-group';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

interface DueRow {
    id: number;
    reference_no: string;
    only_date: string;
    customer_name: string | null;
    amount: string | number;
    note: string;
}

interface SelectOption {
    id: string;
    name: string;
}

export default function CustomerDues({
    dues,
    customerOptions,
    paymentOptions,
    canAdd,
    canDelete,
    currency,
}: {
    dues: DueRow[];
    customerOptions: SelectOption[];
    paymentOptions: SelectOption[];
    canAdd: boolean;
    canDelete: boolean;
    currency: string;
}) {
    const [search, setSearch] = useState('');
    const form = useForm({
        customer_id: customerOptions[0]?.id ?? '',
        payment_id: paymentOptions[0]?.id ?? '',
        amount: '',
        note: '',
    });

    const filtered = useMemo(() => {
        const q = search.trim().toLowerCase();
        if (!q) {
            return dues;
        }
        return dues.filter(
            (d) =>
                d.reference_no.toLowerCase().includes(q) ||
                (d.customer_name ?? '').toLowerCase().includes(q) ||
                (d.note ?? '').toLowerCase().includes(q),
        );
    }, [dues, search]);

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post('/finance/customer-dues', {
            onSuccess: () => {
                form.setData('amount', '');
                form.setData('note', '');
            },
        });
    };

    return (
        <MerchantShell header="Customer Due Receives">
            <Head title="Customer Due Receive" />
            <PageHeader
                title="Customer Due Receive"
                subtitle="Collect outstanding customer balances with atomic receipt references"
            />

            <div className="grid gap-6 lg:grid-cols-12">
                {canAdd ? (
                    <Card className="border-border/60 shadow-2xs lg:col-span-4">
                        <CardHeader className="border-b border-border/60 pb-4">
                            <CardTitle className="text-base font-semibold">Collect Customer Due</CardTitle>
                        </CardHeader>
                        <CardContent className="pt-5">
                            <form onSubmit={handleSubmit} className="space-y-4">
                                <FormField id="customer_id" label="Customer" required error={form.errors.customer_id}>
                                    <Select
                                        value={form.data.customer_id}
                                        onValueChange={(value) => form.setData('customer_id', value)}
                                    >
                                        <SelectTrigger id="customer_id" className="w-full">
                                            <SelectValue placeholder="Select customer" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {customerOptions.map((c) => (
                                                <SelectItem key={c.id} value={c.id}>
                                                    {c.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </FormField>

                                <FormField id="payment_id" label="Payment Method" required error={form.errors.payment_id}>
                                    <Select
                                        value={form.data.payment_id}
                                        onValueChange={(value) => form.setData('payment_id', value)}
                                    >
                                        <SelectTrigger id="payment_id" className="w-full">
                                            <SelectValue placeholder="Select payment method" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {paymentOptions.map((p) => (
                                                <SelectItem key={p.id} value={p.id}>
                                                    {p.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </FormField>

                                <FormField id="amount" label="Amount" required error={form.errors.amount}>
                                    <Input
                                        id="amount"
                                        name="amount"
                                        type="number"
                                        step="0.01"
                                        min="0.01"
                                        required
                                        value={form.data.amount}
                                        onChange={(e) => form.setData('amount', e.target.value)}
                                    />
                                </FormField>

                                <FormField id="note" label="Note" error={form.errors.note}>
                                    <Input
                                        id="note"
                                        name="note"
                                        maxLength={200}
                                        value={form.data.note}
                                        onChange={(e) => form.setData('note', e.target.value)}
                                    />
                                </FormField>

                                <ActionButton type="submit" disabled={form.processing} icon={<ZoloIcon name="check" />}>
                                    Save Receipt
                                </ActionButton>
                            </form>
                        </CardContent>
                    </Card>
                ) : null}

                <Card className={`border-border/60 shadow-2xs ${canAdd ? 'lg:col-span-8' : 'lg:col-span-12'}`}>
                    <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-3 space-y-0 border-b border-border/60 pb-4">
                        <CardTitle className="text-base font-semibold">Due Receipts</CardTitle>
                        <div className="w-full max-w-xs">
                            <Input
                                type="search"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Search receipt # or customer..."
                                aria-label="Search customer due receipts"
                            />
                        </div>
                    </CardHeader>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Ref #</TableHead>
                                    <TableHead>Date</TableHead>
                                    <TableHead>Customer</TableHead>
                                    <TableHead className="text-right">Amount</TableHead>
                                    <TableHead>Note</TableHead>
                                    <TableHead className="text-right">Actions</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {filtered.length === 0 ? (
                                    <TableRow>
                                        <TableCell colSpan={6} className="py-8 text-center text-muted-foreground">
                                            No customer due receipts recorded.
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    filtered.map((due) => (
                                        <TableRow key={due.id}>
                                            <TableCell className="font-mono text-xs font-semibold">
                                                <StatusBadge tone="info">{due.reference_no}</StatusBadge>
                                            </TableCell>
                                            <TableCell>{due.only_date}</TableCell>
                                            <TableCell>{due.customer_name ?? '—'}</TableCell>
                                            <TableCell className="text-right font-mono font-semibold">
                                                {currency}
                                                {Number(due.amount).toFixed(2)}
                                            </TableCell>
                                            <TableCell className="text-muted-foreground">{due.note}</TableCell>
                                            <TableCell className="text-right">
                                                {canDelete ? (
                                                    <ConfirmDangerDialog
                                                        triggerLabel="Reverse"
                                                        title={`Reverse receipt ${due.reference_no}?`}
                                                        description="Reversal marks this receipt deleted in live balances with an immutable audit entry."
                                                        confirmLabel="Reverse Receipt"
                                                        onConfirm={() => router.delete(`/finance/customer-dues/${due.id}`)}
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
