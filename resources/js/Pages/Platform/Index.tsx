import { Head, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import { MetricsRow } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';

interface PageSharedProps {
    csrfToken: string;
    [key: string]: unknown;
}

type PlatformTab =
    | 'overview'
    | 'tenants'
    | 'plans'
    | 'billing'
    | 'devices'
    | 'integrations'
    | 'support'
    | 'audit'
    | 'system'
    | 'access';

export default function PlatformIndex({ appEnv = 'production' }: { appEnv?: string }) {
    const { props } = usePage<PageSharedProps>();
    const [tab, setTab] = useState<PlatformTab>('overview');
    const [operatorText, setOperatorText] = useState('Loading operator...');
    const [payload, setPayload] = useState<Record<string, unknown> | null>(null);
    const [error, setError] = useState<string | null>(null);

    const platformFetch = useCallback(
        async (url: string, init: RequestInit = {}) => {
            const res = await fetch(url, {
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': props.csrfToken,
                    ...(init.headers as Record<string, string> | undefined),
                },
                ...init,
            });
            const data = (await res.json().catch(() => ({}))) as Record<string, unknown>;
            if (!res.ok) {
                throw new Error(typeof data.message === 'string' ? data.message : `Request failed (${res.status})`);
            }
            return data;
        },
        [props.csrfToken],
    );

    useEffect(() => {
        platformFetch('/platform/api/v1/auth/me')
            .then((me) => {
                const user = (me.user ?? {}) as { full_name?: string; roles?: string[] };
                setOperatorText(`${user.full_name ?? 'Operator'} (${(user.roles ?? []).join(', ')})`);
            })
            .catch(() => {
                window.location.href = '/platform/login';
            });
    }, [platformFetch]);

    useEffect(() => {
        const endpoints: Record<PlatformTab, string> = {
            overview: '/platform/api/v1/dashboard',
            tenants: '/platform/api/v1/tenants',
            plans: '/platform/api/v1/plans',
            billing: '/platform/api/v1/billing',
            devices: '/platform/api/v1/devices',
            integrations: '/platform/api/v1/integrations',
            support: '/platform/api/v1/support-sessions',
            audit: '/platform/api/v1/audit-events',
            system: '/platform/api/v1/system/status',
            access: '/platform/api/v1/access/users',
        };
        setError(null);
        setPayload(null);
        platformFetch(endpoints[tab])
            .then(setPayload)
            .catch((err) => setError(err instanceof Error ? err.message : 'Unable to load section.'));
    }, [tab, platformFetch]);

    const handleLogout = async () => {
        await platformFetch('/platform/api/v1/auth/logout', { method: 'POST', body: '{}' }).catch(() => null);
        window.location.href = '/platform/login';
    };

    const renderListTable = (headers: string[], rows: Array<Array<string | number>>, emptyLabel: string) => (
        <Card className="border-border/60 shadow-2xs">
            <CardContent className="p-0">
                <Table>
                    <TableHeader>
                        <TableRow>
                            {headers.map((h) => (
                                <TableHead key={h}>{h}</TableHead>
                            ))}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {rows.length === 0 ? (
                            <TableRow>
                                <TableCell colSpan={headers.length} className="h-24 text-center text-muted-foreground">
                                    {emptyLabel}
                                </TableCell>
                            </TableRow>
                        ) : (
                            rows.map((cells, idx) => (
                                <TableRow key={idx}>
                                    {cells.map((cell, ci) => (
                                        <TableCell key={ci} className="text-xs">
                                            {String(cell)}
                                        </TableCell>
                                    ))}
                                </TableRow>
                            ))
                        )}
                    </TableBody>
                </Table>
            </CardContent>
        </Card>
    );

    const renderTabBody = () => {
        if (!payload) {
            return <div className="py-8 text-sm text-muted-foreground">Loading platform control-plane metrics...</div>;
        }
        const rows = (payload.data as Array<Record<string, unknown>> | undefined) ?? [];

        if (tab === 'overview') {
            const dev = (payload.devices as { active?: number; revoked?: number } | undefined) ?? {};
            const statuses = Object.entries((payload.subscriptions_by_status as Record<string, unknown> | undefined) ?? {});
            const q = (payload.queue as { pending_jobs?: number; failed_jobs?: number } | undefined) ?? {};
            return (
                <div className="space-y-6">
                    <MetricsRow
                        metrics={[
                            { label: 'Total Tenants', value: String(payload.tenants_total ?? 0) },
                            { label: 'Outlets', value: String(payload.outlets_total ?? 0) },
                            { label: 'Active / Revoked Devices', value: `${dev.active ?? 0} / ${dev.revoked ?? 0}` },
                            { label: 'Pending Approvals', value: String(payload.pending_approvals ?? 0) },
                        ]}
                    />
                    <Card className="border-border/60 shadow-2xs">
                        <CardHeader>
                            <CardTitle className="text-base font-semibold">Subscription Breakdown &amp; Queue Health</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <div className="flex flex-wrap gap-2">
                                {statuses.length === 0 ? (
                                    <span className="text-xs text-muted-foreground">No subscriptions yet</span>
                                ) : (
                                    statuses.map(([k, v]) => (
                                        <Badge key={k} variant="secondary">
                                            {k}: {String(v)}
                                        </Badge>
                                    ))
                                )}
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Failed SaaS Payments: {String(payload.failed_saas_payments ?? 0)} | Webhook Failures:{' '}
                                {String(payload.webhook_failures ?? 0)} | Pending Jobs: {q.pending_jobs ?? 0} | Failed Jobs:{' '}
                                {q.failed_jobs ?? 0}
                            </p>
                        </CardContent>
                    </Card>
                </div>
            );
        }

        if (tab === 'tenants') {
            return renderListTable(
                ['ID', 'Slug', 'Business Name', 'Subscription', 'Plan', 'Outlets', 'Devices'],
                rows.map((t) => [
                    String(t.id ?? ''),
                    String(t.slug ?? ''),
                    String(t.business_name ?? ''),
                    String(t.subscription_status ?? ''),
                    String(t.plan_name ?? '-'),
                    Number(t.outlet_count ?? 0),
                    Number(t.active_device_count ?? 0),
                ]),
                'No tenants registered yet.',
            );
        }
        if (tab === 'plans') {
            return renderListTable(
                ['Code', 'Name', 'Status', 'Published Version Price'],
                rows.map((p) => {
                    const versions = (p.versions as Array<Record<string, unknown>> | undefined) ?? [];
                    const latest = versions[0];
                    return [
                        String(p.code ?? ''),
                        String(p.name ?? ''),
                        String(p.status ?? ''),
                        latest
                            ? `${String(latest.currency_code ?? '')} ${(Number(latest.price_minor ?? 0) / 100).toFixed(2)} (${String(latest.billing_interval ?? '')})`
                            : '-',
                    ];
                }),
                'No plans defined yet.',
            );
        }
        if (tab === 'billing') {
            const invoices = (payload.invoices as Array<Record<string, unknown>> | undefined) ?? [];
            return renderListTable(
                ['Invoice #', 'Tenant', 'Total', 'Paid', 'Status', 'Due At'],
                invoices.map((inv) => [
                    String(inv.invoice_number ?? ''),
                    String(inv.slug ?? ''),
                    `${String(inv.currency_code ?? '')} ${(Number(inv.total_minor ?? 0) / 100).toFixed(2)}`,
                    `${String(inv.currency_code ?? '')} ${(Number(inv.paid_minor ?? 0) / 100).toFixed(2)}`,
                    String(inv.status ?? ''),
                    String(inv.due_at ?? '-'),
                ]),
                'No SaaS invoices generated yet.',
            );
        }
        if (tab === 'devices') {
            return renderListTable(
                ['Device UUID', 'Tenant', 'Outlet', 'Type', 'Name', 'Status'],
                rows.map((d) => [
                    String(d.device_uuid ?? ''),
                    String(d.company_slug ?? ''),
                    String(d.outlet_name ?? ''),
                    String(d.device_type ?? ''),
                    String(d.device_name ?? ''),
                    String(d.status ?? ''),
                ]),
                'No POS devices registered yet.',
            );
        }
        if (tab === 'integrations') {
            const apps = (payload.apps as Array<Record<string, unknown>> | undefined) ?? [];
            return (
                <div className="space-y-3">
                    <p className="text-xs text-muted-foreground">
                        External Partner Portal Enabled: {payload.partner_portal_enabled ? 'Yes' : 'Disabled by default'}
                    </p>
                    {renderListTable(
                        ['Slug', 'Name', 'Owner', 'Environment', 'Status'],
                        apps.map((a) => [
                            String(a.slug ?? ''),
                            String(a.name ?? ''),
                            String(a.owner_name ?? ''),
                            String(a.environment ?? ''),
                            String(a.status ?? ''),
                        ]),
                        'No external integration apps registered.',
                    )}
                </div>
            );
        }
        if (tab === 'support') {
            return renderListTable(
                ['Session UUID', 'Tenant', 'Ticket', 'Consent', 'Expires At', 'Revoked At'],
                rows.map((s) => [
                    String(s.session_uuid ?? ''),
                    String(s.company_slug ?? ''),
                    String(s.ticket_reference ?? ''),
                    s.tenant_consent_granted ? 'Granted' : 'Pending',
                    String(s.expires_at ?? '-'),
                    String(s.revoked_at ?? '-'),
                ]),
                'No support sessions recorded.',
            );
        }
        if (tab === 'audit') {
            return renderListTable(
                ['Time', 'Action', 'Actor ID', 'Company ID', 'Target', 'Correlation'],
                rows.map((e) => [
                    String(e.occurred_at ?? ''),
                    String(e.action ?? ''),
                    String(e.actor_platform_user_id ?? '-'),
                    String(e.company_id ?? '-'),
                    `${String(e.target_type ?? '')}:${String(e.target_id ?? '')}`,
                    String(e.correlation_id ?? ''),
                ]),
                'No platform audit events recorded.',
            );
        }
        if (tab === 'system') {
            return renderListTable(
                ['Environment', 'Version', 'PHP'],
                [[String(payload.environment ?? ''), String(payload.version ?? ''), String(payload.php_version ?? '')]],
                'Unavailable',
            );
        }
        const users = (payload.users as Array<Record<string, unknown>> | undefined) ?? [];
        return renderListTable(
            ['ID', 'Email', 'Full Name', 'Role', 'Status', 'MFA Enforced'],
            users.map((u) => [
                String(u.id ?? ''),
                String(u.email ?? ''),
                String(u.full_name ?? ''),
                String(u.role_slug ?? 'none'),
                String(u.status ?? ''),
                u.mfa_enforced ? 'Yes' : 'No',
            ]),
            'No platform operators found.',
        );
    };

    return (
        <div className="min-h-screen bg-background" data-testid="platform-portal-shell">
            <Head title="Zolo Platform Control Plane" />
            <header className="border-b border-border/60 bg-card px-6 py-4">
                <div className="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-3">
                    <div className="flex items-center gap-2">
                        <ZoloIcon name="shield" />
                        <span className="text-base font-bold">Zolo Platform Control</span>
                        <Badge variant="secondary">{appEnv}</Badge>
                        <Badge variant="default">MFA Verified</Badge>
                    </div>
                    <div className="flex items-center gap-3">
                        <span className="text-xs text-muted-foreground">{operatorText}</span>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            data-testid="platform-logout-btn"
                            onClick={() => void handleLogout()}
                        >
                            Sign Out
                        </Button>
                    </div>
                </div>
            </header>

            <main className="mx-auto max-w-7xl space-y-6 p-6">
                {error ? (
                    <Alert variant="destructive">
                        <AlertDescription>{error}</AlertDescription>
                    </Alert>
                ) : null}

                <Tabs value={tab} onValueChange={(v) => setTab(v as PlatformTab)} className="space-y-4">
                    <TabsList className="flex flex-wrap">
                        <TabsTrigger value="overview">Overview</TabsTrigger>
                        <TabsTrigger value="tenants">Tenants</TabsTrigger>
                        <TabsTrigger value="plans">Plans &amp; Subscriptions</TabsTrigger>
                        <TabsTrigger value="billing">Invoices &amp; Payments</TabsTrigger>
                        <TabsTrigger value="devices">Devices</TabsTrigger>
                        <TabsTrigger value="integrations">Integrations</TabsTrigger>
                        <TabsTrigger value="support">Support</TabsTrigger>
                        <TabsTrigger value="audit">Audit</TabsTrigger>
                        <TabsTrigger value="system">System Health</TabsTrigger>
                        <TabsTrigger value="access">Access Management</TabsTrigger>
                    </TabsList>
                    <TabsContent value={tab}>{renderTabBody()}</TabsContent>
                </Tabs>
            </main>
        </div>
    );
}
