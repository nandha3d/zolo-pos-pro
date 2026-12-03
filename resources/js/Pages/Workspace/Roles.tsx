import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { MerchantShell } from '@/components/patterns/MerchantShell';
import { ConfirmDangerDialog, FormField, PageHeader } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { ActionButton } from '@/components/ui/button-group';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

interface RoleRow {
    id: number;
    legacy_role_id?: number | null;
    name: string;
    slug: string;
    is_system: number | boolean;
}

interface PermissionRow {
    id: number;
    permission_key: string;
    module_name: string;
    action_name: string;
}

export default function WorkspaceRoles({
    roles,
    permissions,
    permissionsByRole,
    actorPermissionIds,
    canAdd,
    canEdit,
    canDelete,
}: {
    roles: RoleRow[];
    permissions: PermissionRow[];
    permissionsByRole: Record<number, number[]>;
    actorPermissionIds: number[];
    canAdd: boolean;
    canEdit: boolean;
    canDelete: boolean;
}) {
    const [editing, setEditing] = useState<RoleRow | null>(null);
    const form = useForm<{ role_name: string; permission_ids: number[] }>({
        role_name: '',
        permission_ids: [],
    });

    const resetForm = () => {
        setEditing(null);
        form.setData({ role_name: '', permission_ids: [] });
    };

    const togglePermission = (permId: number, checked: boolean) => {
        const next = checked
            ? Array.from(new Set([...form.data.permission_ids, permId]))
            : form.data.permission_ids.filter((id) => id !== permId);
        form.setData('permission_ids', next);
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (editing) {
            form.put(`/roles/${editing.id}`, { onSuccess: resetForm });
        } else {
            form.post('/roles', { onSuccess: resetForm });
        }
    };

    return (
        <MerchantShell header="Roles & Permissions">
            <Head title="Roles" />
            <PageHeader
                title="Roles"
                subtitle="Configure least-privilege RBAC roles bounded by your grant ceiling"
            />

            <div className="grid gap-6 lg:grid-cols-12">
                {canAdd || (editing && canEdit) ? (
                    <Card className="border-border/60 shadow-2xs lg:col-span-6">
                        <CardHeader className="border-b border-border/60 pb-4">
                            <CardTitle className="text-base font-semibold">
                                {editing ? `Edit Role: ${editing.name}` : 'Create Custom Role'}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="pt-5">
                            <form onSubmit={handleSubmit} className="space-y-4">
                                <FormField id="role_name" label="Role Name" required error={form.errors.role_name}>
                                    <Input
                                        id="role_name"
                                        required
                                        maxLength={250}
                                        value={form.data.role_name}
                                        onChange={(e) => form.setData('role_name', e.target.value)}
                                    />
                                </FormField>

                                <div className="max-h-72 space-y-2 overflow-y-auto rounded-lg border border-border/60 p-3">
                                    <div className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                                        Permissions ({form.data.permission_ids.length} selected)
                                    </div>
                                    <div className="grid gap-2 sm:grid-cols-2">
                                        {permissions.map((perm) => {
                                            const grantable = actorPermissionIds.includes(perm.id);
                                            const checked = form.data.permission_ids.includes(perm.id);
                                            return (
                                                <div key={perm.id} className="flex items-center gap-2 text-xs">
                                                    <Checkbox
                                                        id={`perm-${perm.id}`}
                                                        disabled={!grantable}
                                                        checked={checked}
                                                        onCheckedChange={(c) => togglePermission(perm.id, c === true)}
                                                    />
                                                    <Label htmlFor={`perm-${perm.id}`} className="text-xs font-normal">
                                                        {perm.module_name}: {perm.action_name}
                                                    </Label>
                                                </div>
                                            );
                                        })}
                                    </div>
                                </div>

                                <div className="flex gap-2">
                                    <ActionButton type="submit" disabled={form.processing} icon={<ZoloIcon name="check" />}>
                                        {editing ? 'Update Role' : 'Save Role'}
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

                <Card className="border-border/60 shadow-2xs lg:col-span-6">
                    <CardHeader className="border-b border-border/60 pb-4">
                        <CardTitle className="text-base font-semibold">Tenant Roles ({roles.length})</CardTitle>
                    </CardHeader>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Role Name</TableHead>
                                    <TableHead>Permissions</TableHead>
                                    <TableHead className="text-right">Actions</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {roles.map((row) => (
                                    <TableRow key={row.id}>
                                        <TableCell className="font-medium">
                                            {row.name}{' '}
                                            {row.is_system ? (
                                                <Badge variant="secondary" className="ml-1">
                                                    System
                                                </Badge>
                                            ) : null}
                                        </TableCell>
                                        <TableCell className="font-mono text-xs">
                                            {(permissionsByRole[row.id] ?? []).length}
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
                                                            form.setData({
                                                                role_name: row.name,
                                                                permission_ids: permissionsByRole[row.id] ?? [],
                                                            });
                                                        }}
                                                    >
                                                        Edit
                                                    </Button>
                                                ) : null}
                                                {canDelete && !row.is_system ? (
                                                    <ConfirmDangerDialog
                                                        triggerLabel="Archive"
                                                        title={`Archive role "${row.name}"?`}
                                                        description="Non-system role access assignments are revoked."
                                                        confirmLabel="Archive Role"
                                                        onConfirm={() => router.delete(`/roles/${row.id}`)}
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
