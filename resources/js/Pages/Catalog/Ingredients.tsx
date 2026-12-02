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
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';

interface IngredientRow {
    id: number;
    code: string;
    name: string;
    category_id: number;
    unit_id: number;
    purchase_unit_id?: number;
    conversion_rate?: string | number;
    purchase_price: string | number;
    alert_quantity: string | number;
    category_name?: string | null;
    unit_name?: string | null;
}

interface IngredientCategoryRow {
    id: number;
    category_name: string;
    description?: string | null;
}

interface SelectOption {
    id: string;
    name: string;
}

export default function CatalogIngredients({
    ingredients,
    ingredientCategories,
    categoryOptions,
    unitOptions,
    canAdd,
    canEdit,
    canDelete,
    canManageCategories,
    canUpload,
}: {
    ingredients: IngredientRow[];
    ingredientCategories: IngredientCategoryRow[];
    categoryOptions: SelectOption[];
    unitOptions: SelectOption[];
    canAdd: boolean;
    canEdit: boolean;
    canDelete: boolean;
    canManageCategories: boolean;
    canUpload: boolean;
}) {
    const [editing, setEditing] = useState<IngredientRow | null>(null);
    const form = useForm({
        code: '',
        name: '',
        category_id: categoryOptions[0]?.id ?? '',
        unit_id: unitOptions[0]?.id ?? '',
        purchase_unit_id: unitOptions[0]?.id ?? '',
        conversion_rate: '1',
        purchase_price: '0.00',
        alert_quantity: '5',
    });

    const catForm = useForm({ category_name: '', description: '' });
    const [editingCat, setEditingCat] = useState<IngredientCategoryRow | null>(null);
    const importForm = useForm<{ file: File | null }>({ file: null });

    const resetIng = () => {
        setEditing(null);
        form.setData({
            code: '',
            name: '',
            category_id: categoryOptions[0]?.id ?? '',
            unit_id: unitOptions[0]?.id ?? '',
            purchase_unit_id: unitOptions[0]?.id ?? '',
            conversion_rate: '1',
            purchase_price: '0.00',
            alert_quantity: '5',
        });
    };

    return (
        <MerchantShell header="Ingredients & Categories">
            <Head title="Ingredients" />
            <PageHeader
                title="Ingredients"
                subtitle="Raw ingredients, unit conversions, alert thresholds, bulk import, and categories"
                actions={
                    <Button variant="outline" size="sm" asChild>
                        <Link href="/catalog">
                            <ZoloIcon name="back" />
                            Back to Menus
                        </Link>
                    </Button>
                }
            />

            <Tabs defaultValue="ingredients" className="space-y-4">
                <TabsList>
                    <TabsTrigger value="ingredients">Ingredients ({ingredients.length})</TabsTrigger>
                    <TabsTrigger value="categories">Ingredient Categories ({ingredientCategories.length})</TabsTrigger>
                </TabsList>

                <TabsContent value="ingredients" className="space-y-6">
                    <div className="grid gap-6 lg:grid-cols-12">
                        {canAdd || (editing && canEdit) ? (
                            <Card className="border-border/60 shadow-2xs lg:col-span-4">
                                <CardHeader className="border-b border-border/60 pb-4">
                                    <CardTitle className="text-base font-semibold">
                                        {editing ? `Edit ${editing.name}` : 'Add Ingredient'}
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-5 pt-5">
                                    <form
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            if (editing) {
                                                form.put(`/catalog/ingredients/${editing.id}`, { onSuccess: resetIng });
                                            } else {
                                                form.post('/catalog/ingredients', { onSuccess: resetIng });
                                            }
                                        }}
                                        className="space-y-3"
                                    >
                                        <FormField id="ing-code" label="Code" required error={form.errors.code}>
                                            <Input id="ing-code" required value={form.data.code} onChange={(e) => form.setData('code', e.target.value)} />
                                        </FormField>
                                        <FormField id="ing-name" label="Name" required error={form.errors.name}>
                                            <Input id="ing-name" required value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                                        </FormField>
                                        <FormField id="ing-cat" label="Category" required error={form.errors.category_id}>
                                            <NativeSelect id="ing-cat" value={form.data.category_id} onChange={(e) => form.setData('category_id', e.target.value)}>
                                                {categoryOptions.map((c) => (
                                                    <option key={c.id} value={c.id}>
                                                        {c.name}
                                                    </option>
                                                ))}
                                            </NativeSelect>
                                        </FormField>
                                        <div className="grid grid-cols-2 gap-2">
                                            <FormField id="ing-unit" label="Usage Unit" required>
                                                <NativeSelect id="ing-unit" value={form.data.unit_id} onChange={(e) => form.setData('unit_id', e.target.value)}>
                                                    {unitOptions.map((u) => (
                                                        <option key={u.id} value={u.id}>
                                                            {u.name}
                                                        </option>
                                                    ))}
                                                </NativeSelect>
                                            </FormField>
                                            <FormField id="ing-conv" label="Conversion Rate">
                                                <Input id="ing-conv" type="number" step="0.001" min="0.001" value={form.data.conversion_rate} onChange={(e) => form.setData('conversion_rate', e.target.value)} />
                                            </FormField>
                                        </div>
                                        <div className="grid grid-cols-2 gap-2">
                                            <FormField id="ing-price" label="Purchase Price" required>
                                                <Input id="ing-price" type="number" step="0.01" min="0" required value={form.data.purchase_price} onChange={(e) => form.setData('purchase_price', e.target.value)} />
                                            </FormField>
                                            <FormField id="ing-alert" label="Alert Qty">
                                                <Input id="ing-alert" type="number" step="0.01" min="0" value={form.data.alert_quantity} onChange={(e) => form.setData('alert_quantity', e.target.value)} />
                                            </FormField>
                                        </div>
                                        <div className="flex gap-2">
                                            <ActionButton type="submit" disabled={form.processing} icon={<ZoloIcon name="check" />}>
                                                {editing ? 'Update Ingredient' : 'Save Ingredient'}
                                            </ActionButton>
                                            {editing ? (
                                                <Button type="button" variant="outline" size="sm" onClick={resetIng}>
                                                    Cancel
                                                </Button>
                                            ) : null}
                                        </div>
                                    </form>

                                    {canUpload ? (
                                        <form
                                            onSubmit={(e) => {
                                                e.preventDefault();
                                                importForm.post('/catalog/ingredients/import', { forceFormData: true });
                                            }}
                                            className="space-y-2 border-t border-border/60 pt-4"
                                        >
                                            <FormField id="ing-import" label="Bulk Import (.csv / .xlsx)">
                                                <Input
                                                    id="ing-import"
                                                    type="file"
                                                    accept=".csv,.xlsx"
                                                    required
                                                    onChange={(e) => importForm.setData('file', e.target.files?.[0] ?? null)}
                                                />
                                            </FormField>
                                            <Button type="submit" variant="outline" size="xs" disabled={importForm.processing}>
                                                <ZoloIcon name="spreadsheet" />
                                                Import Ingredients
                                            </Button>
                                        </form>
                                    ) : null}
                                </CardContent>
                            </Card>
                        ) : null}

                        <Card className={`border-border/60 shadow-2xs ${canAdd ? 'lg:col-span-8' : 'lg:col-span-12'}`}>
                            <CardHeader className="border-b border-border/60 pb-4">
                                <CardTitle className="text-base font-semibold">Ingredient List</CardTitle>
                            </CardHeader>
                            <CardContent className="p-0">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Code</TableHead>
                                            <TableHead>Name</TableHead>
                                            <TableHead>Category</TableHead>
                                            <TableHead>Unit</TableHead>
                                            <TableHead className="text-right">Price</TableHead>
                                            <TableHead className="text-right">Alert</TableHead>
                                            <TableHead className="text-right">Actions</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {ingredients.map((ing) => (
                                            <TableRow key={ing.id}>
                                                <TableCell className="font-mono text-xs">{ing.code}</TableCell>
                                                <TableCell className="font-medium">{ing.name}</TableCell>
                                                <TableCell>{ing.category_name ?? '—'}</TableCell>
                                                <TableCell>{ing.unit_name ?? '—'}</TableCell>
                                                <TableCell className="text-right font-mono">{Number(ing.purchase_price).toFixed(2)}</TableCell>
                                                <TableCell className="text-right font-mono">{Number(ing.alert_quantity).toFixed(2)}</TableCell>
                                                <TableCell className="text-right">
                                                    <div className="flex justify-end gap-1">
                                                        {canEdit ? (
                                                            <Button
                                                                variant="outline"
                                                                size="xs"
                                                                type="button"
                                                                onClick={() => {
                                                                    setEditing(ing);
                                                                    form.setData({
                                                                        code: ing.code,
                                                                        name: ing.name,
                                                                        category_id: String(ing.category_id),
                                                                        unit_id: String(ing.unit_id),
                                                                        purchase_unit_id: String(ing.purchase_unit_id ?? ing.unit_id),
                                                                        conversion_rate: String(ing.conversion_rate ?? 1),
                                                                        purchase_price: String(Number(ing.purchase_price).toFixed(2)),
                                                                        alert_quantity: String(ing.alert_quantity ?? 5),
                                                                    });
                                                                }}
                                                            >
                                                                Edit
                                                            </Button>
                                                        ) : null}
                                                        {canDelete ? (
                                                            <ConfirmDangerDialog
                                                                triggerLabel="Archive"
                                                                title={`Archive ${ing.name}?`}
                                                                description="Removes from active recipes and purchases while keeping stock history intact."
                                                                confirmLabel="Archive"
                                                                onConfirm={() => router.delete(`/catalog/ingredients/${ing.id}`)}
                                                            />
                                                        ) : null}
                                                    </div>
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </CardContent>
                        </Card>
                    </div>
                </TabsContent>

                <TabsContent value="categories">
                    <div className="grid gap-6 lg:grid-cols-12">
                        {canManageCategories ? (
                            <Card className="border-border/60 shadow-2xs lg:col-span-4">
                                <CardHeader className="border-b border-border/60 pb-4">
                                    <CardTitle className="text-base font-semibold">
                                        {editingCat ? `Edit ${editingCat.category_name}` : 'Add Ingredient Category'}
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="pt-5">
                                    <form
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            if (editingCat) {
                                                catForm.put(`/catalog/ingredient-categories/${editingCat.id}`, {
                                                    onSuccess: () => {
                                                        setEditingCat(null);
                                                        catForm.reset();
                                                    },
                                                });
                                            } else {
                                                catForm.post('/catalog/ingredient-categories', {
                                                    onSuccess: () => catForm.reset(),
                                                });
                                            }
                                        }}
                                        className="space-y-3"
                                    >
                                        <FormField id="ic-name" label="Category Name" required error={catForm.errors.category_name}>
                                            <Input id="ic-name" required value={catForm.data.category_name} onChange={(e) => catForm.setData('category_name', e.target.value)} />
                                        </FormField>
                                        <FormField id="ic-desc" label="Description">
                                            <Input id="ic-desc" value={catForm.data.description} onChange={(e) => catForm.setData('description', e.target.value)} />
                                        </FormField>
                                        <div className="flex gap-2">
                                            <ActionButton type="submit" icon={<ZoloIcon name="check" />}>
                                                {editingCat ? 'Update Category' : 'Save Category'}
                                            </ActionButton>
                                            {editingCat ? (
                                                <Button type="button" variant="outline" size="sm" onClick={() => { setEditingCat(null); catForm.reset(); }}>
                                                    Cancel
                                                </Button>
                                            ) : null}
                                        </div>
                                    </form>
                                </CardContent>
                            </Card>
                        ) : null}

                        <Card className={`border-border/60 shadow-2xs ${canManageCategories ? 'lg:col-span-8' : 'lg:col-span-12'}`}>
                            <CardContent className="p-0">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Category Name</TableHead>
                                            <TableHead>Description</TableHead>
                                            <TableHead className="text-right">Actions</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {ingredientCategories.map((c) => (
                                            <TableRow key={c.id}>
                                                <TableCell className="font-medium">{c.category_name}</TableCell>
                                                <TableCell className="text-muted-foreground">{c.description || '—'}</TableCell>
                                                <TableCell className="text-right">
                                                    <div className="flex justify-end gap-1">
                                                        {canManageCategories ? (
                                                            <>
                                                                <Button
                                                                    variant="outline"
                                                                    size="xs"
                                                                    type="button"
                                                                    onClick={() => {
                                                                        setEditingCat(c);
                                                                        catForm.setData({ category_name: c.category_name, description: c.description ?? '' });
                                                                    }}
                                                                >
                                                                    Edit
                                                                </Button>
                                                                <ConfirmDangerDialog
                                                                    triggerLabel="Archive"
                                                                    title={`Archive ${c.category_name}?`}
                                                                    description="Category will be hidden from new ingredients."
                                                                    confirmLabel="Archive"
                                                                    onConfirm={() => router.delete(`/catalog/ingredient-categories/${c.id}`)}
                                                                />
                                                            </>
                                                        ) : null}
                                                    </div>
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </CardContent>
                        </Card>
                    </div>
                </TabsContent>
            </Tabs>
        </MerchantShell>
    );
}
