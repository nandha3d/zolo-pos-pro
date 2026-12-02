import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { MerchantShell } from '@/components/patterns/MerchantShell';
import { FormField, PageHeader } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { Button } from '@/components/ui/button';
import { ActionButton, ButtonGroup } from '@/components/ui/button-group';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

export default function ReportsShow({
    reportKey,
    report,
    filterType,
    filters,
    rows,
    links,
    canExport,
}: {
    reportKey: string;
    report: {
        title: string;
        headers: string[];
        summary?: Record<string, string | number | null>;
    };
    filterType: 'date' | 'range' | 'supplier' | 'customer' | 'none';
    filters: {
        date?: string;
        start_date?: string;
        end_date?: string;
        supplier_id?: string | number;
        customer_id?: string | number;
    };
    rows: Array<Array<string | number | null> | Record<string, string | number | null>>;
    links: PaginationLink[];
    canExport: boolean;
}) {
    const [date, setDate] = useState(String(filters.date ?? ''));
    const [startDate, setStartDate] = useState(String(filters.start_date ?? ''));
    const [endDate, setEndDate] = useState(String(filters.end_date ?? ''));
    const [supplierId, setSupplierId] = useState(String(filters.supplier_id ?? ''));
    const [customerId, setCustomerId] = useState(String(filters.customer_id ?? ''));

    const buildQueryParams = (extra?: Record<string, string>) => {
        const params = new URLSearchParams();
        if (filterType === 'date' && date) params.set('date', date);
        if (filterType !== 'date' && filterType !== 'none') {
            if (startDate) params.set('start_date', startDate);
            if (endDate) params.set('end_date', endDate);
        }
        if (filterType === 'supplier' && supplierId) params.set('supplier_id', supplierId);
        if (filterType === 'customer' && customerId) params.set('customer_id', customerId);
        if (extra) {
            for (const [k, v] of Object.entries(extra)) {
                params.set(k, v);
            }
        }
        return params.toString();
    };

    const handleFilter = (e: React.FormEvent) => {
        e.preventDefault();
        const qs = buildQueryParams();
        router.get(`/reports/${reportKey}${qs ? `?${qs}` : ''}`);
    };

    const summaryEntries = Object.entries(report.summary ?? {}).filter(
        ([, val]) => val !== null && (typeof val === 'string' || typeof val === 'number'),
    );

    return (
        <MerchantShell header={report.title}>
            <Head title={report.title} />
            <PageHeader
                title={report.title}
                subtitle={`Report Key: ${reportKey}`}
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        {canExport ? (
                            <ButtonGroup ariaLabel="Export Report">
                                {(['csv', 'xlsx', 'pdf'] as const).map((fmt) => (
                                    <Button key={fmt} variant="outline" size="sm" asChild>
                                        <a href={`/reports/${reportKey}/export?${buildQueryParams({ export: fmt })}`}>
                                            Export {fmt === 'xlsx' ? 'Excel' : fmt.toUpperCase()}
                                        </a>
                                    </Button>
                                ))}
                            </ButtonGroup>
                        ) : null}
                        <Button variant="outline" size="sm" asChild>
                            <Link href="/reports">
                                <ZoloIcon name="back" />
                                All reports
                            </Link>
                        </Button>
                    </div>
                }
            />

            {filterType !== 'none' ? (
                <Card className="mb-6 border-border/60 shadow-2xs">
                    <CardContent className="pt-5">
                        <form onSubmit={handleFilter} className="flex flex-wrap items-end gap-4">
                            {filterType === 'date' ? (
                                <FormField id="date" label="Date">
                                    <Input
                                        id="date"
                                        name="date"
                                        type="date"
                                        value={date}
                                        onChange={(e) => setDate(e.target.value)}
                                    />
                                </FormField>
                            ) : (
                                <>
                                    <FormField id="start_date" label="Start date">
                                        <Input
                                            id="start_date"
                                            name="start_date"
                                            type="date"
                                            value={startDate}
                                            onChange={(e) => setStartDate(e.target.value)}
                                        />
                                    </FormField>
                                    <FormField id="end_date" label="End date">
                                        <Input
                                            id="end_date"
                                            name="end_date"
                                            type="date"
                                            value={endDate}
                                            onChange={(e) => setEndDate(e.target.value)}
                                        />
                                    </FormField>
                                </>
                            )}

                            {filterType === 'supplier' ? (
                                <FormField id="supplier_id" label="Supplier ID">
                                    <Input
                                        id="supplier_id"
                                        name="supplier_id"
                                        inputMode="numeric"
                                        value={supplierId}
                                        onChange={(e) => setSupplierId(e.target.value)}
                                    />
                                </FormField>
                            ) : null}

                            {filterType === 'customer' ? (
                                <FormField id="customer_id" label="Customer ID">
                                    <Input
                                        id="customer_id"
                                        name="customer_id"
                                        inputMode="numeric"
                                        value={customerId}
                                        onChange={(e) => setCustomerId(e.target.value)}
                                    />
                                </FormField>
                            ) : null}

                            <ActionButton type="submit" icon={<ZoloIcon name="sliders" />}>
                                Apply filters
                            </ActionButton>
                        </form>
                    </CardContent>
                </Card>
            ) : null}

            {summaryEntries.length > 0 ? (
                <div className="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    {summaryEntries.map(([label, value]) => (
                        <Card key={label} className="border-border/60 shadow-2xs">
                            <CardHeader className="pb-1">
                                <CardTitle className="text-xs font-medium text-muted-foreground uppercase">
                                    {label.replace(/_/g, ' ')}
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="font-mono text-lg font-semibold">{String(value)}</div>
                            </CardContent>
                        </Card>
                    ))}
                </div>
            ) : null}

            <Card className="border-border/60 shadow-2xs">
                <CardContent className="p-0">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                {report.headers.map((header) => (
                                    <TableHead key={header}>{header}</TableHead>
                                ))}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {rows.length === 0 ? (
                                <TableRow>
                                    <TableCell
                                        colSpan={Math.max(1, report.headers.length)}
                                        className="py-8 text-center text-muted-foreground"
                                    >
                                        No report rows matched the selected filters.
                                    </TableCell>
                                </TableRow>
                            ) : (
                                rows.map((row, rIdx) => {
                                    const cells = Array.isArray(row) ? row : Object.values(row);
                                    return (
                                        <TableRow key={rIdx}>
                                            {cells.map((val, cIdx) => (
                                                <TableCell key={cIdx}>{val ?? '—'}</TableCell>
                                            ))}
                                        </TableRow>
                                    );
                                })
                            )}
                        </TableBody>
                    </Table>
                </CardContent>
                {links.length > 3 ? (
                    <div className="flex flex-wrap justify-end gap-1 border-t border-border/60 px-4 py-3">
                        {links.map((link, idx) =>
                            link.url ? (
                                <Button key={idx} variant={link.active ? 'default' : 'outline'} size="xs" asChild>
                                    <Link href={link.url}>{link.label.replace(/&laquo;|&raquo;/g, '').trim()}</Link>
                                </Button>
                            ) : null,
                        )}
                    </div>
                ) : null}
            </Card>
        </MerchantShell>
    );
}
