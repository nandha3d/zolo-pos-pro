import { Head, Link } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import { MerchantShell } from '@/components/patterns/MerchantShell';
import { PageHeader } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { apiRequest } from '@/lib/http';

interface WaiterNotification {
    id?: number;
    notification?: string;
}

export default function StationsWaiter({ waiterName = 'Waiter Panel' }: { waiterName?: string }) {
    const [notifications, setNotifications] = useState<WaiterNotification[]>([]);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState<string | null>(null);

    const load = useCallback(async () => {
        try {
            const res = await apiRequest<WaiterNotification[] | { data?: WaiterNotification[] }>(
                '/api/v1/ir-api/get_notifications',
                { method: 'POST', body: JSON.stringify({}) },
            );
            const rows = Array.isArray(res) ? res : (res.data ?? []);
            setNotifications(rows);
            setError(null);
        } catch (err) {
            setError(err instanceof Error ? err.message : 'Unable to load waiter notifications.');
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        void load();
        const timer = window.setInterval(() => void load(), 6000);
        return () => window.clearInterval(timer);
    }, [load]);

    const collect = async (id: number) => {
        await apiRequest('/api/v1/ir-api/collect_notification', {
            method: 'POST',
            body: JSON.stringify({ notification_id: id }),
        });
        setNotifications((prev) => prev.filter((item) => item.id !== id));
    };

    return (
        <MerchantShell header={waiterName}>
            <Head title="Waiter Panel" />
            <PageHeader
                title={waiterName}
                subtitle="Ready-to-serve kitchen alerts and table pickup confirmations"
                actions={
                    <div className="flex gap-2">
                        <Button type="button" variant="outline" size="sm" onClick={() => void load()}>
                            <ZoloIcon name="sync" />
                            Refresh
                        </Button>
                        <Button variant="default" size="sm" asChild>
                            <Link href="/pos">
                                <ZoloIcon name="pos" />
                                Take Order
                            </Link>
                        </Button>
                    </div>
                }
            />

            {error ? (
                <Alert variant="destructive" className="mb-4">
                    <AlertDescription>{error}</AlertDescription>
                </Alert>
            ) : null}

            <Card className="border-border/60 shadow-2xs">
                <CardHeader className="flex flex-row items-center justify-between border-b border-border/60 pb-4">
                    <CardTitle className="text-base font-semibold">Serving Notifications</CardTitle>
                    <Badge variant="secondary">{notifications.length} pending</Badge>
                </CardHeader>
                <CardContent id="waiter-notifications-list" className="divide-y divide-border/60 p-0">
                    {loading && notifications.length === 0 ? (
                        <div className="p-6 text-center text-sm text-muted-foreground">Loading notifications...</div>
                    ) : notifications.length === 0 ? (
                        <div className="p-6 text-center text-sm text-muted-foreground">
                            No pending waiter notifications.
                        </div>
                    ) : (
                        notifications.map((row, idx) => (
                            <div key={row.id ?? idx} className="flex items-center justify-between gap-3 px-4 py-3">
                                <span className="text-sm">{row.notification ?? 'Order Ready'}</span>
                                {typeof row.id === 'number' ? (
                                    <Button
                                        type="button"
                                        size="sm"
                                        className="min-h-11"
                                        onClick={() => void collect(row.id as number)}
                                    >
                                        Collect
                                    </Button>
                                ) : null}
                            </div>
                        ))
                    )}
                </CardContent>
            </Card>
        </MerchantShell>
    );
}
