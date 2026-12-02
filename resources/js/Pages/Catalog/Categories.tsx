import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { MerchantShell } from '@/components/patterns/MerchantShell';
import { ConfirmDangerDialog, FormField, PageHeader } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { Button } from '@/components/ui/button';
import { ActionButton } from '@/components/ui/button-group';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

interface CategoryRow {
    id: number;
    category_name: string;
    description?: string | null;
    order_by?: number | null;
}

export default function CatalogCategories({
    categories,
    canAdd,
    canEdit,
    canDelete,
}: {
    categories: CategoryRow[];
    canAdd: boolean;
    canEdit: boolean;
    canDelete: boolean;
}) {
    const [editing, setEditing] = useState<CategoryRow | null>(null);
    const form = useForm({
        category_name: '',
        description: '',
        order_by: '0',
    });

    const startEdit = (row: CategoryRow) => {
        setEditing(row);
        form.setData({
            category_name: row.category_name,
            description: row.description ?? '',
            order_by: String(row.order_by ?? 0),
        });
    };

    const resetForm = () => {
        setEditing(null);
        form.setData({ category_name: '', description: '', order_by: '0' });
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (editing) {
            form.put(`/catalog/categories/${editing.id}`, { onSuccess: resetForm });
        } else {
            form.post('/catalog/categories', { onSuccess: resetForm });
        }
    };

    return (
        <MerchantShell header="Menu Categories">
            <Head title="Menu Categories" />
            <PageHeader
                title="Menu Categories"
                subtitle="POS category ordering and catalog groups"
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
                    <Card className="border-border/60 shadow-2xs lg:col-span-4">
                        <CardHeader className="border-b border-border/60 pb-4">
                            <CardTitle className="text-base font-semibold">
                                {editing ? `Edit ${editing.category_name}` : 'Add Category'}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="pt-5">
                            <form onSubmit={handleSubmit} className="space-y-4">
                                <FormField id="category_name" label="Category Name" required error={form.errors.category_name}>
                                    <Input
                                        id="category_name"
                                        required
                                        maxLength={50}
                                        value={form.data.category_name}
                                        onChange={(e) => form.setData('category_name', e.target.value)}
                                    />
                                </FormField>
                                <FormField id="order_by" label="POS Sort Order" error={form.errors.order_by}>
                                    <Input
                                        id="order_by"
                                        type="number"
                                        min="0"
                                        value={form.data.order_by}
                                        onChange={(e) => form.setData('order_by', e.target.value)}
                                    />
                                </FormField>
                                <FormField id="description" label="Description" error={form.errors.description}>
                                    <Input
                                        id="description"
                                        maxLength={50}
                                        value={form.data.description}
                                        onChange={(e) => form.setData('description', e.target.value)}
                                    />
                                </FormField>
                                <div className="flex gap-2">
                                    <ActionButton type="submit" disabled={form.processing} icon={<ZoloIcon name="check" />}>
                                        {editing ? 'Update Category' : 'Save Category'}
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

                <Card className={`border-border/60 shadow-2xs ${canAdd ? 'lg:col-span-8' : 'lg:col-span-12'}`}>
                    <CardHeader className="border-b border-border/60 pb-4">
                        <CardTitle className="text-base font-semibold">Categories</CardTitle>
                    </CardHeader>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Order</TableHead>
                                    <TableHead>Name</TableHead>
                                    <TableHead>Description</TableHead>
                                    <TableHead className="text-right">Actions</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {categories.map((cat) => (
                                    <TableRow key={cat.id}>
                                        <TableCell className="font-mono">{cat.order_by ?? 0}</TableCell>
                                        <TableCell className="font-medium">{cat.category_name}</TableCell>
                                        <TableCell className="text-muted-foreground">{cat.description || '—'}</TableCell>
                                        <TableCell className="text-right">
                                            <div className="flex justify-end gap-1">
                                                {canEdit ? (
                                                    <Button variant="outline" size="xs" type="button" onClick={() => startEdit(cat)}>
                                                        Edit
                                                    </Button>
                                                ) : null}
                                                {canDelete ? (
                                                    <ConfirmDangerDialog
                                                        triggerLabel="Archive"
                                                        title={`Archive ${cat.category_name}?`}
                                                        description="Hidden from new POS/menu assignment while preserving history."
                                                        confirmLabel="Archive"
                                                        onConfirm={() => router.delete(`/catalog/categories/${cat.id}`)}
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
        </MerchantShell>
    );
}
