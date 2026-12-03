import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { MerchantShell } from '@/components/patterns/MerchantShell';
import { ConfirmDangerDialog, FormField, PageHeader } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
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
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';

interface OutletRow {
    id: number;
    outlet_name: string;
    outlet_code?: string | null;
    phone?: string | null;
    email?: string | null;
    address?: string | null;
    active_status?: string | null;
}

interface AreaRow {
    id: number;
    area_name: string;
    outlet_id: number;
}

interface CounterRow {
    id: number;
    name: string;
    outlet_id: string | number;
    bill_printer_id?: number | null;
}

interface PrinterRow {
    id: number;
    title: string;
    type: string;
    printer_ip_address?: string | null;
    printer_port?: string | null;
    path?: string | null;
    open_cash_drawer_when_printing_invoice?: string | null;
}

export default function WorkspaceOutlets({
    activeOutletId,
    outlets,
    areas,
    counters,
    printers,
    canAdd,
    canEdit,
    canManageArea,
    canManageCounter,
    canManagePrinter,
}: {
    activeOutletId: number;
    outlets: OutletRow[];
    areas: AreaRow[];
    counters: CounterRow[];
    printers: PrinterRow[];
    canAdd: boolean;
    canEdit: boolean;
    canManageArea: boolean;
    canManageCounter: boolean;
    canManagePrinter: boolean;
}) {
    const [editingOutlet, setEditingOutlet] = useState<OutletRow | null>(null);
    const outletForm = useForm({
        outlet_name: '',
        outlet_code: '',
        phone: '',
        email: '',
        address: '',
    });

    const areaForm = useForm({ area_name: '' });
    const counterForm = useForm({ name: '', bill_printer_id: '0' });
    const printerForm = useForm({
        title: '',
        type: 'network',
        printer_ip_address: '',
        printer_port: '9100',
        path: '',
        open_cash_drawer_when_printing_invoice: 'No',
    });

    const resetOutlet = () => {
        setEditingOutlet(null);
        outletForm.setData({ outlet_name: '', outlet_code: '', phone: '', email: '', address: '' });
    };

    return (
        <MerchantShell header="Outlets, Areas, Counters & Printers">
            <Head title="Outlets" />
            <PageHeader
                title="Outlets"
                subtitle="Manage branches, switch active outlet context, dining areas, POS counters, and thermal printers"
            />

            <Tabs defaultValue="outlets" className="space-y-4">
                <TabsList>
                    <TabsTrigger value="outlets">Outlets ({outlets.length})</TabsTrigger>
                    <TabsTrigger value="areas">Areas ({areas.length})</TabsTrigger>
                    <TabsTrigger value="counters">Counters ({counters.length})</TabsTrigger>
                    <TabsTrigger value="printers">Printers ({printers.length})</TabsTrigger>
                </TabsList>

                <TabsContent value="outlets">
                    <div className="grid gap-6 lg:grid-cols-12">
                        {canAdd || (editingOutlet && canEdit) ? (
                            <Card className="border-border/60 shadow-2xs lg:col-span-4">
                                <CardHeader className="border-b border-border/60 pb-4">
                                    <CardTitle className="text-base font-semibold">
                                        {editingOutlet ? `Edit ${editingOutlet.outlet_name}` : 'Create Outlet'}
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="pt-5">
                                    <form
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            if (editingOutlet) {
                                                outletForm.put(`/outlets/${editingOutlet.id}`, { onSuccess: resetOutlet });
                                            } else {
                                                outletForm.post('/outlets', { onSuccess: resetOutlet });
                                            }
                                        }}
                                        className="space-y-3"
                                    >
                                        <FormField id="out_name" label="Outlet Name" required error={outletForm.errors.outlet_name}>
                                            <Input
                                                id="out_name"
                                                required
                                                maxLength={100}
                                                value={outletForm.data.outlet_name}
                                                onChange={(e) => outletForm.setData('outlet_name', e.target.value)}
                                            />
                                        </FormField>
                                        <div className="grid gap-3 sm:grid-cols-2">
                                            <FormField id="out_code" label="Outlet Code" error={outletForm.errors.outlet_code}>
                                                <Input
                                                    id="out_code"
                                                    maxLength={30}
                                                    value={outletForm.data.outlet_code}
                                                    onChange={(e) => outletForm.setData('outlet_code', e.target.value)}
                                                />
                                            </FormField>
                                            <FormField id="out_phone" label="Phone" error={outletForm.errors.phone}>
                                                <Input
                                                    id="out_phone"
                                                    maxLength={50}
                                                    value={outletForm.data.phone}
                                                    onChange={(e) => outletForm.setData('phone', e.target.value)}
                                                />
                                            </FormField>
                                        </div>
                                        <FormField id="out_email" label="Email" error={outletForm.errors.email}>
                                            <Input
                                                id="out_email"
                                                type="email"
                                                maxLength={100}
                                                value={outletForm.data.email}
                                                onChange={(e) => outletForm.setData('email', e.target.value)}
                                            />
                                        </FormField>
                                        <FormField id="out_addr" label="Address" error={outletForm.errors.address}>
                                            <Input
                                                id="out_addr"
                                                maxLength={300}
                                                value={outletForm.data.address}
                                                onChange={(e) => outletForm.setData('address', e.target.value)}
                                            />
                                        </FormField>
                                        <div className="flex gap-2 pt-2">
                                            <ActionButton type="submit" disabled={outletForm.processing} icon={<ZoloIcon name="check" />}>
                                                {editingOutlet ? 'Update Outlet' : 'Save Outlet'}
                                            </ActionButton>
                                            {editingOutlet ? (
                                                <Button type="button" variant="outline" size="sm" onClick={resetOutlet}>
                                                    Cancel
                                                </Button>
                                            ) : null}
                                        </div>
                                    </form>
                                </CardContent>
                            </Card>
                        ) : null}

                        <Card className="border-border/60 shadow-2xs lg:col-span-8">
                            <CardHeader className="border-b border-border/60 pb-4">
                                <CardTitle className="text-base font-semibold">Accessible Outlets</CardTitle>
                            </CardHeader>
                            <CardContent className="p-0">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Code</TableHead>
                                            <TableHead>Outlet Name</TableHead>
                                            <TableHead>Phone</TableHead>
                                            <TableHead>Status</TableHead>
                                            <TableHead className="text-right">Actions</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {outlets.map((row) => (
                                            <TableRow key={row.id}>
                                                <TableCell className="font-mono text-xs">{row.outlet_code || '—'}</TableCell>
                                                <TableCell className="font-medium">
                                                    {row.outlet_name}
                                                    {row.id === activeOutletId ? (
                                                        <Badge variant="default" className="ml-2">
                                                            Active Context
                                                        </Badge>
                                                    ) : null}
                                                </TableCell>
                                                <TableCell className="font-mono text-xs">{row.phone || '—'}</TableCell>
                                                <TableCell>
                                                    <Badge variant="secondary">{row.active_status || 'active'}</Badge>
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    <div className="inline-flex gap-1.5">
                                                        {row.id !== activeOutletId ? (
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                                size="sm"
                                                                onClick={() => router.post(`/outlets/${row.id}/switch`)}
                                                            >
                                                                Switch Here
                                                            </Button>
                                                        ) : null}
                                                        {canEdit ? (
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                                size="sm"
                                                                onClick={() => {
                                                                    setEditingOutlet(row);
                                                                    outletForm.setData({
                                                                        outlet_name: row.outlet_name,
                                                                        outlet_code: row.outlet_code ?? '',
                                                                        phone: row.phone ?? '',
                                                                        email: row.email ?? '',
                                                                        address: row.address ?? '',
                                                                    });
                                                                }}
                                                            >
                                                                Edit
                                                            </Button>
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
                </TabsContent>

                <TabsContent value="areas">
                    <div className="grid gap-6 lg:grid-cols-12">
                        {canManageArea ? (
                            <Card className="border-border/60 shadow-2xs lg:col-span-4">
                                <CardHeader className="border-b border-border/60 pb-4">
                                    <CardTitle className="text-base font-semibold">Add Floor / Delivery Area</CardTitle>
                                </CardHeader>
                                <CardContent className="pt-5">
                                    <form
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            areaForm.post('/outlets/sub/area', { onSuccess: () => areaForm.setData('area_name', '') });
                                        }}
                                        className="space-y-4"
                                    >
                                        <FormField id="area_name" label="Area Name" required error={areaForm.errors.area_name}>
                                            <Input
                                                id="area_name"
                                                required
                                                maxLength={250}
                                                value={areaForm.data.area_name}
                                                onChange={(e) => areaForm.setData('area_name', e.target.value)}
                                            />
                                        </FormField>
                                        <ActionButton type="submit" disabled={areaForm.processing} icon={<ZoloIcon name="check" />}>
                                            Save Area
                                        </ActionButton>
                                    </form>
                                </CardContent>
                            </Card>
                        ) : null}

                        <Card className="border-border/60 shadow-2xs lg:col-span-8">
                            <CardHeader className="border-b border-border/60 pb-4">
                                <CardTitle className="text-base font-semibold">Areas</CardTitle>
                            </CardHeader>
                            <CardContent className="p-0">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>ID</TableHead>
                                            <TableHead>Area Name</TableHead>
                                            <TableHead className="text-right">Action</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {areas.map((row) => (
                                            <TableRow key={row.id}>
                                                <TableCell className="font-mono text-xs">{row.id}</TableCell>
                                                <TableCell className="font-medium">{row.area_name}</TableCell>
                                                <TableCell className="text-right">
                                                    {canManageArea ? (
                                                        <ConfirmDangerDialog
                                                            triggerLabel="Archive"
                                                            title={`Archive area "${row.area_name}"?`}
                                                            description="Dining tables keep historical links."
                                                            confirmLabel="Archive Area"
                                                            onConfirm={() => router.delete(`/outlets/sub/area/${row.id}`)}
                                                        />
                                                    ) : null}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </CardContent>
                        </Card>
                    </div>
                </TabsContent>

                <TabsContent value="counters">
                    <div className="grid gap-6 lg:grid-cols-12">
                        {canManageCounter ? (
                            <Card className="border-border/60 shadow-2xs lg:col-span-4">
                                <CardHeader className="border-b border-border/60 pb-4">
                                    <CardTitle className="text-base font-semibold">Add POS Counter</CardTitle>
                                </CardHeader>
                                <CardContent className="pt-5">
                                    <form
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            counterForm.post('/outlets/sub/counter', {
                                                onSuccess: () => counterForm.setData({ name: '', bill_printer_id: '0' }),
                                            });
                                        }}
                                        className="space-y-4"
                                    >
                                        <FormField id="counter_name" label="Counter Name" required error={counterForm.errors.name}>
                                            <Input
                                                id="counter_name"
                                                required
                                                maxLength={55}
                                                value={counterForm.data.name}
                                                onChange={(e) => counterForm.setData('name', e.target.value)}
                                            />
                                        </FormField>
                                        <FormField id="counter_printer" label="Bill Printer" error={counterForm.errors.bill_printer_id}>
                                            <NativeSelect
                                                id="counter_printer"
                                                value={counterForm.data.bill_printer_id}
                                                onChange={(e) => counterForm.setData('bill_printer_id', e.target.value)}
                                            >
                                                <option value="0">Unassigned</option>
                                                {printers.map((p) => (
                                                    <option key={p.id} value={String(p.id)}>
                                                        {p.title}
                                                    </option>
                                                ))}
                                            </NativeSelect>
                                        </FormField>
                                        <ActionButton type="submit" disabled={counterForm.processing} icon={<ZoloIcon name="check" />}>
                                            Save Counter
                                        </ActionButton>
                                    </form>
                                </CardContent>
                            </Card>
                        ) : null}

                        <Card className="border-border/60 shadow-2xs lg:col-span-8">
                            <CardHeader className="border-b border-border/60 pb-4">
                                <CardTitle className="text-base font-semibold">POS Counters</CardTitle>
                            </CardHeader>
                            <CardContent className="p-0">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>ID</TableHead>
                                            <TableHead>Counter Name</TableHead>
                                            <TableHead className="text-right">Action</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {counters.map((row) => (
                                            <TableRow key={row.id}>
                                                <TableCell className="font-mono text-xs">{row.id}</TableCell>
                                                <TableCell className="font-medium">{row.name}</TableCell>
                                                <TableCell className="text-right">
                                                    {canManageCounter ? (
                                                        <ConfirmDangerDialog
                                                            triggerLabel="Archive"
                                                            title={`Archive counter "${row.name}"?`}
                                                            description="Cash register history remains attached to this counter."
                                                            confirmLabel="Archive Counter"
                                                            onConfirm={() => router.delete(`/outlets/sub/counter/${row.id}`)}
                                                        />
                                                    ) : null}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </CardContent>
                        </Card>
                    </div>
                </TabsContent>

                <TabsContent value="printers">
                    <div className="grid gap-6 lg:grid-cols-12">
                        {canManagePrinter ? (
                            <Card className="border-border/60 shadow-2xs lg:col-span-4">
                                <CardHeader className="border-b border-border/60 pb-4">
                                    <CardTitle className="text-base font-semibold">Add Thermal / KOT Printer</CardTitle>
                                </CardHeader>
                                <CardContent className="pt-5">
                                    <form
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            printerForm.post('/outlets/sub/printer', {
                                                onSuccess: () =>
                                                    printerForm.setData({
                                                        title: '',
                                                        type: 'network',
                                                        printer_ip_address: '',
                                                        printer_port: '9100',
                                                        path: '',
                                                        open_cash_drawer_when_printing_invoice: 'No',
                                                    }),
                                            });
                                        }}
                                        className="space-y-3"
                                    >
                                        <FormField id="pr_title" label="Printer Title" required error={printerForm.errors.title}>
                                            <Input
                                                id="pr_title"
                                                required
                                                maxLength={250}
                                                value={printerForm.data.title}
                                                onChange={(e) => printerForm.setData('title', e.target.value)}
                                            />
                                        </FormField>
                                        <FormField id="pr_type" label="Connection Type" required error={printerForm.errors.type}>
                                            <NativeSelect
                                                id="pr_type"
                                                value={printerForm.data.type}
                                                onChange={(e) => printerForm.setData('type', e.target.value)}
                                            >
                                                <option value="network">Network ESC/POS</option>
                                                <option value="windows">Windows Spooler</option>
                                                <option value="linux">Linux / USB</option>
                                            </NativeSelect>
                                        </FormField>
                                        <div className="grid gap-3 sm:grid-cols-2">
                                            <FormField id="pr_ip" label="Printer IP" error={printerForm.errors.printer_ip_address}>
                                                <Input
                                                    id="pr_ip"
                                                    maxLength={45}
                                                    placeholder="192.168.1.50"
                                                    value={printerForm.data.printer_ip_address}
                                                    onChange={(e) => printerForm.setData('printer_ip_address', e.target.value)}
                                                />
                                            </FormField>
                                            <FormField id="pr_port" label="Port" error={printerForm.errors.printer_port}>
                                                <Input
                                                    id="pr_port"
                                                    maxLength={20}
                                                    value={printerForm.data.printer_port}
                                                    onChange={(e) => printerForm.setData('printer_port', e.target.value)}
                                                />
                                            </FormField>
                                        </div>
                                        <FormField id="pr_path" label="Device / Share Path" error={printerForm.errors.path}>
                                            <Input
                                                id="pr_path"
                                                maxLength={300}
                                                value={printerForm.data.path}
                                                onChange={(e) => printerForm.setData('path', e.target.value)}
                                            />
                                        </FormField>
                                        <ActionButton type="submit" disabled={printerForm.processing} icon={<ZoloIcon name="check" />}>
                                            Save Printer
                                        </ActionButton>
                                    </form>
                                </CardContent>
                            </Card>
                        ) : null}

                        <Card className="border-border/60 shadow-2xs lg:col-span-8">
                            <CardHeader className="border-b border-border/60 pb-4">
                                <CardTitle className="text-base font-semibold">Registered Printers</CardTitle>
                            </CardHeader>
                            <CardContent className="p-0">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Title</TableHead>
                                            <TableHead>Type</TableHead>
                                            <TableHead>Target IP / Path</TableHead>
                                            <TableHead className="text-right">Action</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {printers.map((row) => (
                                            <TableRow key={row.id}>
                                                <TableCell className="font-medium">{row.title}</TableCell>
                                                <TableCell className="font-mono text-xs">{row.type}</TableCell>
                                                <TableCell className="font-mono text-xs text-muted-foreground">
                                                    {row.printer_ip_address
                                                        ? `${row.printer_ip_address}:${row.printer_port || '9100'}`
                                                        : row.path || '—'}
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    {canManagePrinter ? (
                                                        <ConfirmDangerDialog
                                                            triggerLabel="Archive"
                                                            title={`Archive printer "${row.title}"?`}
                                                            description="Queued jobs for this printer will no longer route here."
                                                            confirmLabel="Archive Printer"
                                                            onConfirm={() => router.delete(`/outlets/sub/printer/${row.id}`)}
                                                        />
                                                    ) : null}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </CardContent>
                        </Card>
                    </div>
                </TabsContent>
            </Tabs>
        </MerchantShell>
    );
}
