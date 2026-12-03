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

interface ProductionRow {
    id: number;
    reference_no: string;
    date: string;
    status: number;
}

type ProductionLine = {
    ingredient_id: string;
    ingredient_name?: string;
    quantity_amount: string;
};

interface SelectOption {
    id: string;
    name: string;
}

export default function InventoryProductions({
    productions,
    linesById,
    ingredientOptions,
    canAdd,
    canDelete,
}: {
    productions: ProductionRow[];
    linesById: Record<number, ProductionLine[]>;
    ingredientOptions: SelectOption[];
    canAdd: boolean;
    canDelete: boolean;
}) {
    const today = new Date().toISOString().slice(0, 10);
    const [detailRow, setDetailRow] = useState<ProductionRow | null>(null);

    const makeDefaultLine = (): ProductionLine => ({
        ingredient_id: ingredientOptions[0]?.id ?? '',
        quantity_amount: '1',
    });

    const form = useForm<{
        date: string;
        items: ProductionLine[];
    }>({
        date: today,
        items: [makeDefaultLine()],
    });

    const updateLine = (idx: number, field: keyof ProductionLine, val: string) => {
        form.setData(
            'items',
            form.data.items.map((item, i) => (i === idx ? { ...item, [field]: val } : item)),
        );
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post('/inventory/productions', {
            onSuccess: () => form.setData({ date: today, items: [makeDefaultLine()] }),
        });
    };

    return (
        <MerchantShell header="Pre-Made Productions">
            <Head title="Pre-Made Productions" />
            <PageHeader
                title="Pre-Made Productions"
                subtitle="Record central or outlet kitchen preparation batches into stock"
                actions={
                    <Button variant="outline" size="sm" asChild>
                        <Link href="/catalog/pre-made-foods">
                            <ZoloIcon name="food" />
                            Pre-Made Recipes
                        </Link>
                    </Button>
                }
            />

            <div className="grid gap-6 lg:grid-cols-12">
                {canAdd ? (
                    <Card className="border-border/60 shadow-2xs lg:col-span-5">
                        <CardHeader className="border-b border-border/60 pb-4">
                            <CardTitle className="text-base font-semibold">Record Production Batch</CardTitle>
                        </CardHeader>
                        <CardContent className="pt-5">
                            <form onSubmit={handleSubmit} className="space-y-4">
                                <FormField id="prod_date" label="Production Date" required error={form.errors.date}>
                                    <Input
                                        id="prod_date"
                                        type="date"
                                        required
                                        value={form.data.date}
                                        onChange={(e) => form.setData('date', e.target.value)}
                                    />
                                </FormField>

                                <div className="space-y-2 rounded-lg border border-border/60 p-3">
                                    <div className="flex items-center justify-between">
                                        <span className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                                            Produced Items ({form.data.items.length})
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
                                                    aria-label={`Produced item ${idx + 1}`}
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
                                                    aria-label={`Produced qty ${idx + 1}`}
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
                                    Save Production
                                </ActionButton>
                            </form>
                        </CardContent>
                    </Card>
                ) : null}

                <Card className="border-border/60 shadow-2xs lg:col-span-7">
                    <CardHeader className="border-b border-border/60 pb-4">
                        <CardTitle className="text-base font-semibold">Production Batches ({productions.length})</CardTitle>
                    </CardHeader>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Ref #</TableHead>
                                    <TableHead>Date</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead className="text-right">Lines</TableHead>
                                    <TableHead className="text-right">Actions</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {productions.length === 0 ? (
                                    <TableRow>
                                        <TableCell colSpan={5} className="h-24 text-center text-muted-foreground">
                                            No production batches logged yet.
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    productions.map((row) => (
                                        <TableRow key={row.id}>
                                            <TableCell className="font-mono text-xs font-medium">{row.reference_no}</TableCell>
                                            <TableCell className="font-mono text-xs">{row.date}</TableCell>
                                            <TableCell>
                                                <Badge variant="default">Finalized</Badge>
                                            </TableCell>
                                            <TableCell className="text-right font-mono">
                                                {(linesById[row.id] ?? []).length}
                                            </TableCell>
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
                                                            title={`Archive batch ${row.reference_no}?`}
                                                            description="Archiving removes this production credit from live stock."
                                                            confirmLabel="Archive Production"
                                                            onConfirm={() => router.delete(`/inventory/productions/${row.id}`)}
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
                        <DialogTitle>Production {detailRow?.reference_no} Lines</DialogTitle>
                    </DialogHeader>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Item</TableHead>
                                <TableHead className="text-right">Quantity</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {(detailRow ? linesById[detailRow.id] ?? [] : []).map((line, i) => (
                                <TableRow key={i}>
                                    <TableCell>{line.ingredient_name || line.ingredient_id}</TableCell>
                                    <TableCell className="text-right font-mono">{line.quantity_amount}</TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </DialogContent>
            </Dialog>
        </MerchantShell>
    );
}
