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

interface ModifierRow {
    id: number;
    name: string;
    price: string | number;
    description?: string | null;
}

export default function CatalogModifiers({
    modifiers,
    canAdd,
    canEdit,
    canDelete,
}: {
    modifiers: ModifierRow[];
    canAdd: boolean;
    canEdit: boolean;
    canDelete: boolean;
}) {
    const [editing, setEditing] = useState<ModifierRow | null>(null);
    const form = useForm({
        name: '',
        price: '0.00',
        description: '',
    });

    const startEdit = (row: ModifierRow) => {
        setEditing(row);
        form.setData({
            name: row.name,
            price: String(row.price ?? '0.00'),
            description: row.description ?? '',
        });
    };

    const resetForm = () => {
        setEditing(null);
        form.setData({ name: '', price: '0.00', description: '' });
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (editing) {
            form.put(`/catalog/modifiers/${editing.id}`, { onSuccess: resetForm });
        } else {
            form.post('/catalog/modifiers', { onSuccess: resetForm });
        }
    };

    return (
        <MerchantShell header="Modifiers">
            <Head title="Modifiers" />
            <PageHeader
                title="Modifiers"
                subtitle="Add-ons, extras, and custom preparation options for menu items"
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
                                {editing ? `Edit ${editing.name}` : 'Add Modifier'}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="pt-5">
                            <form onSubmit={handleSubmit} className="space-y-4">
                                <FormField id="modifier_name" label="Modifier Name" required error={form.errors.name}>
                                    <Input
                                        id="modifier_name"
                                        required
                                        maxLength={50}
                                        value={form.data.name}
                                        onChange={(e) => form.setData('name', e.target.value)}
                                    />
                                </FormField>
                                <FormField id="modifier_price" label="Price" required error={form.errors.price}>
                                    <Input
                                        id="modifier_price"
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        required
                                        value={form.data.price}
                                        onChange={(e) => form.setData('price', e.target.value)}
                                    />
                                </FormField>
                                <FormField id="modifier_description" label="Description" error={form.errors.description}>
                                    <Input
                                        id="modifier_description"
                                        maxLength={300}
                                        value={form.data.description}
                                        onChange={(e) => form.setData('description', e.target.value)}
                                    />
                                </FormField>
                                <div className="flex flex-wrap gap-2 pt-2">
                                    <ActionButton type="submit" disabled={form.processing} icon={<ZoloIcon name="check" />}>
                                        {editing ? 'Update Modifier' : 'Save Modifier'}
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

                <Card className="border-border/60 shadow-2xs lg:col-span-8">
                    <CardHeader className="border-b border-border/60 pb-4">
                        <CardTitle className="text-base font-semibold">Modifiers ({modifiers.length})</CardTitle>
                    </CardHeader>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Name</TableHead>
                                    <TableHead className="text-right">Price</TableHead>
                                    <TableHead>Description</TableHead>
                                    <TableHead className="text-right">Actions</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {modifiers.length === 0 ? (
                                    <TableRow>
                                        <TableCell colSpan={4} className="h-24 text-center text-muted-foreground">
                                            No modifiers created yet.
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    modifiers.map((row) => (
                                        <TableRow key={row.id}>
                                            <TableCell className="font-medium">{row.name}</TableCell>
                                            <TableCell className="text-right font-mono tabular-nums">
                                                {Number(row.price ?? 0).toFixed(2)}
                                            </TableCell>
                                            <TableCell className="text-muted-foreground">{row.description || '—'}</TableCell>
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
                                                            title={`Archive modifier "${row.name}"?`}
                                                            description="Archived modifiers will no longer be selectable on menus."
                                                            confirmLabel="Archive Modifier"
                                                            onConfirm={() => router.delete(`/catalog/modifiers/${row.id}`)}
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
        </MerchantShell>
    );
}
