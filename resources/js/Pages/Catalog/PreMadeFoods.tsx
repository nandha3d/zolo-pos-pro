import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { MerchantShell } from '@/components/patterns/MerchantShell';
import { ConfirmDangerDialog, FormField, PageHeader } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { Button } from '@/components/ui/button';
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

interface PreMadeFoodRow {
    id: number;
    code: string;
    name: string;
    category_id: number;
    unit_id: number;
    purchase_price: string | number;
    alert_quantity: string | number;
    category_name?: string | null;
    unit_name?: string | null;
}

interface RecipeLine {
    ingredient_id: string;
    ingredient_name?: string;
    consumption: string;
}

interface SelectOption {
    id: string;
    name: string;
}

export default function CatalogPreMadeFoods({
    foods,
    recipesByFood,
    categoryOptions,
    unitOptions,
    ingredientOptions,
    canAdd,
    canEdit,
    canDelete,
}: {
    foods: PreMadeFoodRow[];
    recipesByFood: Record<number, RecipeLine[]>;
    categoryOptions: SelectOption[];
    unitOptions: SelectOption[];
    ingredientOptions: SelectOption[];
    canAdd: boolean;
    canEdit: boolean;
    canDelete: boolean;
}) {
    const [editing, setEditing] = useState<PreMadeFoodRow | null>(null);
    const defaultLine = (): RecipeLine => ({
        ingredient_id: ingredientOptions[0]?.id ?? '',
        consumption: '1',
    });

    const form = useForm<{
        code: string;
        name: string;
        category_id: string;
        unit_id: string;
        purchase_price: string;
        alert_quantity: string;
        recipe: RecipeLine[];
    }>({
        code: '',
        name: '',
        category_id: categoryOptions[0]?.id ?? '',
        unit_id: unitOptions[0]?.id ?? '',
        purchase_price: '0.00',
        alert_quantity: '5',
        recipe: ingredientOptions.length > 0 ? [defaultLine()] : [],
    });

    const resetForm = () => {
        setEditing(null);
        form.setData({
            code: '',
            name: '',
            category_id: categoryOptions[0]?.id ?? '',
            unit_id: unitOptions[0]?.id ?? '',
            purchase_price: '0.00',
            alert_quantity: '5',
            recipe: ingredientOptions.length > 0 ? [defaultLine()] : [],
        });
    };

    const startEdit = (row: PreMadeFoodRow) => {
        setEditing(row);
        const existingRecipe = (recipesByFood[row.id] ?? []).map((line) => ({
            ingredient_id: String(line.ingredient_id),
            consumption: String(line.consumption),
        }));
        form.setData({
            code: row.code,
            name: row.name,
            category_id: String(row.category_id),
            unit_id: String(row.unit_id),
            purchase_price: String(row.purchase_price ?? '0.00'),
            alert_quantity: String(row.alert_quantity ?? '0'),
            recipe: existingRecipe.length > 0 ? existingRecipe : ingredientOptions.length > 0 ? [defaultLine()] : [],
        });
    };

    const updateRecipeLine = (idx: number, field: 'ingredient_id' | 'consumption', val: string) => {
        const next = form.data.recipe.map((line, i) => (i === idx ? { ...line, [field]: val } : line));
        form.setData('recipe', next);
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (editing) {
            form.put(`/catalog/pre-made-foods/${editing.id}`, { onSuccess: resetForm });
        } else {
            form.post('/catalog/pre-made-foods', { onSuccess: resetForm });
        }
    };

    return (
        <MerchantShell header="Pre-Made Foods">
            <Head title="Pre-Made Foods" />
            <PageHeader
                title="Pre-Made Foods"
                subtitle="Batch-prepared sub-recipes and production ingredients"
                actions={
                    <Button variant="outline" size="sm" asChild>
                        <Link href="/catalog">
                            <ZoloIcon name="back" />
                            Back to Menus
                        </Link>
                    </Button>
                }
            />

            <div className="grid gap-6 lg:grid-cols-12">
                {canAdd || (editing && canEdit) ? (
                    <Card className="border-border/60 shadow-2xs lg:col-span-5">
                        <CardHeader className="border-b border-border/60 pb-4">
                            <CardTitle className="text-base font-semibold">
                                {editing ? `Edit ${editing.name}` : 'Add Pre-Made Food'}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="pt-5">
                            <form onSubmit={handleSubmit} className="space-y-4">
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <FormField id="pm_code" label="Code" required error={form.errors.code}>
                                        <Input
                                            id="pm_code"
                                            required
                                            maxLength={50}
                                            value={form.data.code}
                                            onChange={(e) => form.setData('code', e.target.value)}
                                        />
                                    </FormField>
                                    <FormField id="pm_name" label="Name" required error={form.errors.name}>
                                        <Input
                                            id="pm_name"
                                            required
                                            maxLength={50}
                                            value={form.data.name}
                                            onChange={(e) => form.setData('name', e.target.value)}
                                        />
                                    </FormField>
                                </div>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <FormField id="pm_category_id" label="Category" required error={form.errors.category_id}>
                                        <NativeSelect
                                            id="pm_category_id"
                                            value={form.data.category_id}
                                            onChange={(e) => form.setData('category_id', e.target.value)}
                                        >
                                            {categoryOptions.map((c) => (
                                                <option key={c.id} value={c.id}>
                                                    {c.name}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                    </FormField>
                                    <FormField id="pm_unit_id" label="Unit" required error={form.errors.unit_id}>
                                        <NativeSelect
                                            id="pm_unit_id"
                                            value={form.data.unit_id}
                                            onChange={(e) => form.setData('unit_id', e.target.value)}
                                        >
                                            {unitOptions.map((u) => (
                                                <option key={u.id} value={u.id}>
                                                    {u.name}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                    </FormField>
                                </div>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <FormField id="pm_price" label="Cost / Unit" required error={form.errors.purchase_price}>
                                        <Input
                                            id="pm_price"
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            required
                                            value={form.data.purchase_price}
                                            onChange={(e) => form.setData('purchase_price', e.target.value)}
                                        />
                                    </FormField>
                                    <FormField id="pm_alert" label="Alert Qty" error={form.errors.alert_quantity}>
                                        <Input
                                            id="pm_alert"
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            value={form.data.alert_quantity}
                                            onChange={(e) => form.setData('alert_quantity', e.target.value)}
                                        />
                                    </FormField>
                                </div>

                                <div className="space-y-2 rounded-lg border border-border/60 p-3">
                                    <div className="flex items-center justify-between">
                                        <span className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                                            Base Recipe Ingredients
                                        </span>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            disabled={ingredientOptions.length === 0}
                                            onClick={() => form.setData('recipe', [...form.data.recipe, defaultLine()])}
                                        >
                                            + Line
                                        </Button>
                                    </div>
                                    {form.data.recipe.length === 0 ? (
                                        <p className="text-xs text-muted-foreground">No ingredient lines added.</p>
                                    ) : (
                                        form.data.recipe.map((line, idx) => (
                                            <div key={idx} className="flex items-center gap-2">
                                                <NativeSelect
                                                    aria-label={`Recipe ingredient ${idx + 1}`}
                                                    value={line.ingredient_id}
                                                    onChange={(e) => updateRecipeLine(idx, 'ingredient_id', e.target.value)}
                                                >
                                                    {ingredientOptions.map((ing) => (
                                                        <option key={ing.id} value={ing.id}>
                                                            {ing.name}
                                                        </option>
                                                    ))}
                                                </NativeSelect>
                                                <Input
                                                    aria-label={`Recipe consumption ${idx + 1}`}
                                                    type="number"
                                                    step="0.001"
                                                    min="0.001"
                                                    className="w-24 font-mono"
                                                    value={line.consumption}
                                                    onChange={(e) => updateRecipeLine(idx, 'consumption', e.target.value)}
                                                />
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() =>
                                                        form.setData(
                                                            'recipe',
                                                            form.data.recipe.filter((_, i) => i !== idx),
                                                        )
                                                    }
                                                >
                                                    Remove
                                                </Button>
                                            </div>
                                        ))
                                    )}
                                </div>

                                <div className="flex flex-wrap gap-2 pt-2">
                                    <ActionButton type="submit" disabled={form.processing} icon={<ZoloIcon name="check" />}>
                                        {editing ? 'Update Pre-Made' : 'Save Pre-Made'}
                                    </ActionButton>
                                    {editing ? (
                                        <Button type="button" variant="outline" size="sm" onClick={resetForm}>
                                            Cancel
                                        </Button>
                                    ) : null}
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                ) : null}

                <Card className="border-border/60 shadow-2xs lg:col-span-7">
                    <CardHeader className="border-b border-border/60 pb-4">
                        <CardTitle className="text-base font-semibold">Pre-Made Foods ({foods.length})</CardTitle>
                    </CardHeader>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Code</TableHead>
                                    <TableHead>Name</TableHead>
                                    <TableHead>Category / Unit</TableHead>
                                    <TableHead className="text-right">Cost</TableHead>
                                    <TableHead>Recipe Lines</TableHead>
                                    <TableHead className="text-right">Actions</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {foods.length === 0 ? (
                                    <TableRow>
                                        <TableCell colSpan={6} className="h-24 text-center text-muted-foreground">
                                            No pre-made foods defined yet.
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    foods.map((row) => {
                                        const recipe = recipesByFood[row.id] ?? [];
                                        return (
                                            <TableRow key={row.id}>
                                                <TableCell className="font-mono text-xs">{row.code}</TableCell>
                                                <TableCell className="font-medium">{row.name}</TableCell>
                                                <TableCell className="text-xs text-muted-foreground">
                                                    {row.category_name || '—'} / {row.unit_name || '—'}
                                                </TableCell>
                                                <TableCell className="text-right font-mono tabular-nums">
                                                    {Number(row.purchase_price ?? 0).toFixed(2)}
                                                </TableCell>
                                                <TableCell className="text-xs text-muted-foreground">
                                                    {recipe.length === 0
                                                        ? '—'
                                                        : recipe
                                                              .map((l) => `${l.ingredient_name ?? l.ingredient_id} (${l.consumption})`)
                                                              .join(', ')}
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    <div className="inline-flex items-center justify-end gap-1.5">
                                                        {canEdit ? (
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                                size="sm"
                                                                onClick={() => startEdit(row)}
                                                            >
                                                                Edit
                                                            </Button>
                                                        ) : null}
                                                        {canDelete ? (
                                                            <ConfirmDangerDialog
                                                                triggerLabel="Archive"
                                                                title={`Archive "${row.name}"?`}
                                                                description="Archived pre-made items stay intact for historical production runs."
                                                                confirmLabel="Archive Pre-Made"
                                                                onConfirm={() => router.delete(`/catalog/pre-made-foods/${row.id}`)}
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
        </MerchantShell>
    );
}
