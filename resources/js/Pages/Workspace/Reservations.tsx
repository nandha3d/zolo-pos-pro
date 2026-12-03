import { Head, router, useForm } from '@inertiajs/react';
import { MerchantShell } from '@/components/patterns/MerchantShell';
import { ConfirmDangerDialog, FormField, PageHeader } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { Badge } from '@/components/ui/badge';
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

interface ReservationRow {
    id: number;
    name: string;
    phone: string;
    email?: string | null;
    number_of_guest: number;
    reservation_date: string;
    reservation_time: string;
    special_request?: string | null;
    status: string;
}

export default function WorkspaceReservations({
    reservations,
    canEdit,
}: {
    reservations: ReservationRow[];
    canEdit: boolean;
}) {
    const today = new Date().toISOString().slice(0, 10);
    const form = useForm({
        name: '',
        phone: '',
        email: '',
        number_of_guest: '2',
        reservation_date: today,
        reservation_time: '19:30',
        special_request: '',
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post('/reservations', {
            onSuccess: () =>
                form.setData({
                    name: '',
                    phone: '',
                    email: '',
                    number_of_guest: '2',
                    reservation_date: today,
                    reservation_time: '19:30',
                    special_request: '',
                }),
        });
    };

    const statusVariant = (status: string): 'default' | 'secondary' | 'destructive' => {
        if (status === 'Cancelled') return 'destructive';
        if (status === 'Completed' || status === 'Seated') return 'default';
        return 'secondary';
    };

    return (
        <MerchantShell header="Reservations">
            <Head title="Reservations" />
            <PageHeader
                title="Reservations"
                subtitle="Manage table bookings, guest party sizes, and seating statuses"
            />

            <div className="grid gap-6 lg:grid-cols-12">
                {canEdit ? (
                    <Card className="border-border/60 shadow-2xs lg:col-span-4">
                        <CardHeader className="border-b border-border/60 pb-4">
                            <CardTitle className="text-base font-semibold">New Reservation</CardTitle>
                        </CardHeader>
                        <CardContent className="pt-5">
                            <form onSubmit={handleSubmit} className="space-y-3">
                                <FormField id="res_name" label="Guest Name" required error={form.errors.name}>
                                    <Input
                                        id="res_name"
                                        required
                                        maxLength={250}
                                        value={form.data.name}
                                        onChange={(e) => form.setData('name', e.target.value)}
                                    />
                                </FormField>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <FormField id="res_phone" label="Phone" required error={form.errors.phone}>
                                        <Input
                                            id="res_phone"
                                            required
                                            maxLength={50}
                                            value={form.data.phone}
                                            onChange={(e) => form.setData('phone', e.target.value)}
                                        />
                                    </FormField>
                                    <FormField id="res_guests" label="Guests" required error={form.errors.number_of_guest}>
                                        <Input
                                            id="res_guests"
                                            type="number"
                                            min="1"
                                            required
                                            value={form.data.number_of_guest}
                                            onChange={(e) => form.setData('number_of_guest', e.target.value)}
                                        />
                                    </FormField>
                                </div>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <FormField id="res_date" label="Date" required error={form.errors.reservation_date}>
                                        <Input
                                            id="res_date"
                                            type="date"
                                            required
                                            value={form.data.reservation_date}
                                            onChange={(e) => form.setData('reservation_date', e.target.value)}
                                        />
                                    </FormField>
                                    <FormField id="res_time" label="Time" required error={form.errors.reservation_time}>
                                        <Input
                                            id="res_time"
                                            type="time"
                                            required
                                            value={form.data.reservation_time}
                                            onChange={(e) => form.setData('reservation_time', e.target.value)}
                                        />
                                    </FormField>
                                </div>
                                <FormField id="res_email" label="Email" error={form.errors.email}>
                                    <Input
                                        id="res_email"
                                        type="email"
                                        maxLength={100}
                                        value={form.data.email}
                                        onChange={(e) => form.setData('email', e.target.value)}
                                    />
                                </FormField>
                                <FormField id="res_req" label="Special Request" error={form.errors.special_request}>
                                    <Input
                                        id="res_req"
                                        maxLength={300}
                                        value={form.data.special_request}
                                        onChange={(e) => form.setData('special_request', e.target.value)}
                                    />
                                </FormField>
                                <ActionButton type="submit" disabled={form.processing} icon={<ZoloIcon name="check" />}>
                                    Confirm Reservation
                                </ActionButton>
                            </form>
                        </CardContent>
                    </Card>
                ) : null}

                <Card className={`border-border/60 shadow-2xs ${canEdit ? 'lg:col-span-8' : 'lg:col-span-12'}`}>
                    <CardHeader className="border-b border-border/60 pb-4">
                        <CardTitle className="text-base font-semibold">Upcoming Reservations ({reservations.length})</CardTitle>
                    </CardHeader>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Guest</TableHead>
                                    <TableHead>Date / Time</TableHead>
                                    <TableHead className="text-right">Party</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead className="text-right">Actions</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {reservations.length === 0 ? (
                                    <TableRow>
                                        <TableCell colSpan={5} className="h-24 text-center text-muted-foreground">
                                            No reservations logged.
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    reservations.map((row) => (
                                        <TableRow key={row.id}>
                                            <TableCell className="font-medium">
                                                <div>{row.name}</div>
                                                <div className="font-mono text-xs text-muted-foreground">{row.phone}</div>
                                            </TableCell>
                                            <TableCell className="font-mono text-xs">
                                                {row.reservation_date} {row.reservation_time}
                                            </TableCell>
                                            <TableCell className="text-right font-mono">{row.number_of_guest}</TableCell>
                                            <TableCell>
                                                <Badge variant={statusVariant(row.status)}>{row.status}</Badge>
                                            </TableCell>
                                            <TableCell className="text-right">
                                                {canEdit ? (
                                                    <div className="inline-flex items-center gap-1.5">
                                                        <NativeSelect
                                                            aria-label={`Status for ${row.name}`}
                                                            value={row.status}
                                                            onChange={(e) =>
                                                                router.post(`/reservations/${row.id}/status`, {
                                                                    status: e.target.value,
                                                                })
                                                            }
                                                        >
                                                            <option value="Confirmed">Confirmed</option>
                                                            <option value="Seated">Seated</option>
                                                            <option value="Completed">Completed</option>
                                                            <option value="Cancelled">Cancelled</option>
                                                        </NativeSelect>
                                                        <ConfirmDangerDialog
                                                            triggerLabel="Archive"
                                                            title={`Archive booking for "${row.name}"?`}
                                                            description="Archived reservations are removed from active floor queue."
                                                            confirmLabel="Archive Booking"
                                                            onConfirm={() => router.delete(`/reservations/${row.id}`)}
                                                        />
                                                    </div>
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
