import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { MerchantShell } from '@/components/patterns/MerchantShell';
import { ConfirmDangerDialog, PageHeader, StatusBadge } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

interface SupplierDetail {
    id: number;
    name: string;
    contact_person: string;
    phone: string;
    email?: string | null;
    address?: string | null;
    description?: string | null;
}

export default function SupplierShow({
    supplier,
    canEdit,
    canArchive,
    errors,
}: {
    supplier: SupplierDetail;
    canEdit: boolean;
    canArchive: boolean;
    errors?: Record<string, string>;
}) {
    const [archiving, setArchiving] = useState(false);

    const handleArchive = () => {
        setArchiving(true);
        router.delete(`/suppliers/${supplier.id}`, {
            onFinish: () => setArchiving(false),
        });
    };

    return (
        <MerchantShell header="Supplier details">
            <Head title={supplier.name} />
            <PageHeader
                title={supplier.name}
                subtitle="Vendor profile & archive controls"
                actions={
                    <>
                        <Button variant="outline" size="sm" asChild>
                            <Link href="/suppliers">
                                <ZoloIcon name="back" />
                                All suppliers
                            </Link>
                        </Button>
                        {canEdit ? (
                            <Button variant="secondary" size="sm" asChild>
                                <Link href={`/suppliers/${supplier.id}/edit`}>
                                    <ZoloIcon name="pencil" />
                                    Edit supplier
                                </Link>
                            </Button>
                        ) : null}
                    </>
                }
            />

            <Card className="max-w-2xl border-border/60 shadow-2xs">
                <CardHeader className="flex flex-row items-center justify-between space-y-0 border-b border-border/60 pb-4">
                    <CardTitle className="text-base font-semibold">Contact Profile</CardTitle>
                    <StatusBadge tone="live">Active</StatusBadge>
                </CardHeader>
                <CardContent className="space-y-4 pt-5">
                    {errors?.supplier ? (
                        <Alert variant="destructive">
                            <ZoloIcon name="alert" />
                            <AlertDescription>{errors.supplier}</AlertDescription>
                        </Alert>
                    ) : null}

                    <dl className="grid gap-4 sm:grid-cols-2">
                        <div>
                            <dt className="text-xs font-medium text-muted-foreground">Contact person</dt>
                            <dd className="mt-1 text-sm font-medium">{supplier.contact_person || '—'}</dd>
                        </div>
                        <div>
                            <dt className="text-xs font-medium text-muted-foreground">Phone</dt>
                            <dd className="mt-1 font-mono text-sm">{supplier.phone || '—'}</dd>
                        </div>
                        <div>
                            <dt className="text-xs font-medium text-muted-foreground">Email</dt>
                            <dd className="mt-1 text-sm">{supplier.email || '—'}</dd>
                        </div>
                        <div>
                            <dt className="text-xs font-medium text-muted-foreground">Address</dt>
                            <dd className="mt-1 text-sm">{supplier.address || '—'}</dd>
                        </div>
                        <div className="sm:col-span-2">
                            <dt className="text-xs font-medium text-muted-foreground">Description</dt>
                            <dd className="mt-1 text-sm">{supplier.description || '—'}</dd>
                        </div>
                    </dl>

                    {canArchive ? (
                        <div className="border-t border-border/60 pt-4">
                            <ConfirmDangerDialog
                                triggerLabel="Archive supplier"
                                title={`Archive ${supplier.name}?`}
                                description="Historical purchases remain intact, while new purchase orders cannot select this supplier."
                                confirmLabel="Confirm Archive"
                                processing={archiving}
                                onConfirm={handleArchive}
                            />
                        </div>
                    ) : null}
                </CardContent>
            </Card>
        </MerchantShell>
    );
}
