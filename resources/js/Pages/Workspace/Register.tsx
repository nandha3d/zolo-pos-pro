import { Head, useForm } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { MerchantShell } from '@/components/patterns/MerchantShell';
import { FormField, MetricsRow, PageHeader } from '@/components/patterns/PageTemplates';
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

interface DenominationRow {
    id: number;
    amount: string | number;
    description?: string | null;
}

interface RegisterHistoryRow {
    id: number;
    opening_balance: string | number;
    closing_balance?: string | number | null;
    opening_balance_date_time: string;
    closing_balance_date_time?: string | null;
    register_status: number;
    sale_paid_amount?: string | number | null;
    total_expense?: string | number | null;
}

interface SelectOption {
    id: string;
    name: string;
}

export default function WorkspaceRegister({
    currency,
    summary,
    activeRegister,
    counterOptions,
    denominations,
    history,
}: {
    currency: string;
    summary: Record<string, string | number>;
    activeRegister: RegisterHistoryRow | null;
    counterOptions: SelectOption[];
    denominations: DenominationRow[];
    history: RegisterHistoryRow[];
}) {
    const [counts, setCounts] = useState<Record<number, string>>({});

    const countedTotal = useMemo(() => {
        return denominations.reduce((acc, d) => {
            const qty = Number(counts[d.id] ?? 0);
            const val = Number(d.amount ?? 0);
            return acc + (Number.isFinite(qty) && qty > 0 ? qty * val : 0);
        }, 0);
    }, [denominations, counts]);

    const openForm = useForm({
        counter_id: counterOptions[0]?.id ?? '1',
        opening_balance: '0.00',
    });

    const closeForm = useForm({
        closing_balance: '',
    });

    return (
        <MerchantShell header="Cash Register & Shift Drawer">
            <Head title="Cash Register" />
            <PageHeader
                title="Cash Register"
                subtitle="Open shifts, count cash drawer denominations, and reconcile Z-register balances"
            />

            <div className="space-y-6">
                <MetricsRow
                    metrics={[
                        { label: 'Register State', value: activeRegister ? 'OPEN' : 'CLOSED' },
                        {
                            label: 'Opening Balance',
                            value: `${currency} ${Number(summary.opening_balance ?? activeRegister?.opening_balance ?? 0).toFixed(2)}`,
                        },
                        {
                            label: 'Cash Sales Collected',
                            value: `${currency} ${Number(summary.sale_paid_amount ?? 0).toFixed(2)}`,
                        },
                        {
                            label: 'Expected Drawer Cash',
                            value: `${currency} ${Number(summary.expected_cash ?? summary.closing_balance ?? 0).toFixed(2)}`,
                        },
                    ]}
                />

                <div className="grid gap-6 lg:grid-cols-12">
                    <Card className="border-border/60 shadow-2xs lg:col-span-5">
                        <CardHeader className="border-b border-border/60 pb-4">
                            <CardTitle className="text-base font-semibold">
                                {activeRegister ? 'Close Active Register Shift' : 'Open Cash Register Shift'}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4 pt-5">
                            {activeRegister ? (
                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        const closingVal =
                                            closeForm.data.closing_balance !== ''
                                                ? closeForm.data.closing_balance
                                                : countedTotal > 0
                                                    ? countedTotal.toFixed(2)
                                                    : '';
                                        closeForm.transform(() => ({ closing_balance: closingVal || null }));
                                        closeForm.post('/register/close');
                                    }}
                                    className="space-y-4"
                                >
                                    {denominations.length > 0 ? (
                                        <div className="space-y-2 rounded-lg border border-border/60 p-3">
                                            <div className="flex items-center justify-between text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                                                <span>Denomination Counter</span>
                                                <span className="font-mono">
                                                    Counted: {currency} {countedTotal.toFixed(2)}
                                                </span>
                                            </div>
                                            <div className="grid gap-2 sm:grid-cols-2">
                                                {denominations.map((den) => (
                                                    <div key={den.id} className="flex items-center justify-between gap-2 text-xs">
                                                        <span className="font-mono font-medium">
                                                            {currency} {den.amount}
                                                        </span>
                                                        <Input
                                                            aria-label={`Count for ${den.amount}`}
                                                            type="number"
                                                            min="0"
                                                            className="w-20 font-mono"
                                                            value={counts[den.id] ?? ''}
                                                            onChange={(e) =>
                                                                setCounts((prev) => ({ ...prev, [den.id]: e.target.value }))
                                                            }
                                                        />
                                                    </div>
                                                ))}
                                            </div>
                                        </div>
                                    ) : null}

                                    <FormField id="closing_balance" label="Closing Balance Override" error={closeForm.errors.closing_balance}>
                                        <Input
                                            id="closing_balance"
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            placeholder={countedTotal > 0 ? countedTotal.toFixed(2) : 'Leave empty to use expected'}
                                            value={closeForm.data.closing_balance}
                                            onChange={(e) => closeForm.setData('closing_balance', e.target.value)}
                                        />
                                    </FormField>
                                    <ActionButton type="submit" disabled={closeForm.processing} icon={<ZoloIcon name="lock" />}>
                                        Close Register
                                    </ActionButton>
                                </form>
                            ) : (
                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        openForm.post('/register/open');
                                    }}
                                    className="space-y-4"
                                >
                                    <FormField id="reg_counter" label="POS Counter" required error={openForm.errors.counter_id}>
                                        <NativeSelect
                                            id="reg_counter"
                                            value={openForm.data.counter_id}
                                            onChange={(e) => openForm.setData('counter_id', e.target.value)}
                                        >
                                            {counterOptions.map((c) => (
                                                <option key={c.id} value={c.id}>
                                                    {c.name}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                    </FormField>
                                    <FormField id="opening_balance" label="Opening Float" required error={openForm.errors.opening_balance}>
                                        <Input
                                            id="opening_balance"
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            required
                                            value={openForm.data.opening_balance}
                                            onChange={(e) => openForm.setData('opening_balance', e.target.value)}
                                        />
                                    </FormField>
                                    <ActionButton type="submit" disabled={openForm.processing} icon={<ZoloIcon name="check" />}>
                                        Open Register
                                    </ActionButton>
                                </form>
                            )}
                        </CardContent>
                    </Card>

                    <Card className="border-border/60 shadow-2xs lg:col-span-7">
                        <CardHeader className="border-b border-border/60 pb-4">
                            <CardTitle className="text-base font-semibold">Recent Shift History</CardTitle>
                        </CardHeader>
                        <CardContent className="p-0">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Shift ID</TableHead>
                                        <TableHead>Opened</TableHead>
                                        <TableHead className="text-right">Opening</TableHead>
                                        <TableHead className="text-right">Closing</TableHead>
                                        <TableHead>Status</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {history.length === 0 ? (
                                        <TableRow>
                                            <TableCell colSpan={5} className="h-24 text-center text-muted-foreground">
                                                No register shifts recorded yet.
                                            </TableCell>
                                        </TableRow>
                                    ) : (
                                        history.map((row) => (
                                            <TableRow key={row.id}>
                                                <TableCell className="font-mono text-xs">#{row.id}</TableCell>
                                                <TableCell className="text-xs text-muted-foreground">{row.opening_balance_date_time}</TableCell>
                                                <TableCell className="text-right font-mono">
                                                    {currency} {Number(row.opening_balance ?? 0).toFixed(2)}
                                                </TableCell>
                                                <TableCell className="text-right font-mono">
                                                    {row.closing_balance !== null && row.closing_balance !== undefined
                                                        ? `${currency} ${Number(row.closing_balance).toFixed(2)}`
                                                        : '—'}
                                                </TableCell>
                                                <TableCell>
                                                    <Badge variant={row.register_status === 1 ? 'default' : 'secondary'}>
                                                        {row.register_status === 1 ? 'Open' : 'Closed'}
                                                    </Badge>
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
