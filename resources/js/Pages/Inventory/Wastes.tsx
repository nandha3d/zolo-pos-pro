import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { MerchantShell } from '@/components/patterns/MerchantShell';
import { ConfirmDangerDialog, FormField, PageHeader } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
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

interface WasteRow {
    id: number;
    reference_no: string;
    date: string;
    total_loss: string | number;
    note?: string | null;
}

type WasteLine = {
    ingredient_id: string;
    ingredient_name?: string;
    waste_amount: string;
    loss_amount?: number;
};

interface SelectOption {
    id: string;
    name: string;
}

export default function InventoryWastes({
    wastes,
    linesById,
    ingredientOptions,
    canAdd,
    canDelete,
}: {
    wastes: WasteRow[];
    linesById: Record<number, WasteLine[]>;
    ingredientOptions: SelectOption[];
    canAdd: boolean;
    canDelete: boolean;
}) {
    const today = new Date().toISOString().slice(0, 10);
    const [detailRow, setDetailRow] = useState<WasteRow | null>(null);

    const makeDefaultLine = (): WasteLine => ({
        ingredient_id: ingredientOptions[0]?.id ?? '',
        waste_amount: '1',
    });

    const form = useForm<{
        date: string;
        note: string;
        items: WasteLine[];
    }>({
        date: today,
        note: '',
        items: [makeDefaultLine()],
    });

    const updateLine = (idx: number, field: keyof WasteLine, val: string) => {
        form.setData(
            'items',
            form.data.items.map((item, i) => (i === idx ? { ...item, [field]: val } : item)),
        );
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post('/inventory/wastes', {
            onSuccess: () =>
                form.setData({
                    date: today,
                    note: '',
                    items: [makeDefaultLine()],
                }),
        });
    };

    return (
        <MerchantShell header="Waste Ledger">
            <Head title="Waste Ledger" />
            <PageHeader
                title="Waste Ledger"
                subtitle="Track spoilage, prep trim loss, and valuation impacts"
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
                            <CardTitle className="text-base font-semibold">Record Waste</CardTitle>
                        </CardHeader>
                        <CardContent className="pt-5">
                            <form onSubmit={handleSubmit} className="space-y-4">
                                <FormField id="waste_date" label="Date" required error={form.errors.date}>
                                    <Input
                                        id="waste_date"
                                        type="date"
                                        required
                                        value={form.data.date}
                                        onChange={(e) => form.setData('date', e.target.value)}
                                    />
                                </FormField>
                                <FormField id="waste_note" label="Note / Cause" error={form.errors.note}>
                                    <Input
                                        id="waste_note"
                                        maxLength={200}
                                        placeholder="Prep trim or spoilage"
                                        value={form.data.note}
                                        onChange={(e) => form.setData('note', e.target.value)}
                                    />
                                </FormField>

                                <div className="space-y-2 rounded-lg border border-border/60 p-3">
                                    <div className="flex items-center justify-between">
                                        <span className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                                            Wasted Ingredients ({form.data.items.length})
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
                                                    aria-label={`Wasted ingredient ${idx + 1}`}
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
                                                    aria-label={`Waste qty ${idx + 1}`}
                                                    type="number"
                                                    step="0.001"
                                                    min="0.001"
                                                    value={line.waste_amount}
                                                    onChange={(e) => updateLine(idx, 'waste_amount', e.target.value)}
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
                                    Record Waste
                                </ActionButton>
                            </form>
                        </CardContent>
                    </Card>
                ) : null}

                <Card className="border-border/60 shadow-2xs lg:col-span-7">
                    <CardHeader className="border-b border-border/60 pb-4">
                        <CardTitle className="text-base font-semibold">Waste Entries ({wastes.length})</CardTitle>
                    </CardHeader>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Ref #</TableHead>
                                    <TableHead>Date</TableHead>
                                    <TableHead className="text-right">Total Loss</TableHead>
                                    <TableHead>Note</TableHead>
                                    <TableHead className="text-right">Actions</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {wastes.length === 0 ? (
                                    <TableRow>
                                        <TableCell colSpan={5} className="h-24 text-center text-muted-foreground">
                                            No waste records logged yet.
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    wastes.map((row) => (
                                        <TableRow key={row.id}>
                                            <TableCell className="font-mono text-xs font-medium">{row.reference_no}</TableCell>
                                            <TableCell className="font-mono text-xs">{row.date}</TableCell>
                                            <TableCell className="text-right font-mono tabular-nums">
                                                {Number(row.total_loss ?? 0).toFixed(2)}
                                            </TableCell>
                                            <TableCell className="text-muted-foreground">{row.note || '—'}</TableCell>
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
                                                    {canDelete ? (
                                                        <ConfirmDangerDialog
                                                            triggerLabel="Archive"
                                                            title={`Archive waste ${row.reference_no}?`}
                                                            description="This restores the wasted ingredient quantity back to live outlet balance."
                                                            confirmLabel="Archive Waste"
                                                            onConfirm={() => router.delete(`/inventory/wastes/${row.id}`)}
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
                        <DialogTitle>Waste {detailRow?.reference_no} Lines</DialogTitle>
                    </DialogHeader>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Ingredient</TableHead>
                                <TableHead className="text-right">Qty</TableHead>
                                <TableHead className="text-right">Loss Amount</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {(detailRow ? linesById[detailRow.id] ?? [] : []).map((line, i) => (
                                <TableRow key={i}>
                                    <TableCell>{line.ingredient_name || line.ingredient_id}</TableCell>
                                    <TableCell className="text-right font-mono">{line.waste_amount}</TableCell>
                                    <TableCell className="text-right font-mono">{Number(line.loss_amount ?? 0).toFixed(2)}</TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </DialogContent>
            </Dialog>
        </MerchantShell>
    );
}
