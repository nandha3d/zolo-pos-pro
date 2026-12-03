import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { MerchantShell } from '@/components/patterns/MerchantShell';
import { ConfirmDangerDialog, FormField, PageHeader } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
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

interface UserRow {
    id: number;
    full_name: string;
    phone?: string | null;
    email_address: string;
    designation: string;
    role: string;
    active_status: string;
    will_login: string;
}

interface SelectOption {
    id: string;
    name: string;
}

export default function WorkspaceUsers({
    users,
    roleOptions,
    outletOptions,
    canAdd,
    canEdit,
    canDelete,
}: {
    users: UserRow[];
    roleOptions: SelectOption[];
    outletOptions: SelectOption[];
    canAdd: boolean;
    canEdit: boolean;
    canDelete: boolean;
}) {
    const [editing, setEditing] = useState<UserRow | null>(null);

    const createForm = useForm({
        full_name: '',
        phone: '',
        email_address: '',
        password: '',
        designation: 'Cashier',
        role_id: roleOptions[0]?.id ?? '',
        outlet_id: outletOptions[0]?.id ?? '',
        will_login: 'Yes',
        login_pin: '',
    });

    const editForm = useForm({
        full_name: '',
        phone: '',
        designation: '',
        active_status: 'Active',
        will_login: 'Yes',
    });

    const handleCreate = (e: React.FormEvent) => {
        e.preventDefault();
        createForm.post('/users', {
            onSuccess: () =>
                createForm.setData({
                    full_name: '',
                    phone: '',
                    email_address: '',
                    password: '',
                    designation: 'Cashier',
                    role_id: roleOptions[0]?.id ?? '',
                    outlet_id: outletOptions[0]?.id ?? '',
                    will_login: 'Yes',
                    login_pin: '',
                }),
        });
    };

    const handleUpdate = (e: React.FormEvent) => {
        e.preventDefault();
        if (!editing) return;
        editForm.put(`/users/${editing.id}`, {
            onSuccess: () => setEditing(null),
        });
    };

    return (
        <MerchantShell header="Staff & Users">
            <Head title="Staff" />
            <PageHeader
                title="Staff"
                subtitle="Provision staff with scoped role ceilings, outlet assignments, and POS PINs"
            />

            <div className="grid gap-6 lg:grid-cols-12">
                {editing && canEdit ? (
                    <Card className="border-border/60 shadow-2xs lg:col-span-4">
                        <CardHeader className="border-b border-border/60 pb-4">
                            <CardTitle className="text-base font-semibold">Edit {editing.full_name}</CardTitle>
                        </CardHeader>
                        <CardContent className="pt-5">
                            <form onSubmit={handleUpdate} className="space-y-3">
                                <FormField id="eu_name" label="Full Name" required error={editForm.errors.full_name}>
                                    <Input
                                        id="eu_name"
                                        required
                                        maxLength={25}
                                        value={editForm.data.full_name}
                                        onChange={(e) => editForm.setData('full_name', e.target.value)}
                                    />
                                </FormField>
                                <FormField id="eu_phone" label="Phone" required error={editForm.errors.phone}>
                                    <Input
                                        id="eu_phone"
                                        required
                                        maxLength={50}
                                        value={editForm.data.phone}
                                        onChange={(e) => editForm.setData('phone', e.target.value)}
                                    />
                                </FormField>
                                <FormField id="eu_desig" label="Designation" required error={editForm.errors.designation}>
                                    <Input
                                        id="eu_desig"
                                        required
                                        maxLength={100}
                                        value={editForm.data.designation}
                                        onChange={(e) => editForm.setData('designation', e.target.value)}
                                    />
                                </FormField>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <FormField id="eu_status" label="Account Status" error={editForm.errors.active_status}>
                                        <NativeSelect
                                            id="eu_status"
                                            value={editForm.data.active_status}
                                            onChange={(e) => editForm.setData('active_status', e.target.value)}
                                        >
                                            <option value="Active">Active</option>
                                            <option value="Inactive">Inactive</option>
                                        </NativeSelect>
                                    </FormField>
                                    <FormField id="eu_login" label="Can Sign In" error={editForm.errors.will_login}>
                                        <NativeSelect
                                            id="eu_login"
                                            value={editForm.data.will_login}
                                            onChange={(e) => editForm.setData('will_login', e.target.value)}
                                        >
                                            <option value="Yes">Yes</option>
                                            <option value="No">No</option>
                                        </NativeSelect>
                                    </FormField>
                                </div>
                                <div className="flex gap-2 pt-2">
                                    <ActionButton type="submit" disabled={editForm.processing} icon={<ZoloIcon name="check" />}>
                                        Update Staff
                                    </ActionButton>
                                    <Button type="button" variant="outline" size="sm" onClick={() => setEditing(null)}>
                                        Cancel
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                ) : canAdd ? (
                    <Card className="border-border/60 shadow-2xs lg:col-span-4">
                        <CardHeader className="border-b border-border/60 pb-4">
                            <CardTitle className="text-base font-semibold">Add Staff Member</CardTitle>
                        </CardHeader>
                        <CardContent className="pt-5">
                            <form onSubmit={handleCreate} className="space-y-3">
                                <FormField id="nu_name" label="Full Name" required error={createForm.errors.full_name}>
                                    <Input
                                        id="nu_name"
                                        required
                                        maxLength={25}
                                        value={createForm.data.full_name}
                                        onChange={(e) => createForm.setData('full_name', e.target.value)}
                                    />
                                </FormField>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <FormField id="nu_phone" label="Phone" required error={createForm.errors.phone}>
                                        <Input
                                            id="nu_phone"
                                            required
                                            maxLength={50}
                                            value={createForm.data.phone}
                                            onChange={(e) => createForm.setData('phone', e.target.value)}
                                        />
                                    </FormField>
                                    <FormField id="nu_desig" label="Designation" required error={createForm.errors.designation}>
                                        <Input
                                            id="nu_desig"
                                            required
                                            maxLength={100}
                                            value={createForm.data.designation}
                                            onChange={(e) => createForm.setData('designation', e.target.value)}
                                        />
                                    </FormField>
                                </div>
                                <FormField id="nu_email" label="Email" required error={createForm.errors.email_address}>
                                    <Input
                                        id="nu_email"
                                        type="email"
                                        required
                                        maxLength={50}
                                        value={createForm.data.email_address}
                                        onChange={(e) => createForm.setData('email_address', e.target.value)}
                                    />
                                </FormField>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <FormField id="nu_pass" label="Password (min 8)" required error={createForm.errors.password}>
                                        <Input
                                            id="nu_pass"
                                            type="password"
                                            minLength={8}
                                            required
                                            value={createForm.data.password}
                                            onChange={(e) => createForm.setData('password', e.target.value)}
                                        />
                                    </FormField>
                                    <FormField id="nu_pin" label="POS PIN (4-12)" error={createForm.errors.login_pin}>
                                        <Input
                                            id="nu_pin"
                                            maxLength={12}
                                            value={createForm.data.login_pin}
                                            onChange={(e) => createForm.setData('login_pin', e.target.value)}
                                        />
                                    </FormField>
                                </div>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <FormField id="nu_role" label="Role" error={createForm.errors.role_id}>
                                        <NativeSelect
                                            id="nu_role"
                                            value={createForm.data.role_id}
                                            onChange={(e) => createForm.setData('role_id', e.target.value)}
                                        >
                                            {roleOptions.map((r) => (
                                                <option key={r.id} value={r.id}>
                                                    {r.name}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                    </FormField>
                                    <FormField id="nu_outlet" label="Primary Outlet" error={createForm.errors.outlet_id}>
                                        <NativeSelect
                                            id="nu_outlet"
                                            value={createForm.data.outlet_id}
                                            onChange={(e) => createForm.setData('outlet_id', e.target.value)}
                                        >
                                            {outletOptions.map((o) => (
                                                <option key={o.id} value={o.id}>
                                                    {o.name}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                    </FormField>
                                </div>
                                <ActionButton type="submit" disabled={createForm.processing} icon={<ZoloIcon name="check" />}>
                                    Provision Staff
                                </ActionButton>
                            </form>
                        </CardContent>
                    </Card>
                ) : null}

                <Card className="border-border/60 shadow-2xs lg:col-span-8">
                    <CardHeader className="border-b border-border/60 pb-4">
                        <CardTitle className="text-base font-semibold">Staff Directory ({users.length})</CardTitle>
                    </CardHeader>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Name</TableHead>
                                    <TableHead>Email</TableHead>
                                    <TableHead>Designation / Role</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead className="text-right">Actions</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {users.map((row) => (
                                    <TableRow key={row.id}>
                                        <TableCell className="font-medium">{row.full_name}</TableCell>
                                        <TableCell className="font-mono text-xs">{row.email_address}</TableCell>
                                        <TableCell className="text-xs text-muted-foreground">
                                            {row.designation} ({row.role})
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant={row.active_status === 'Active' ? 'default' : 'secondary'}>
                                                {row.active_status}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <div className="inline-flex gap-1.5">
                                                {canEdit ? (
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() => {
                                                            setEditing(row);
                                                            editForm.setData({
                                                                full_name: row.full_name,
                                                                phone: row.phone ?? '',
                                                                designation: row.designation,
                                                                active_status: row.active_status,
                                                                will_login: row.will_login,
                                                            });
                                                        }}
                                                    >
                                                        Edit
                                                    </Button>
                                                ) : null}
                                                {canDelete ? (
                                                    <ConfirmDangerDialog
                                                        triggerLabel="Archive"
                                                        title={`Archive staff "${row.full_name}"?`}
                                                        description="Archived staff accounts lose active memberships immediately."
                                                        confirmLabel="Archive Staff"
                                                        onConfirm={() => router.delete(`/users/${row.id}`)}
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
