import { Head } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

interface DisplayItem {
    name: string;
    qty: number;
    lineTotal: number;
}

interface DisplayPayload {
    items?: DisplayItem[];
    total?: string;
}

export default function PosCustomerDisplay({ heading = 'Order Summary' }: { heading?: string }) {
    const [items, setItems] = useState<DisplayItem[]>([]);
    const [total, setTotal] = useState('0.00');

    useEffect(() => {
        const applyState = (data: DisplayPayload | null) => {
            if (!data) return;
            if (Array.isArray(data.items)) setItems(data.items);
            if (typeof data.total === 'string') setTotal(data.total);
        };

        try {
            const raw = localStorage.getItem('zolo_customer_display_state');
            if (raw) applyState(JSON.parse(raw) as DisplayPayload);
        } catch {
            // ignore storage errors
        }

        const onStorage = (ev: StorageEvent) => {
            if (ev.key === 'zolo_customer_display_state' && ev.newValue) {
                try {
                    applyState(JSON.parse(ev.newValue) as DisplayPayload);
                } catch {
                    // ignore
                }
            }
        };

        const channel = typeof BroadcastChannel !== 'undefined' ? new BroadcastChannel('zolo-customer-display') : null;
        if (channel) {
            channel.onmessage = (ev: MessageEvent<DisplayPayload>) => applyState(ev.data);
        }

        window.addEventListener('storage', onStorage);
        return () => {
            window.removeEventListener('storage', onStorage);
            channel?.close();
        };
    }, []);

    return (
        <div className="min-h-screen bg-background p-6">
            <Head title="Customer Display — Zolo POS Pro" />
            <div className="mx-auto max-w-3xl space-y-6">
                <Card className="border-border/60 shadow-2xs">
                    <CardHeader className="border-b border-border/60 pb-4">
                        <CardTitle className="text-2xl font-bold">{heading}</CardTitle>
                    </CardHeader>
                    <CardContent id="customer-display-items" className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Item</TableHead>
                                    <TableHead className="text-right">Qty</TableHead>
                                    <TableHead className="text-right">Amount</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {items.length === 0 ? (
                                    <TableRow>
                                        <TableCell colSpan={3} className="h-32 text-center text-muted-foreground">
                                            Welcome! Your items will appear here as the cashier scans them.
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    items.map((item, idx) => (
                                        <TableRow key={idx}>
                                            <TableCell className="text-base font-medium">{item.name}</TableCell>
                                            <TableCell className="text-right font-mono text-base">{item.qty}</TableCell>
                                            <TableCell className="text-right font-mono text-base font-semibold">
                                                {item.lineTotal.toFixed(2)}
                                            </TableCell>
                                        </TableRow>
                                    ))
                                )}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>

                <Card className="border-border/60 shadow-2xs">
                    <CardContent className="flex items-center justify-between py-6">
                        <span className="text-lg font-semibold uppercase tracking-wide text-muted-foreground">
                            Total Payable
                        </span>
                        <span id="customer-display-total" className="font-mono text-5xl font-bold tabular-nums">
                            {total}
                        </span>
                    </CardContent>
                </Card>
            </div>
        </div>
    );
}
