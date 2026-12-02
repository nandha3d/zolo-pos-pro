import { Head, Link } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { MerchantShell } from '@/components/patterns/MerchantShell';
import { DataListPage, StatusBadge } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { Button } from '@/components/ui/button';
import { ActionButton } from '@/components/ui/button-group';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

interface SupplierRow {
    id: number;
    name: string;
    contact_person: string;
    phone: string;
    email?: string | null;
    address?: string | null;
}

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

export default function SuppliersIndex({
    suppliers,
    links,
    canAdd,
    canEdit,
}: {
    suppliers: SupplierRow[];
    links: PaginationLink[];
    canAdd: boolean;
    canEdit: boolean;
}) {
    const [search, setSearch] = useState('');

    const filtered = useMemo(() => {
        const q = search.trim().toLowerCase();
        if (!q) {
            return suppliers;
        }
        return suppliers.filter(
            (s) =>
                s.name.toLowerCase().includes(q) ||
                s.contact_person.toLowerCase().includes(q) ||
                s.phone.toLowerCase().includes(q),
        );
    }, [suppliers, search]);

    return (
        <MerchantShell header="Suppliers">
            <Head title="Suppliers" />
            <DataListPage
                title="Suppliers"
                subtitle="Vendor directory, contacts, and payable accounts"
                cardTitle="Supplier List"
                searchValue={search}
                onSearchChange={setSearch}
                searchPlaceholder="Search supplier name or phone..."
                actions={
                    canAdd ? (
                        <Button size="sm" asChild>
                            <Link href="/suppliers/create">
                                <ZoloIcon name="add" />
                                Add supplier
                            </Link>
                        </Button>
                    ) : null
                }
                footer={
                    links.length > 3 ? (
                        <div className="flex flex-wrap items-center justify-end gap-1">
                            {links.map((link, idx) =>
                                link.url ? (
                                    <Button
                                        key={idx}
                                        variant={link.active ? 'default' : 'outline'}
                                        size="xs"
                                        asChild
                                    >
                                        <Link href={link.url}>{link.label.replace(/&laquo;|&raquo;/g, '').trim()}</Link>
                                    </Button>
                                ) : null,
                            )}
                        </div>
                    ) : null
                }
            >
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Supplier</TableHead>
                            <TableHead>Contact</TableHead>
                            <TableHead>Phone</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead className="text-right">Actions</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {filtered.length === 0 ? (
                            <TableRow>
                                <TableCell colSpan={5} className="py-8 text-center text-muted-foreground">
                                    No suppliers found.
                                </TableCell>
                            </TableRow>
                        ) : (
                            filtered.map((supplier) => (
                                <TableRow key={supplier.id}>
                                    <TableCell className="font-medium">
                                        <Button variant="link" size="xs" className="h-auto p-0" asChild>
                                            <Link href={`/suppliers/${supplier.id}`}>{supplier.name}</Link>
                                        </Button>
                                    </TableCell>
                                    <TableCell>{supplier.contact_person}</TableCell>
                                    <TableCell className="font-mono text-xs">{supplier.phone}</TableCell>
                                    <TableCell>
                                        <StatusBadge tone="live">Active</StatusBadge>
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {canEdit ? (
                                            <Button variant="ghost" size="xs" asChild>
                                                <Link href={`/suppliers/${supplier.id}/edit`}>
                                                    <ZoloIcon name="pencil" />
                                                    Edit {supplier.name}
                                                </Link>
                                            </Button>
                                        ) : (
                                            <span className="text-xs text-muted-foreground">View Only</span>
                                        )}
                                    </TableCell>
                                </TableRow>
                            ))
                        )}
                    </TableBody>
                </Table>
            </DataListPage>
        </MerchantShell>
    );
}
