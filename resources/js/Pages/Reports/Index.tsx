import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { MerchantShell } from '@/components/patterns/MerchantShell';
import { FormField, PageHeader } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { ActionButton } from '@/components/ui/button-group';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { NativeSelect } from '@/components/ui/native-select';

interface ReportOption {
    key: string;
    label: string;
    filterType: string;
}

export default function ReportsIndex({ reportOptions }: { reportOptions: ReportOption[] }) {
    const [selectedKey, setSelectedKey] = useState(reportOptions[0]?.key ?? '');

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (!selectedKey) {
            return;
        }
        router.get(`/reports/${selectedKey}`);
    };

    return (
        <MerchantShell header="Reports">
            <Head title="Report Explorer" />
            <PageHeader
                title="Report Explorer"
                subtitle="Authoritative database financial, inventory, tax, and audit reports"
            />

            <div className="grid gap-6 lg:grid-cols-12">
                <Card className="border-border/60 shadow-2xs lg:col-span-5">
                    <CardHeader className="border-b border-border/60 pb-4">
                        <CardTitle className="text-base font-semibold">Open Report</CardTitle>
                    </CardHeader>
                    <CardContent className="pt-5">
                        <form onSubmit={handleSubmit} className="space-y-4">
                            <FormField id="report_key" label="Report" required>
                                <NativeSelect
                                    id="report_key"
                                    name="report_key"
                                    value={selectedKey}
                                    onChange={(e) => setSelectedKey(e.target.value)}
                                    required
                                >
                                    {reportOptions.map((opt) => (
                                        <option key={opt.key} value={opt.key}>
                                            {opt.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </FormField>

                            <ActionButton type="submit" icon={<ZoloIcon name="reports" />}>
                                Open report
                            </ActionButton>
                        </form>
                    </CardContent>
                </Card>

                <Card className="border-border/60 shadow-2xs lg:col-span-7">
                    <CardHeader className="border-b border-border/60 pb-4">
                        <CardTitle className="text-base font-semibold">
                            Available Reports ({reportOptions.length})
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-2 pt-5 sm:grid-cols-2">
                        {reportOptions.map((opt) => (
                            <Link
                                key={opt.key}
                                href={`/reports/${opt.key}`}
                                className="flex items-center justify-between rounded-md border border-border/60 px-3 py-2 text-sm transition-colors hover:bg-accent hover:text-accent-foreground"
                            >
                                <span className="truncate font-medium">{opt.label}</span>
                                <ZoloIcon name="chevron_right" className="size-3.5 text-muted-foreground" />
                            </Link>
                        ))}
                    </CardContent>
                </Card>
            </div>
        </MerchantShell>
    );
}
