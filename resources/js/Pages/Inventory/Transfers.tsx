import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { MerchantShell } from '@/components/patterns/MerchantShell';
import { ConfirmDangerDialog, FormField, PageHeader } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { ActionButton } from '@/components/ui/button-group';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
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

interface TransferRow {
    id: number;
    reference_no: string;
    date: string;
    received_date?: string | null;
    status: number;
    from_outlet_id: number;
    to_outlet_id: number;
    from_outlet?: string | null;
    to_outlet?: string | null;
    note_for_sender?: string | null;
}

type TransferLine = {
    ingredient_id: string;
    ingredient_name?: string;
    quantity_amount: string;
    total_cost?: number;
};

interface SelectOption {
    id: string;
    name: string;
}

export default function InventoryTransfers({
    transfers,
    linesById,
    outletId,
    outletOptions,
    ingredientOptions,
    canAdd,
    canEdit,
    canDelete,
}: {
    transfers: TransferRow[];
    linesById: Record<number, TransferLine[]>;
    outletId: number;
    outletOptions: SelectOption[];
    ingredientOptions: SelectOption[];
    canAdd: boolean;
    canEdit: boolean;
    canDelete: boolean;
}) {
    const today = new Date().toISOString().slice(0, 10);
    const [detailRow, setDetailRow] = useState<TransferRow | null>(null);
    const targetOutlets = outletOptions.filter((o) => Number(o.id) !== outletId);

    const makeDefaultLine = (): TransferLine => ({
        ingredient_id: ingredientOptions[0]?.id ?? '',
        quantity_amount: '1',
    });

    const form = useForm<{
        date: string;
        to_outlet_id: string;
        note: string;
        items: TransferLine[];
    }>({
        date: today,
        to_outlet_id: targetOutlets[0]?.id ?? outletOptions[0]?.id ?? '',
        note: '',
        items: [makeDefaultLine()],
    });

    const updateLine = (idx: number, field: keyof TransferLine, val: string) => {
        form.setData(
            'items',
            form.data.items.map((item, i) => (i === idx ? { ...item, [field]: val } : item)),
        );
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post('/inventory/transfers', {
            onSuccess: () =>
                form.setData({
                    date: today,
                    to_outlet_id: targetOutlets[0]?.id ?? outletOptions[0]?.id ?? '',
                    note: '',
                    items: [makeDefaultLine()],
                }),
        });
    };

    const statusBadge = (status: number) => {
        if (status === 1) return <Badge variant="default">Received</Badge>;
        if (status === 3) return <Badge variant="destructive">Rejected</Badge>;
        return <Badge variant="secondary">In-Transit</Badge>;
    };

    return (
        <MerchantShell header="Outlet Transfers">
            <Head title="Outlet Transfers" />
            <PageHeader
                title="Outlet Transfers"
                subtitle="Dispatch stock to sibling outlets and receive incoming shipments"
                actions={
                    <Button variant="outline" size="sm" asChild>
                        <Link href="/inventory">
                            <ZoloIcon name="back" />
                            Back to Stock
                        </Link>
                    </Button>
                }
            />

            <div className="grid gap-6 lg:grid-cols-12">
                {canAdd ? (
                    <Card className="border-border/60 shadow-2xs lg:col-span-5">
                        <CardHeader className="border-b border-border/60 pb-4">
                            <CardTitle className="text-base font-semibold">Dispatch Stock Transfer</CardTitle>
                        </CardHeader>
                        <CardContent className="pt-5">
                            <form onSubmit={handleSubmit} className="space-y-4">
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <FormField id="tr_date" label="Date" required error={form.errors.date}>
                                        <Input
                                            id="tr_date"
                                            type="date"
                                            required
                                            value={form.data.date}
                                            onChange={(e) => form.setData('date', e.target.value)}
                                        />
                                    </FormField>
                                    <FormField id="tr_outlet" label="Destination Outlet" required error={form.errors.to_outlet_id}>
                                        <NativeSelect
                                            id="tr_outlet"
                                            value={form.data.to_outlet_id}
                                            onChange={(e) => form.setData('to_outlet_id', e.target.value)}
                                        >
                                            {(targetOutlets.length > 0 ? targetOutlets : outletOptions).map((o) => (
                                                <option key={o.id} value={o.id}>
                                                    {o.name}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                    </FormField>
                                </div>
                                <FormField id="tr_note" label="Sender Note" error={form.errors.note}>
                                    <Input
                                        id="tr_note"
                                        maxLength={300}
                                        placeholder="Inter-branch restock"
                                        value={form.data.note}
                                        onChange={(e) => form.setData('note', e.target.value)}
                                    />
                                </FormField>

                                <div className="space-y-2 rounded-lg border border-border/60 p-3">
                                    <div className="flex items-center justify-between">
                                        <span className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                                            Items ({form.data.items.length})
                                        </span>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() => form.setData('items', [...form.data.items, makeDefaultLine()])}
                                        >
                                            + Line
                                        </Button>
                                    </div>
                                    {form.data.items.map((line, idx) => (
                                        <div key={idx} className="grid grid-cols-12 items-center gap-2">
                                            <div className="col-span-7">
                                                <NativeSelect
                                                    aria-label={`Transfer ingredient ${idx + 1}`}
                                                    value={line.ingredient_id}
                                                    onChange={(e) => updateLine(idx, 'ingredient_id', e.target.value)}
                                                >
                                                    {ingredientOptions.map((ing) => (
                                                        <option key={ing.id} value={ing.id}>
                                                            {ing.name}
                                                        </option>
                                                    ))}
                                                </NativeSelect>
                                            </div>
                                            <div className="col-span-4">
                                                <Input
                                                    aria-label={`Transfer qty ${idx + 1}`}
                                                    type="number"
                                                    step="0.001"
                                                    min="0.001"
                                                    value={line.quantity_amount}
                                                    onChange={(e) => updateLine(idx, 'quantity_amount', e.target.value)}
                                                />
                                            </div>
                                            <div className="col-span-1 text-right">
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon-sm"
                                                    aria-label="Remove line"
                                                    disabled={form.data.items.length <= 1}
                                                    onClick={() =>
                                                        form.setData(
                                                            'items',
                                                            form.data.items.filter((_, i) => i !== idx),
                                                        )
                                                    }
                                                >
                                                    <ZoloIcon name="trash" />
                                                </Button>
                                            </div>
                                        </div>
                                    ))}
                                </div>

                                <ActionButton type="submit" disabled={form.processing} icon={<ZoloIcon name="check" />}>
                                    Dispatch Transfer
                                </ActionButton>
                            </form>
                        </CardContent>
                    </Card>
                ) : null}

                <Card className="border-border/60 shadow-2xs lg:col-span-7">
                    <CardHeader className="border-b border-border/60 pb-4">
                        <CardTitle className="text-base font-semibold">Transfer Log ({transfers.length})</CardTitle>
                    </CardHeader>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Ref #</TableHead>
                                    <TableHead>Route</TableHead>
                                    <TableHead>Date</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead className="text-right">Actions</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {transfers.length === 0 ? (
                                    <TableRow>
                                        <TableCell colSpan={5} className="h-24 text-center text-muted-foreground">
                                            No transfers recorded for this outlet.
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    transfers.map((row) => (
                                        <TableRow key={row.id}>
                                            <TableCell className="font-mono text-xs font-medium">{row.reference_no}</TableCell>
                                            <TableCell className="text-xs">
                                                {row.from_outlet || row.from_outlet_id} to {row.to_outlet || row.to_outlet_id}
                                            </TableCell>
                                            <TableCell className="font-mono text-xs">{row.date}</TableCell>
                                            <TableCell>{statusBadge(row.status)}</TableCell>
                                            <TableCell className="text-right">
                                                <div className="inline-flex items-center justify-end gap-1.5">
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() => setDetailRow(row)}
                                                    >
                                                        Items
                                                    </Button>
                                                    {canEdit && row.status === 2 && row.to_outlet_id === outletId ? (
                                                        <>
                                                            <Button
                                                                type="button"
                                                                variant="default"
                                                                size="sm"
                                                                onClick={() =>
                                                                    router.post(`/inventory/transfers/${row.id}/receive`, {
                                                                        decision: 'accept',
                                                                    })
                                                                }
                                                            >
                                                                Accept
                                                            </Button>
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                                size="sm"
                                                                onClick={() =>
                                                                    router.post(`/inventory/transfers/${row.id}/receive`, {
                                                                        decision: 'reject',
                                                                    })
                                                                }
                                                            >
                                                                Reject
                                                            </Button>
                                                        </>
                                                    ) : null}
                                                    {canDelete && row.status === 2 && row.from_outlet_id === outletId ? (
                                                        <ConfirmDangerDialog
                                                            triggerLabel="Cancel"
                                                            title={`Cancel transfer ${row.reference_no}?`}
                                                            description="Only pending transfers dispatched from this outlet can be archived."
                                                            confirmLabel="Archive Transfer"
                                                            onConfirm={() => router.delete(`/inventory/transfers/${row.id}`)}
                                                        />
                                                    ) : null}
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    ))
                                )}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            </div>

            <Dialog open={detailRow !== null} onOpenChange={(open) => !open && setDetailRow(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Transfer {detailRow?.reference_no} Lines</DialogTitle>
                    </DialogHeader>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Ingredient</TableHead>
                                <TableHead className="text-right">Quantity</TableHead>
                                <TableHead className="text-right">Cost</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {(detailRow ? linesById[detailRow.id] ?? [] : []).map((line, i) => (
                                <TableRow key={i}>
                                    <TableCell>{line.ingredient_name || line.ingredient_id}</TableCell>
                                    <TableCell className="text-right font-mono">{line.quantity_amount}</TableCell>
                                    <TableCell className="text-right font-mono">{Number(line.total_cost ?? 0).toFixed(2)}</TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </DialogContent>
            </Dialog>
        </MerchantShell>
    );
}
