import { Head, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import { MerchantShell } from '@/components/patterns/MerchantShell';
import { PageHeader } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { ActionButton } from '@/components/ui/button-group';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

interface EntitlementSpec {
    type?: string;
    bool?: boolean;
    limit?: number | string;
}

interface SubscriptionInfo {
    plan_name?: string;
    plan_version?: number | string;
    status?: string;
    current_period_end?: string | null;
    entitlement_revision?: number | string;
    restriction_reason?: string | null;
    entitlements?: Record<string, EntitlementSpec>;
    usage?: Record<string, number | string>;
}

interface InvoiceInfo {
    invoice_number?: string;
    currency_code?: string;
    total_minor?: number | string;
    status?: string;
}

interface PageSharedProps {
    csrfToken: string;
    [key: string]: unknown;
}

export default function SettingsSubscription({ heading = 'Subscription & Billing' }: { heading?: string }) {
    const { props } = usePage<PageSharedProps>();
    const [sub, setSub] = useState<SubscriptionInfo>({});
    const [invoices, setInvoices] = useState<InvoiceInfo[]>([]);
    const [error, setError] = useState<string | null>(null);
    const [loading, setLoading] = useState(true);

    const load = useCallback(async () => {
        setLoading(true);
        setError(null);
        try {
            const res = await fetch('/api/v1/subscription', {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            const data = (await res.json().catch(() => ({}))) as {
                message?: string;
                subscription?: SubscriptionInfo;
                invoices?: InvoiceInfo[];
            };
            if (!res.ok) throw new Error(data.message ?? 'Unable to load subscription.');
            setSub(data.subscription ?? {});
            setInvoices(data.invoices ?? []);
        } catch (err) {
            setError(err instanceof Error ? err.message : 'Unable to load subscription.');
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        void load();
    }, [load]);

    const requestRenewal = async () => {
        setError(null);
        const res = await fetch('/api/v1/subscription/invoices/renewal', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': props.csrfToken,
            },
            body: '{}',
        });
        if (!res.ok) {
            const d = (await res.json().catch(() => ({}))) as { message?: string };
            setError(d.message ?? 'Unable to generate renewal invoice.');
            return;
        }
        await load();
    };

    const entitlementEntries = Object.entries(sub.entitlements ?? {});
    const usage = sub.usage ?? {};

    return (
        <MerchantShell header="Subscription & Billing">
            <Head title={heading} />
            <div data-testid="subscription-page" className="space-y-6">
                <PageHeader
                    title={heading}
                    subtitle="Plan status, quota entitlements, and SaaS renewal invoices"
                    actions={
                        <ActionButton id="btn-request-renewal" size="sm" onClick={requestRenewal} icon={<ZoloIcon name="sales" />}>
                            Generate Renewal Invoice
                        </ActionButton>
                    }
                />

                {error ? (
                    <Alert variant="destructive">
                        <AlertDescription>{error}</AlertDescription>
                    </Alert>
                ) : null}

                {sub.restriction_reason ? (
                    <Alert variant="destructive">
                        <AlertDescription>{sub.restriction_reason}</AlertDescription>
                    </Alert>
                ) : null}

                <Card className="border-border/60 shadow-2xs">
                    <CardHeader className="flex flex-row items-center justify-between">
                        <div>
                            <CardTitle className="text-lg font-semibold">
                                {loading ? 'Loading subscription...' : `${sub.plan_name ?? 'Plan'} (v${sub.plan_version ?? 1})`}
                            </CardTitle>
                            <CardDescription>
                                Period End: {sub.current_period_end ?? 'N/A'} | Entitlement Rev: {sub.entitlement_revision ?? 1}
                            </CardDescription>
                        </div>
                        <Badge variant="default">{sub.status ?? '-'}</Badge>
                    </CardHeader>
                </Card>

                <div className="grid gap-6 lg:grid-cols-2">
                    <Card className="border-border/60 shadow-2xs">
                        <CardHeader className="border-b border-border/60 pb-4">
                            <CardTitle className="text-base font-semibold">Entitlement Quotas &amp; Usage</CardTitle>
                        </CardHeader>
                        <CardContent className="p-0">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Entitlement</TableHead>
                                        <TableHead className="text-right">Quota / State</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {entitlementEntries.length === 0 ? (
                                        <TableRow>
                                            <TableCell colSpan={2} className="h-20 text-center text-muted-foreground">
                                                No entitlements defined.
                                            </TableCell>
                                        </TableRow>
                                    ) : (
                                        entitlementEntries.map(([key, spec]) => (
                                            <TableRow key={key}>
                                                <TableCell className="font-mono text-xs">{key}</TableCell>
                                                <TableCell className="text-right font-mono text-xs font-semibold">
                                                    {spec.type === 'boolean'
                                                        ? spec.bool
                                                            ? 'Enabled'
                                                            : 'Disabled'
                                                        : spec.type === 'unlimited'
                                                            ? 'Unlimited'
                                                            : `${usage[key] ?? 0} / ${spec.limit ?? 0}`}
                                                </TableCell>
                                            </TableRow>
                                        ))
                                    )}
                                </TableBody>
                            </Table>
                        </CardContent>
                    </Card>

                    <Card className="border-border/60 shadow-2xs">
                        <CardHeader className="border-b border-border/60 pb-4">
                            <CardTitle className="text-base font-semibold">SaaS Invoices</CardTitle>
                        </CardHeader>
                        <CardContent className="p-0">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Invoice #</TableHead>
                                        <TableHead className="text-right">Amount</TableHead>
                                        <TableHead>Status</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {invoices.length === 0 ? (
                                        <TableRow>
                                            <TableCell colSpan={3} className="h-20 text-center text-muted-foreground">
                                                No invoices issued yet.
                                            </TableCell>
                                        </TableRow>
                                    ) : (
                                        invoices.map((inv, idx) => (
                                            <TableRow key={inv.invoice_number ?? idx}>
                                                <TableCell className="font-mono text-xs">{inv.invoice_number ?? '—'}</TableCell>
                                                <TableCell className="text-right font-mono">
                                                    {inv.currency_code} {(Number(inv.total_minor ?? 0) / 100).toFixed(2)}
                                                </TableCell>
                                                <TableCell>
                                                    <Badge variant="secondary">{inv.status ?? '—'}</Badge>
                                                </TableCell>
                                            </TableRow>
                                        ))
                                    )}
                                </TableBody>
                            </Table>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </MerchantShell>
    );
}
