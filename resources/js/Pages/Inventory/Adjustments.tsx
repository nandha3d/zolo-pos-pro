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

interface AdjustmentRow {
    id: number;
    reference_no: string;
    date: string;
    note?: string | null;
}

type AdjustmentLine = {
    ingredient_id: string;
    ingredient_name?: string;
    consumption_amount: string;
    consumption_status: 'Plus' | 'Minus';
};

interface SelectOption {
    id: string;
    name: string;
}

export default function InventoryAdjustments({
    adjustments,
    linesById,
    ingredientOptions,
    canAdd,
    canDelete,
}: {
    adjustments: AdjustmentRow[];
    linesById: Record<number, AdjustmentLine[]>;
    ingredientOptions: SelectOption[];
    canAdd: boolean;
    canDelete: boolean;
}) {
    const today = new Date().toISOString().slice(0, 10);
    const [detailRow, setDetailRow] = useState<AdjustmentRow | null>(null);

    const makeDefaultLine = (): AdjustmentLine => ({
        ingredient_id: ingredientOptions[0]?.id ?? '',
        consumption_amount: '1',
        consumption_status: 'Plus',
    });

    const form = useForm<{
        date: string;
        note: string;
        items: AdjustmentLine[];
    }>({
        date: today,
        note: '',
        items: [makeDefaultLine()],
    });

    const updateLine = (idx: number, field: keyof AdjustmentLine, val: string) => {
        form.setData(
            'items',
            form.data.items.map((item, i) => (i === idx ? { ...item, [field]: val } : item)),
        );
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post('/inventory/adjustments', {
            onSuccess: () =>
                form.setData({
                    date: today,
                    note: '',
                    items: [makeDefaultLine()],
                }),
        });
    };

    return (
        <MerchantShell header="Stock Adjustments">
            <Head title="Stock Adjustments" />
            <PageHeader
                title="Stock Adjustments"
                subtitle="Record physical stock corrections across one or multiple ingredients"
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
                            <CardTitle className="text-base font-semibold">New Adjustment</CardTitle>
                        </CardHeader>
                        <CardContent className="pt-5">
                            <form onSubmit={handleSubmit} className="space-y-4">
                                <FormField id="adj_date" label="Date" required error={form.errors.date}>
                                    <Input
                                        id="adj_date"
                                        type="date"
                                        required
                                        value={form.data.date}
                                        onChange={(e) => form.setData('date', e.target.value)}
                                    />
                                </FormField>
                                <FormField id="adj_note" label="Note / Reason" error={form.errors.note}>
                                    <Input
                                        id="adj_note"
                                        maxLength={200}
                                        placeholder="Cycle count reconciliation"
                                        value={form.data.note}
                                        onChange={(e) => form.setData('note', e.target.value)}
                                    />
                                </FormField>

                                <div className="space-y-2 rounded-lg border border-border/60 p-3">
                                    <div className="flex items-center justify-between">
                                        <span className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                                            Ingredients ({form.data.items.length})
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
                                            <div className="col-span-5">
                                                <NativeSelect
                                                    aria-label={`Ingredient ${idx + 1}`}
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
                                            <div className="col-span-3">
                                                <NativeSelect
                                                    aria-label={`Direction ${idx + 1}`}
                                                    value={line.consumption_status}
                                                    onChange={(e) => updateLine(idx, 'consumption_status', e.target.value)}
                                                >
                                                    <option value="Plus">Plus (+)</option>
                                                    <option value="Minus">Minus (-)</option>
                                                </NativeSelect>
                                            </div>
                                            <div className="col-span-3">
                                                <Input
                                                    aria-label={`Quantity ${idx + 1}`}
                                                    type="number"
                                                    step="0.001"
                                                    min="0.001"
                                                    value={line.consumption_amount}
                                                    onChange={(e) => updateLine(idx, 'consumption_amount', e.target.value)}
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
                                    Save Adjustment
                                </ActionButton>
                            </form>
                        </CardContent>
                    </Card>
                ) : null}

                <Card className="border-border/60 shadow-2xs lg:col-span-7">
                    <CardHeader className="border-b border-border/60 pb-4">
                        <CardTitle className="text-base font-semibold">Adjustment History ({adjustments.length})</CardTitle>
                    </CardHeader>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Ref #</TableHead>
                                    <TableHead>Date</TableHead>
                                    <TableHead>Note</TableHead>
                                    <TableHead className="text-right">Items</TableHead>
                                    <TableHead className="text-right">Actions</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {adjustments.length === 0 ? (
                                    <TableRow>
                                        <TableCell colSpan={5} className="h-24 text-center text-muted-foreground">
                                            No stock adjustments recorded.
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    adjustments.map((row) => {
                                        const lines = linesById[row.id] ?? [];
                                        return (
                                            <TableRow key={row.id}>
                                                <TableCell className="font-mono text-xs font-medium">{row.reference_no}</TableCell>
                                                <TableCell className="font-mono text-xs">{row.date}</TableCell>
                                                <TableCell className="text-muted-foreground">{row.note || '—'}</TableCell>
                                                <TableCell className="text-right font-mono">{lines.length}</TableCell>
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
                                                                title={`Archive adjustment ${row.reference_no}?`}
                                                                description="This reverses the stock adjustment balance effect."
                                                                confirmLabel="Archive Adjustment"
                                                                onConfirm={() => router.delete(`/inventory/adjustments/${row.id}`)}
                                                            />
                                                        ) : null}
                                                    </div>
                                                </TableCell>
                                            </TableRow>
                                        );
                                    })
                                )}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            </div>

            <Dialog open={detailRow !== null} onOpenChange={(open) => !open && setDetailRow(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Adjustment {detailRow?.reference_no} Lines</DialogTitle>
                    </DialogHeader>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Ingredient</TableHead>
                                <TableHead>Direction</TableHead>
                                <TableHead className="text-right">Quantity</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {(detailRow ? linesById[detailRow.id] ?? [] : []).map((line, i) => (
                                <TableRow key={i}>
                                    <TableCell>{line.ingredient_name || line.ingredient_id}</TableCell>
                                    <TableCell>
                                        <Badge variant={line.consumption_status === 'Plus' ? 'default' : 'destructive'}>
                                            {line.consumption_status}
                                        </Badge>
                                    </TableCell>
                                    <TableCell className="text-right font-mono">{line.consumption_amount}</TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </DialogContent>
            </Dialog>
        </MerchantShell>
    );
}
