import { Head, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import { MerchantShell } from '@/components/patterns/MerchantShell';
import { FormField, PageHeader } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { Alert, AlertDescription } from '@/components/ui/alert';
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

interface DeviceRow {
    device_uuid: string;
    device_name: string;
    device_type: string;
    status: string;
}

interface PageSharedProps {
    csrfToken: string;
    [key: string]: unknown;
}

export default function SettingsDevices({ heading = 'POS Devices & Offline Leases' }: { heading?: string }) {
    const { props } = usePage<PageSharedProps>();
    const [devices, setDevices] = useState<DeviceRow[]>([]);
    const [deviceName, setDeviceName] = useState('');
    const [deviceType, setDeviceType] = useState('cashier');
    const [pairingMsg, setPairingMsg] = useState<{ kind: 'default' | 'destructive'; text: string } | null>(null);
    const [busy, setBusy] = useState(false);

    const loadDevices = useCallback(async () => {
        const res = await fetch('/api/v1/devices', {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
        });
        const data = (await res.json().catch(() => ({}))) as { data?: DeviceRow[]; message?: string };
        if (!res.ok) {
            setPairingMsg({ kind: 'destructive', text: data.message ?? 'Failed to load devices.' });
            return;
        }
        setDevices(data.data ?? []);
    }, []);

    useEffect(() => {
        void loadDevices();
    }, [loadDevices]);

    const handlePair = async (e: React.FormEvent) => {
        e.preventDefault();
        setBusy(true);
        setPairingMsg(null);
        try {
            const res = await fetch('/api/v1/devices/pair', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': props.csrfToken,
                },
                body: JSON.stringify({ device_name: deviceName, device_type: deviceType }),
            });
            const data = (await res.json().catch(() => ({}))) as {
                message?: string;
                data?: { pairing_code?: string; expires_at?: string };
            };
            if (!res.ok) throw new Error(data.message ?? 'Pairing failed.');
            setPairingMsg({
                kind: 'default',
                text: `One-Time Pairing Code: ${data.data?.pairing_code ?? ''} (expires ${data.data?.expires_at ?? ''})`,
            });
            setDeviceName('');
            await loadDevices();
        } catch (err) {
            setPairingMsg({ kind: 'destructive', text: err instanceof Error ? err.message : 'Pairing failed.' });
        } finally {
            setBusy(false);
        }
    };

    const revokeDevice = async (uuid: string) => {
        await fetch(`/api/v1/devices/${encodeURIComponent(uuid)}/revoke`, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': props.csrfToken,
            },
            body: '{}',
        });
        await loadDevices();
    };

    return (
        <MerchantShell header="POS Devices & Print Bridge">
            <Head title={heading} />
            <div data-testid="devices-page" className="space-y-6">
                <PageHeader
                    title={heading}
                    subtitle="Pair POS terminals, KDS stations, and Print Bridge offline leases"
                />

                <Card className="border-border/60 shadow-2xs">
                    <CardHeader className="border-b border-border/60 pb-4">
                        <CardTitle className="text-base font-semibold">Pair New Outlet Device</CardTitle>
                    </CardHeader>
                    <CardContent className="pt-5">
                        <form onSubmit={handlePair} className="grid items-end gap-4 md:grid-cols-12">
                            <div className="md:col-span-5">
                                <FormField id="device_name" label="Device Name" required>
                                    <Input
                                        id="device_name"
                                        required
                                        placeholder="Front Counter 1"
                                        value={deviceName}
                                        onChange={(e) => setDeviceName(e.target.value)}
                                    />
                                </FormField>
                            </div>
                            <div className="md:col-span-4">
                                <FormField id="device_type" label="Device Type">
                                    <NativeSelect
                                        id="device_type"
                                        value={deviceType}
                                        onChange={(e) => setDeviceType(e.target.value)}
                                    >
                                        <option value="cashier">Cashier</option>
                                        <option value="waiter">Waiter</option>
                                        <option value="kds">KDS</option>
                                        <option value="bar">Bar</option>
                                        <option value="display">Customer Display</option>
                                        <option value="bridge">Print Bridge</option>
                                        <option value="kiosk">Kiosk</option>
                                    </NativeSelect>
                                </FormField>
                            </div>
                            <div className="md:col-span-3">
                                <ActionButton
                                    type="submit"
                                    disabled={busy}
                                    data-testid="generate-pairing-code"
                                    icon={<ZoloIcon name="key" />}
                                >
                                    Generate Pairing Code
                                </ActionButton>
                            </div>
                        </form>
                        {pairingMsg ? (
                            <Alert variant={pairingMsg.kind} className="mt-4">
                                <AlertDescription>{pairingMsg.text}</AlertDescription>
                            </Alert>
                        ) : null}
                    </CardContent>
                </Card>

                <Card className="border-border/60 shadow-2xs">
                    <CardHeader className="border-b border-border/60 pb-4">
                        <CardTitle className="text-base font-semibold">Registered Outlet Devices ({devices.length})</CardTitle>
                    </CardHeader>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Name</TableHead>
                                    <TableHead>Type</TableHead>
                                    <TableHead>UUID</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead className="text-right">Action</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {devices.length === 0 ? (
                                    <TableRow>
                                        <TableCell colSpan={5} className="h-20 text-center text-muted-foreground">
                                            No devices paired for this outlet yet.
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    devices.map((d) => (
                                        <TableRow key={d.device_uuid}>
                                            <TableCell className="font-medium">{d.device_name}</TableCell>
                                            <TableCell className="font-mono text-xs">{d.device_type}</TableCell>
                                            <TableCell className="font-mono text-xs text-muted-foreground">{d.device_uuid}</TableCell>
                                            <TableCell>
                                                <Badge variant={d.status === 'active' ? 'default' : 'secondary'}>
                                                    {d.status}
                                                </Badge>
                                            </TableCell>
                                            <TableCell className="text-right">
                                                {d.status === 'active' ? (
                                                    <Button
                                                        type="button"
                                                        variant="destructive"
                                                        size="sm"
                                                        onClick={() => void revokeDevice(d.device_uuid)}
                                                    >
                                                        Revoke
                                                    </Button>
                                                ) : null}
                                            </TableCell>
                                        </TableRow>
                                    ))
                                )}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            </div>
        </MerchantShell>
    );
}
