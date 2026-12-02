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

interface UnitRow {
    id: number;
    unit_name: string;
    description?: string | null;
}

export default function CatalogUnits({
    units,
    canAdd,
    canEdit,
    canDelete,
}: {
    units: UnitRow[];
    canAdd: boolean;
    canEdit: boolean;
    canDelete: boolean;
}) {
    const [editing, setEditing] = useState<UnitRow | null>(null);
    const form = useForm({ unit_name: '', description: '' });

    const reset = () => {
        setEditing(null);
        form.setData({ unit_name: '', description: '' });
    };

    return (
        <MerchantShell header="Units">
            <Head title="Units" />
            <PageHeader
                title="Units"
                subtitle="Measurement units for purchasing and recipe consumption"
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
                                {editing ? `Edit ${editing.unit_name}` : 'Add Unit'}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="pt-5">
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    if (editing) {
                                        form.put(`/catalog/units/${editing.id}`, { onSuccess: reset });
                                    } else {
                                        form.post('/catalog/units', { onSuccess: reset });
                                    }
                                }}
                                className="space-y-4"
                            >
                                <FormField id="unit_name" label="Unit Name" required error={form.errors.unit_name}>
                                    <Input id="unit_name" maxLength={10} required value={form.data.unit_name} onChange={(e) => form.setData('unit_name', e.target.value)} />
                                </FormField>
                                <FormField id="description" label="Description" error={form.errors.description}>
                                    <Input id="description" maxLength={50} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
                                </FormField>
                                <div className="flex gap-2">
                                    <ActionButton type="submit" disabled={form.processing} icon={<ZoloIcon name="check" />}>
                                        {editing ? 'Update Unit' : 'Save Unit'}
                                    </ActionButton>
                                    {editing ? (
                                        <Button type="button" variant="outline" size="sm" onClick={reset}>
                                            Cancel
                                        </Button>
                                    ) : null}
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                ) : null}

                <Card className={`border-border/60 shadow-2xs ${canAdd ? 'lg:col-span-8' : 'lg:col-span-12'}`}>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Unit</TableHead>
                                    <TableHead>Description</TableHead>
                                    <TableHead className="text-right">Actions</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {units.map((u) => (
                                    <TableRow key={u.id}>
                                        <TableCell className="font-semibold">{u.unit_name}</TableCell>
                                        <TableCell className="text-muted-foreground">{u.description || '—'}</TableCell>
                                        <TableCell className="text-right">
                                            <div className="flex justify-end gap-1">
                                                {canEdit ? (
                                                    <Button
                                                        variant="outline"
                                                        size="xs"
                                                        type="button"
                                                        onClick={() => {
                                                            setEditing(u);
                                                            form.setData({ unit_name: u.unit_name, description: u.description ?? '' });
                                                        }}
                                                    >
                                                        Edit
                                                    </Button>
                                                ) : null}
                                                {canDelete ? (
                                                    <ConfirmDangerDialog
                                                        triggerLabel="Archive"
                                                        title={`Archive unit ${u.unit_name}?`}
                                                        description="Historical stock records retain original unit names."
                                                        confirmLabel="Archive"
                                                        onConfirm={() => router.delete(`/catalog/units/${u.id}`)}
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
