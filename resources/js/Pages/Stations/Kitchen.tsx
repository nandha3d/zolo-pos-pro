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

interface KitchenOrderItem {
    id: number;
    menu_name?: string;
    qty?: number;
    cooking_status?: string;
    menu_note?: string;
}

interface KitchenOrderEntry {
    order?: {
        id: number;
        sale_no?: string;
        order_type?: number;
    };
    sale_no?: string;
    items?: KitchenOrderItem[];
}

export default function StationsKitchen({ stationName = 'Kitchen Display' }: { stationName?: string }) {
    const [orders, setOrders] = useState<KitchenOrderEntry[]>([]);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState<string | null>(null);

    const load = useCallback(async () => {
        try {
            const res = await apiRequest<{ data?: KitchenOrderEntry[] }>('/api/v1/kitchen/orders', { method: 'GET' });
            setOrders(res.data ?? []);
            setError(null);
        } catch (err) {
            setError(err instanceof Error ? err.message : 'Unable to load kitchen orders.');
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        void load();
        const timer = window.setInterval(() => void load(), 5000);
        return () => window.clearInterval(timer);
    }, [load]);

    const updateStatus = async (detailId: number, status: 'In Progress' | 'Done') => {
        await apiRequest(`/api/v1/kitchen/items/${detailId}/status`, {
            method: 'POST',
            body: JSON.stringify({ cooking_status: status }),
        });
        await load();
    };

    const statusVariant = (s?: string): 'default' | 'secondary' =>
        s === 'Done' || s === 'In Progress' ? 'default' : 'secondary';

    return (
        <MerchantShell header={stationName}>
            <Head title={stationName} />
            <PageHeader
                title={stationName}
                subtitle="Live kitchen preparation queue synced with POS & Waiter alerts"
                actions={
                    <Button type="button" variant="outline" size="sm" onClick={() => void load()}>
                        <ZoloIcon name="sync" />
                        Refresh Queue
                    </Button>
                }
            />

            {error ? (
                <Alert variant="destructive" className="mb-4">
                    <AlertDescription>{error}</AlertDescription>
                </Alert>
            ) : null}

            <div id="kitchen-orders-grid" className="grid gap-4 md:grid-cols-2 lg:grid-cols-3" data-station="kitchen">
                {loading && orders.length === 0 ? (
                    <Card className="border-border/60 md:col-span-2 lg:col-span-3">
                        <CardContent className="py-8 text-center text-sm text-muted-foreground">
                            Loading kitchen orders...
                        </CardContent>
                    </Card>
                ) : orders.length === 0 ? (
                    <Card className="border-border/60 md:col-span-2 lg:col-span-3">
                        <CardContent className="py-8 text-center text-sm text-muted-foreground">
                            No active kitchen orders.
                        </CardContent>
                    </Card>
                ) : (
                    orders.map((entry, idx) => {
                        const saleNo = entry.order?.sale_no ?? entry.sale_no ?? String(entry.order?.id ?? idx + 1);
                        return (
                            <Card key={entry.order?.id ?? idx} className="border-border/60 shadow-2xs">
                                <CardHeader className="flex flex-row items-center justify-between border-b border-border/60 pb-3">
                                    <CardTitle className="font-mono text-base font-bold">Order #{saleNo}</CardTitle>
                                    <Badge variant="secondary">{(entry.items ?? []).length} items</Badge>
                                </CardHeader>
                                <CardContent className="divide-y divide-border/60 pt-2">
                                    {(entry.items ?? []).map((item) => (
                                        <div key={item.id} className="flex items-center justify-between gap-2 py-2.5">
                                            <div className="min-w-0">
                                                <div className="text-sm font-medium">
                                                    {item.qty ?? 1}x {item.menu_name ?? 'Item'}
                                                </div>
                                                <div className="mt-1 flex items-center gap-2">
                                                    <Badge variant={statusVariant(item.cooking_status)}>
                                                        {item.cooking_status ?? 'New'}
                                                    </Badge>
                                                    {item.menu_note ? (
                                                        <span className="truncate text-xs text-muted-foreground">
                                                            Note: {item.menu_note}
                                                        </span>
                                                    ) : null}
                                                </div>
                                            </div>
                                            <div className="flex shrink-0 gap-1.5">
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    className="min-h-11"
                                                    onClick={() => void updateStatus(item.id, 'In Progress')}
                                                >
                                                    Start
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="default"
                                                    size="sm"
                                                    className="min-h-11"
                                                    onClick={() => void updateStatus(item.id, 'Done')}
                                                >
                                                    Done
                                                </Button>
                                            </div>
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
