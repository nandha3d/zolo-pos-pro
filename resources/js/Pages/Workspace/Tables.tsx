import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { MerchantShell } from '@/components/patterns/MerchantShell';
import { ConfirmDangerDialog, FormField, PageHeader } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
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

interface TableRowItem {
    id: number;
    name: string;
    sit_capacity: number | string;
    position?: string | null;
    area?: number | null;
    area_name?: string | null;
}

interface SelectOption {
    id: string;
    name: string;
}

export default function WorkspaceTables({
    tables,
    areaOptions,
    issuedQr,
    canAdd,
    canEdit,
    canDelete,
}: {
    tables: TableRowItem[];
    areaOptions: SelectOption[];
    issuedQr?: string | null;
    canAdd: boolean;
    canEdit: boolean;
    canDelete: boolean;
}) {
    const [editing, setEditing] = useState<TableRowItem | null>(null);
    const form = useForm({
        name: '',
        sit_capacity: '4',
        area: areaOptions[0]?.id ?? '',
        position: 'Center',
    });

    const resetForm = () => {
        setEditing(null);
        form.setData({ name: '', sit_capacity: '4', area: areaOptions[0]?.id ?? '', position: 'Center' });
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (editing) {
            form.put(`/tables/${editing.id}`, { onSuccess: resetForm });
        } else {
            form.post('/tables', { onSuccess: resetForm });
        }
    };

    return (
        <MerchantShell header="Floor Layout & Table QR">
            <Head title="Floor Layout" />
            <PageHeader
                title="Floor Layout"
                subtitle="Configure dining tables, seating capacity, floor zones, and signed QR self-order links"
            />

            {issuedQr ? (
                <Alert className="mb-6">
                    <AlertDescription className="flex flex-wrap items-center justify-between gap-2">
                        <span className="font-mono text-xs break-all">Issued Self-Order QR URL: {issuedQr}</span>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => navigator.clipboard?.writeText(issuedQr)}
                        >
                            Copy URL
                        </Button>
                    </AlertDescription>
                </Alert>
            ) : null}

            <div className="grid gap-6 lg:grid-cols-12">
                {canAdd || (editing && canEdit) ? (
                    <Card className="border-border/60 shadow-2xs lg:col-span-4">
                        <CardHeader className="border-b border-border/60 pb-4">
                            <CardTitle className="text-base font-semibold">
                                {editing ? `Edit ${editing.name}` : 'Add Dining Table'}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="pt-5">
                            <form onSubmit={handleSubmit} className="space-y-4">
                                <FormField id="tbl_name" label="Table Name / Label" required error={form.errors.name}>
                                    <Input
                                        id="tbl_name"
                                        required
                                        maxLength={50}
                                        value={form.data.name}
                                        onChange={(e) => form.setData('name', e.target.value)}
                                    />
                                </FormField>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <FormField id="tbl_cap" label="Seat Capacity" required error={form.errors.sit_capacity}>
                                        <Input
                                            id="tbl_cap"
                                            type="number"
                                            min="1"
                                            max="50"
                                            required
                                            value={form.data.sit_capacity}
                                            onChange={(e) => form.setData('sit_capacity', e.target.value)}
                                        />
                                    </FormField>
                                    <FormField id="tbl_pos" label="Floor Position" error={form.errors.position}>
                                        <NativeSelect
                                            id="tbl_pos"
                                            value={form.data.position}
                                            onChange={(e) => form.setData('position', e.target.value)}
                                        >
                                            <option value="Center">Center</option>
                                            <option value="Window">Window</option>
                                            <option value="Corner">Corner</option>
                                            <option value="Patio">Patio</option>
                                            <option value="Counter">Counter</option>
                                        </NativeSelect>
                                    </FormField>
                                </div>
                                <FormField id="tbl_area" label="Floor Area" error={form.errors.area}>
                                    <NativeSelect
                                        id="tbl_area"
                                        value={form.data.area}
                                        onChange={(e) => form.setData('area', e.target.value)}
                                    >
                                        <option value="">Default Area</option>
                                        {areaOptions.map((a) => (
                                            <option key={a.id} value={a.id}>
                                                {a.name}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </FormField>
                                <div className="flex gap-2">
                                    <ActionButton type="submit" disabled={form.processing} icon={<ZoloIcon name="check" />}>
                                        {editing ? 'Update Table' : 'Save Table'}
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
                        <CardTitle className="text-base font-semibold">Dining Floor Tables ({tables.length})</CardTitle>
                    </CardHeader>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Table</TableHead>
                                    <TableHead>Area</TableHead>
                                    <TableHead>Position</TableHead>
                                    <TableHead className="text-right">Seats</TableHead>
                                    <TableHead className="text-right">Actions</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {tables.length === 0 ? (
                                    <TableRow>
                                        <TableCell colSpan={5} className="h-24 text-center text-muted-foreground">
                                            No tables configured for this outlet.
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    tables.map((row) => (
                                        <TableRow key={row.id}>
                                            <TableCell className="font-medium">{row.name}</TableCell>
                                            <TableCell className="text-muted-foreground">{row.area_name || '—'}</TableCell>
                                            <TableCell>
                                                <Badge variant="secondary">{row.position || 'Center'}</Badge>
                                            </TableCell>
                                            <TableCell className="text-right font-mono">{row.sit_capacity}</TableCell>
                                            <TableCell className="text-right">
                                                <div className="inline-flex items-center justify-end gap-1.5">
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() => router.post(`/tables/${row.id}/qr`)}
                                                    >
                                                        Issue QR
                                                    </Button>
                                                    {canEdit ? (
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="sm"
                                                            onClick={() => {
                                                                setEditing(row);
                                                                form.setData({
                                                                    name: row.name,
                                                                    sit_capacity: String(row.sit_capacity),
                                                                    area: row.area ? String(row.area) : '',
                                                                    position: row.position ?? 'Center',
                                                                });
                                                            }}
                                                        >
                                                            Edit
                                                        </Button>
                                                    ) : null}
                                                    {canDelete ? (
                                                        <ConfirmDangerDialog
                                                            triggerLabel="Archive"
                                                            title={`Archive table "${row.name}"?`}
                                                            description="Past dine-in sales retain this table reference."
                                                            confirmLabel="Archive Table"
                                                            onConfirm={() => router.delete(`/tables/${row.id}`)}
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
