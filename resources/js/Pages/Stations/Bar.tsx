import { Head } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import { MerchantShell } from '@/components/patterns/MerchantShell';
import { PageHeader } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { apiRequest } from '@/lib/http';

interface BarOrderEntry {
    order?: {
        id: number;
        sale_no?: string;
    };
    sale_no?: string;
    items?: Array<{
        id: number;
        menu_name?: string;
        qty?: number;
        cooking_status?: string;
    }>;
}

export default function StationsBar({ stationName = 'Bar Display' }: { stationName?: string }) {
    const [orders, setOrders] = useState<BarOrderEntry[]>([]);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState<string | null>(null);

    const load = useCallback(async () => {
        try {
            const res = await apiRequest<{ data?: BarOrderEntry[] }>('/api/v1/kitchen/orders?station=bar', { method: 'GET' });
            setOrders(res.data ?? []);
            setError(null);
        } catch (err) {
            setError(err instanceof Error ? err.message : 'Unable to load bar orders.');
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        void load();
        const timer = window.setInterval(() => void load(), 5000);
        return () => window.clearInterval(timer);
    }, [load]);

    const markReady = async (detailId: number) => {
        await apiRequest(`/api/v1/kitchen/items/${detailId}/status`, {
            method: 'POST',
            body: JSON.stringify({ cooking_status: 'Done' }),
        });
        await load();
    };

    return (
        <MerchantShell header={stationName}>
            <Head title={stationName} />
            <PageHeader
                title={stationName}
                subtitle="Beverage & bar station preparation tickets"
                actions={
                    <Button type="button" variant="outline" size="sm" onClick={() => void load()}>
                        <ZoloIcon name="sync" />
                        Refresh
                    </Button>
                }
            />

            {error ? (
                <Alert variant="destructive" className="mb-4">
                    <AlertDescription>{error}</AlertDescription>
                </Alert>
            ) : null}

            <div id="bar-orders-grid" className="grid gap-4 md:grid-cols-2 lg:grid-cols-3" data-station="bar">
                {loading && orders.length === 0 ? (
                    <Card className="border-border/60 md:col-span-2 lg:col-span-3">
                        <CardContent className="py-8 text-center text-sm text-muted-foreground">
                            Loading bar orders...
                        </CardContent>
                    </Card>
                ) : orders.length === 0 ? (
                    <Card className="border-border/60 md:col-span-2 lg:col-span-3">
                        <CardContent className="py-8 text-center text-sm text-muted-foreground">
                            No active bar orders.
                        </CardContent>
                    </Card>
                ) : (
                    orders.map((entry, idx) => {
                        const saleNo = entry.order?.sale_no ?? entry.sale_no ?? String(entry.order?.id ?? idx + 1);
                        return (
                            <Card key={entry.order?.id ?? idx} className="border-border/60 shadow-2xs">
                                <CardHeader className="border-b border-border/60 pb-3">
                                    <CardTitle className="font-mono text-base font-bold">Bar Order #{saleNo}</CardTitle>
                                </CardHeader>
                                <CardContent className="divide-y divide-border/60 pt-2">
                                    {(entry.items ?? []).map((item) => (
                                        <div key={item.id} className="flex items-center justify-between gap-2 py-2.5">
                                            <div>
                                                <div className="text-sm font-medium">
                                                    {item.qty ?? 1}x {item.menu_name ?? 'Drink'}
                                                </div>
                                                <Badge variant="secondary" className="mt-1">
                                                    {item.cooking_status ?? 'New'}
                                                </Badge>
                                            </div>
                                            <Button
                                                type="button"
                                                size="sm"
                                                className="min-h-11"
                                                onClick={() => void markReady(item.id)}
                                            >
                                                Ready
                                            </Button>
                                        </div>
                                    ))}
                                </CardContent>
                            </Card>
                        );
                    })
                )}
            </div>
        </MerchantShell>
    );
}
