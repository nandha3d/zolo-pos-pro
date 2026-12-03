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

interface AttendanceRow {
    id: number;
    reference_no: string;
    date: string;
    in_time?: string | null;
    out_time?: string | null;
    is_closed: number;
    note?: string | null;
    employee_name?: string | null;
}

interface SelectOption {
    id: string;
    name: string;
}

export default function WorkspaceAttendance({
    records,
    employeeOptions,
    canPunch,
    canAddManual,
    canDelete,
}: {
    records: AttendanceRow[];
    employeeOptions: SelectOption[];
    canPunch: boolean;
    canAddManual: boolean;
    canDelete: boolean;
}) {
    const manualForm = useForm({
        action: 'check_in',
        employee_id: employeeOptions[0]?.id ?? '',
        note: '',
    });

    return (
        <MerchantShell header="Staff Attendance">
            <Head title="Attendance" />
            <PageHeader
                title="Attendance"
                subtitle="Shift clock-in, clock-out, and supervisor attendance log"
                actions={
                    canPunch ? (
                        <div className="flex flex-wrap gap-2">
                            <ActionButton
                                type="button"
                                size="sm"
                                icon={<ZoloIcon name="check" />}
                                onClick={() => router.post('/attendance/punch', { action: 'check_in' })}
                            >
                                Check In Now
                            </ActionButton>
                            <ActionButton
                                type="button"
                                size="sm"
                                variant="outline"
                                icon={<ZoloIcon name="lock" />}
                                onClick={() => router.post('/attendance/punch', { action: 'check_out' })}
                            >
                                Check Out Now
                            </ActionButton>
                        </div>
                    ) : null
                }
            />

            <div className="grid gap-6 lg:grid-cols-12">
                {canAddManual ? (
                    <Card className="border-border/60 shadow-2xs lg:col-span-4">
                        <CardHeader className="border-b border-border/60 pb-4">
                            <CardTitle className="text-base font-semibold">Supervisor Shift Entry</CardTitle>
                        </CardHeader>
                        <CardContent className="pt-5">
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    manualForm.post('/attendance/punch', {
                                        onSuccess: () => manualForm.setData('note', ''),
                                    });
                                }}
                                className="space-y-4"
                            >
                                <FormField id="att_emp" label="Staff Member" required error={manualForm.errors.employee_id}>
                                    <NativeSelect
                                        id="att_emp"
                                        value={manualForm.data.employee_id}
                                        onChange={(e) => manualForm.setData('employee_id', e.target.value)}
                                    >
                                        {employeeOptions.map((emp) => (
                                            <option key={emp.id} value={emp.id}>
                                                {emp.name}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </FormField>
                                <FormField id="att_action" label="Punch Action" required error={manualForm.errors.action}>
                                    <NativeSelect
                                        id="att_action"
                                        value={manualForm.data.action}
                                        onChange={(e) => manualForm.setData('action', e.target.value)}
                                    >
                                        <option value="check_in">Check In</option>
                                        <option value="check_out">Check Out</option>
                                    </NativeSelect>
                                </FormField>
                                <FormField id="att_note" label="Note" error={manualForm.errors.note}>
                                    <Input
                                        id="att_note"
                                        maxLength={200}
                                        value={manualForm.data.note}
                                        onChange={(e) => manualForm.setData('note', e.target.value)}
                                    />
                                </FormField>
                                <ActionButton type="submit" disabled={manualForm.processing} icon={<ZoloIcon name="check" />}>
                                    Record Punch
                                </ActionButton>
                            </form>
                        </CardContent>
                    </Card>
                ) : null}

                <Card className={`border-border/60 shadow-2xs ${canAddManual ? 'lg:col-span-8' : 'lg:col-span-12'}`}>
                    <CardHeader className="border-b border-border/60 pb-4">
                        <CardTitle className="text-base font-semibold">Attendance Log ({records.length})</CardTitle>
                    </CardHeader>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Ref #</TableHead>
                                    <TableHead>Staff</TableHead>
                                    <TableHead>Date</TableHead>
                                    <TableHead>In / Out</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead className="text-right">Action</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {records.length === 0 ? (
                                    <TableRow>
                                        <TableCell colSpan={6} className="h-24 text-center text-muted-foreground">
                                            No attendance entries recorded yet.
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    records.map((row) => (
                                        <TableRow key={row.id}>
                                            <TableCell className="font-mono text-xs">{row.reference_no}</TableCell>
                                            <TableCell className="font-medium">{row.employee_name || '—'}</TableCell>
                                            <TableCell className="font-mono text-xs">{row.date}</TableCell>
                                            <TableCell className="font-mono text-xs">
                                                {row.in_time || '—'} / {row.out_time || 'Open'}
                                            </TableCell>
                                            <TableCell>
                                                <Badge variant={row.is_closed === 1 ? 'secondary' : 'default'}>
                                                    {row.is_closed === 1 ? 'Closed' : 'Active Shift'}
                                                </Badge>
                                            </TableCell>
                                            <TableCell className="text-right">
                                                {canDelete ? (
                                                    <ConfirmDangerDialog
                                                        triggerLabel="Archive"
                                                        title={`Archive attendance ${row.reference_no}?`}
                                                        description="Removed records are excluded from attendance totals."
                                                        confirmLabel="Archive Entry"
                                                        onConfirm={() => router.delete(`/attendance/${row.id}`)}
                                                    />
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
