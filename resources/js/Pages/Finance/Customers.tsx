import { Head, router, useForm } from '@inertiajs/react';
import { useMemo, useState } from 'react';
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

interface CustomerRow {
    id: number;
    name: string;
    phone: string;
    email?: string | null;
    address?: string | null;
    gst_number?: string | null;
    area_id?: number | null;
    area_name?: string | null;
    default_discount?: string | null;
    date_of_birth?: string | null;
    date_of_anniversary?: string | null;
}

interface SelectOption {
    id: string;
    name: string;
}

export default function FinanceCustomers({
    customers,
    areaOptions,
    canAdd,
    canEdit,
    canDelete,
}: {
    customers: CustomerRow[];
    areaOptions: SelectOption[];
    canAdd: boolean;
    canEdit: boolean;
    canDelete: boolean;
}) {
    const [search, setSearch] = useState('');
    const [editing, setEditing] = useState<CustomerRow | null>(null);

    const form = useForm({
        name: '',
        phone: '',
        email: '',
        address: '',
        gst_number: '',
        area_id: '',
        default_discount: '0',
        date_of_birth: '',
        date_of_anniversary: '',
    });

    const resetForm = () => {
        setEditing(null);
        form.setData({
            name: '',
            phone: '',
            email: '',
            address: '',
            gst_number: '',
            area_id: '',
            default_discount: '0',
            date_of_birth: '',
            date_of_anniversary: '',
        });
    };

    const startEdit = (row: CustomerRow) => {
        setEditing(row);
        form.setData({
            name: row.name,
            phone: row.phone,
            email: row.email ?? '',
            address: row.address ?? '',
            gst_number: row.gst_number ?? '',
            area_id: row.area_id ? String(row.area_id) : '',
            default_discount: row.default_discount ?? '0',
            date_of_birth: row.date_of_birth ?? '',
            date_of_anniversary: row.date_of_anniversary ?? '',
        });
    };

    const filtered = useMemo(() => {
        const q = search.trim().toLowerCase();
        if (!q) return customers;
        return customers.filter(
            (c) =>
                c.name.toLowerCase().includes(q) ||
                c.phone.toLowerCase().includes(q) ||
                (c.email ?? '').toLowerCase().includes(q),
        );
    }, [customers, search]);

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (editing) {
            form.put(`/customers/${editing.id}`, { onSuccess: resetForm });
        } else {
            form.post('/customers', { onSuccess: resetForm });
        }
    };

    return (
        <MerchantShell header="Customers">
            <Head title="Customers" />
            <PageHeader
                title="Customers"
                subtitle="Customer directory, tax numbers, delivery areas, and loyalty dates"
            />

            <div className="grid gap-6 lg:grid-cols-12">
                {canAdd || (editing && canEdit) ? (
                    <Card className="border-border/60 shadow-2xs lg:col-span-4">
                        <CardHeader className="border-b border-border/60 pb-4">
                            <CardTitle className="text-base font-semibold">
                                {editing ? `Edit ${editing.name}` : 'Add Customer'}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="pt-5">
                            <form onSubmit={handleSubmit} className="space-y-3">
                                <FormField id="cust_name" label="Name" required error={form.errors.name}>
                                    <Input
                                        id="cust_name"
                                        required
                                        maxLength={50}
                                        value={form.data.name}
                                        onChange={(e) => form.setData('name', e.target.value)}
                                    />
                                </FormField>
                                <FormField id="cust_phone" label="Phone" required error={form.errors.phone}>
                                    <Input
                                        id="cust_phone"
                                        required
                                        maxLength={50}
                                        value={form.data.phone}
                                        onChange={(e) => form.setData('phone', e.target.value)}
                                    />
                                </FormField>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <FormField id="cust_email" label="Email" error={form.errors.email}>
                                        <Input
                                            id="cust_email"
                                            type="email"
                                            maxLength={100}
                                            value={form.data.email}
                                            onChange={(e) => form.setData('email', e.target.value)}
                                        />
                                    </FormField>
                                    <FormField id="cust_discount" label="Default Discount" error={form.errors.default_discount}>
                                        <Input
                                            id="cust_discount"
                                            maxLength={10}
                                            placeholder="0 or 5%"
                                            value={form.data.default_discount}
                                            onChange={(e) => form.setData('default_discount', e.target.value)}
                                        />
                                    </FormField>
                                </div>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <FormField id="cust_area" label="Delivery Area" error={form.errors.area_id}>
                                        <NativeSelect
                                            id="cust_area"
                                            value={form.data.area_id}
                                            onChange={(e) => form.setData('area_id', e.target.value)}
                                        >
                                            <option value="">None</option>
                                            {areaOptions.map((a) => (
                                                <option key={a.id} value={a.id}>
                                                    {a.name}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                    </FormField>
                                    <FormField id="cust_gst" label="Tax / GST Number" error={form.errors.gst_number}>
                                        <Input
                                            id="cust_gst"
                                            maxLength={50}
                                            value={form.data.gst_number}
                                            onChange={(e) => form.setData('gst_number', e.target.value)}
                                        />
                                    </FormField>
                                </div>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <FormField id="cust_dob" label="Birth Date" error={form.errors.date_of_birth}>
                                        <Input
                                            id="cust_dob"
                                            type="date"
                                            value={form.data.date_of_birth}
                                            onChange={(e) => form.setData('date_of_birth', e.target.value)}
                                        />
                                    </FormField>
                                    <FormField id="cust_anniv" label="Anniversary" error={form.errors.date_of_anniversary}>
                                        <Input
                                            id="cust_anniv"
                                            type="date"
                                            value={form.data.date_of_anniversary}
                                            onChange={(e) => form.setData('date_of_anniversary', e.target.value)}
                                        />
                                    </FormField>
                                </div>
                                <FormField id="cust_address" label="Address" error={form.errors.address}>
                                    <Input
                                        id="cust_address"
                                        maxLength={300}
                                        value={form.data.address}
                                        onChange={(e) => form.setData('address', e.target.value)}
                                    />
                                </FormField>
                                <div className="flex flex-wrap gap-2 pt-2">
                                    <ActionButton type="submit" disabled={form.processing} icon={<ZoloIcon name="check" />}>
                                        {editing ? 'Update Customer' : 'Save Customer'}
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
                    <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-3 space-y-0 border-b border-border/60 pb-4">
                        <CardTitle className="text-base font-semibold">Customers ({filtered.length})</CardTitle>
                        <div className="w-full max-w-xs">
                            <Input
                                type="search"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Search name, phone, email..."
                                aria-label="Search customers"
                            />
                        </div>
                    </CardHeader>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Name</TableHead>
                                    <TableHead>Phone</TableHead>
                                    <TableHead>Area / Email</TableHead>
                                    <TableHead className="text-right">Discount</TableHead>
                                    <TableHead className="text-right">Actions</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {filtered.length === 0 ? (
                                    <TableRow>
                                        <TableCell colSpan={5} className="h-24 text-center text-muted-foreground">
                                            No matching customers.
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    filtered.map((row) => (
                                        <TableRow key={row.id}>
                                            <TableCell className="font-medium">{row.name}</TableCell>
                                            <TableCell className="font-mono text-xs">{row.phone}</TableCell>
                                            <TableCell className="text-xs text-muted-foreground">
                                                <div>{row.email || '—'}</div>
                                                {row.area_name ? <div>Area: {row.area_name}</div> : null}
                                            </TableCell>
                                            <TableCell className="text-right font-mono text-xs">
                                                {row.default_discount || '0'}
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
                                                    {canDelete && row.name !== 'Walk-in Customer' ? (
                                                        <ConfirmDangerDialog
                                                            triggerLabel="Archive"
                                                            title={`Archive customer "${row.name}"?`}
                                                            description="Historical invoices and receipts remain intact."
                                                            confirmLabel="Archive Customer"
                                                            onConfirm={() => router.delete(`/customers/${row.id}`)}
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
