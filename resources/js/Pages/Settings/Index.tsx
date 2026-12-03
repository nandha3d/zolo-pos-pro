import { Head, router, useForm } from '@inertiajs/react';
import { MerchantShell } from '@/components/patterns/MerchantShell';
import { FormField, PageHeader } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { ActionButton } from '@/components/ui/button-group';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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

interface DeliveryPartnerRow {
    id: number;
    name: string;
    description?: string | null;
}

interface PluginRow {
    id: number;
    name: string;
    active_status?: string | null;
}

export default function SettingsIndex({
    heading = 'System & ZATCA Settings',
    siteName,
    currency,
    collectTax,
    taxIsGst,
    secondaryLanguage,
    smsEnabled,
    whatsappEnabled,
    smsSenderId,
    zatcaStatus,
    zatcaEnvironment,
    deliveryPartners,
    plugins,
    canEdit,
}: {
    heading?: string;
    siteName: string;
    currency: string;
    collectTax: string;
    taxIsGst: string;
    secondaryLanguage: string;
    smsEnabled: boolean;
    whatsappEnabled: boolean;
    smsSenderId: string;
    zatcaStatus: string;
    zatcaEnvironment: string;
    deliveryPartners: DeliveryPartnerRow[];
    plugins: PluginRow[];
    canEdit: boolean;
}) {
    const form = useForm({
        site_name: siteName,
        currency,
        collect_tax: collectTax,
        tax_is_gst: taxIsGst,
        invoice_secondary_language: secondaryLanguage,
        sms_enabled: smsEnabled,
        whatsapp_enabled: whatsappEnabled,
        sms_sender_id: smsSenderId,
        zatca_environment: zatcaEnvironment,
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post('/settings');
    };

    return (
        <MerchantShell header="Settings">
            <Head title={heading} />
            <PageHeader
                title={heading}
                subtitle="White-label branding, tax/ZATCA profile, SMS & WhatsApp alerts, and active add-ons"
            />

            <Tabs defaultValue="general" className="space-y-4">
                <TabsList className="h-auto max-w-full flex-wrap justify-start">
                    <TabsTrigger value="general">General, Tax &amp; Messaging</TabsTrigger>
                    <TabsTrigger value="plugins">Plugins ({plugins.length})</TabsTrigger>
                    <TabsTrigger value="partners">Delivery Partners ({deliveryPartners.length})</TabsTrigger>
                </TabsList>

                <TabsContent value="general">
                    <Card className="max-w-3xl border-border/60 shadow-2xs">
                        <CardHeader className="flex flex-row items-center justify-between border-b border-border/60 pb-4">
                            <div>
                                <CardTitle className="text-base font-semibold">Tenant Configuration</CardTitle>
                                <CardDescription>Applied across POS, invoices, and customer receipts</CardDescription>
                            </div>
                            <Badge variant={zatcaStatus === 'active' ? 'default' : 'secondary'}>
                                ZATCA: {zatcaStatus}
                            </Badge>
                        </CardHeader>
                        <CardContent className="pt-5">
                            <form onSubmit={handleSubmit} className="space-y-4">
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <FormField id="site_name" label="White-Label Site Name" required error={form.errors.site_name}>
                                        <Input
                                            id="site_name"
                                            required
                                            maxLength={200}
                                            value={form.data.site_name}
                                            onChange={(e) => form.setData('site_name', e.target.value)}
                                        />
                                    </FormField>
                                    <FormField id="settings_currency" label="Display Currency" error={form.errors.currency}>
                                        <Input
                                            id="settings_currency"
                                            maxLength={50}
                                            value={form.data.currency}
                                            onChange={(e) => form.setData('currency', e.target.value)}
                                        />
                                    </FormField>
                                </div>

                                <div className="grid gap-4 sm:grid-cols-3">
                                    <FormField id="collect_tax" label="Collect Tax" error={form.errors.collect_tax}>
                                        <NativeSelect
                                            id="collect_tax"
                                            value={form.data.collect_tax}
                                            onChange={(e) => form.setData('collect_tax', e.target.value)}
                                        >
                                            <option value="Yes">Yes</option>
                                            <option value="No">No</option>
                                        </NativeSelect>
                                    </FormField>
                                    <FormField id="tax_is_gst" label="GST Mode" error={form.errors.tax_is_gst}>
                                        <NativeSelect
                                            id="tax_is_gst"
                                            value={form.data.tax_is_gst}
                                            onChange={(e) => form.setData('tax_is_gst', e.target.value)}
                                        >
                                            <option value="No">No</option>
                                            <option value="Yes">Yes</option>
                                        </NativeSelect>
                                    </FormField>
                                    <FormField id="secondary_lang" label="Invoice 2nd Language" error={form.errors.invoice_secondary_language}>
                                        <NativeSelect
                                            id="secondary_lang"
                                            value={form.data.invoice_secondary_language}
                                            onChange={(e) => form.setData('invoice_secondary_language', e.target.value)}
                                        >
                                            <option value="none">None</option>
                                            <option value="arabic">Arabic</option>
                                            <option value="french">French</option>
                                            <option value="spanish">Spanish</option>
                                        </NativeSelect>
                                    </FormField>
                                </div>

                                <div className="grid gap-4 sm:grid-cols-2">
                                    <FormField id="zatca_env" label="ZATCA Environment" error={form.errors.zatca_environment}>
                                        <NativeSelect
                                            id="zatca_env"
                                            value={form.data.zatca_environment}
                                            onChange={(e) => form.setData('zatca_environment', e.target.value)}
                                        >
                                            <option value="sandbox">Sandbox</option>
                                            <option value="simulation">Simulation</option>
                                            <option value="production">Production</option>
                                        </NativeSelect>
                                    </FormField>
                                    <FormField id="sms_sender_id" label="SMS / WhatsApp Sender ID" error={form.errors.sms_sender_id}>
                                        <Input
                                            id="sms_sender_id"
                                            maxLength={60}
                                            placeholder="ZOLOPOS"
                                            value={form.data.sms_sender_id}
                                            onChange={(e) => form.setData('sms_sender_id', e.target.value)}
                                        />
                                    </FormField>
                                </div>

                                <div className="flex flex-wrap gap-6 rounded-lg border border-border/60 p-3">
                                    <div className="flex items-center gap-2">
                                        <Checkbox
                                            id="sms_enabled"
                                            checked={form.data.sms_enabled}
                                            onCheckedChange={(checked) => form.setData('sms_enabled', checked === true)}
                                        />
                                        <Label htmlFor="sms_enabled">Enable SMS Order Notifications</Label>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <Checkbox
                                            id="whatsapp_enabled"
                                            checked={form.data.whatsapp_enabled}
                                            onCheckedChange={(checked) => form.setData('whatsapp_enabled', checked === true)}
                                        />
                                        <Label htmlFor="whatsapp_enabled">Enable WhatsApp Receipts</Label>
                                    </div>
                                </div>

                                {canEdit ? (
                                    <div className="pt-2">
                                        <ActionButton type="submit" disabled={form.processing} icon={<ZoloIcon name="check" />}>
                                            Save Settings
                                        </ActionButton>
                                    </div>
                                ) : null}
                            </form>
                        </CardContent>
                    </Card>
                </TabsContent>

                <TabsContent value="plugins">
                    <Card className="border-border/60 shadow-2xs">
                        <CardHeader className="border-b border-border/60 pb-4">
                            <CardTitle className="text-base font-semibold">Installed Plugins &amp; Extensions</CardTitle>
                        </CardHeader>
                        <CardContent className="p-0">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Plugin</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead className="text-right">Action</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {plugins.length === 0 ? (
                                        <TableRow>
                                            <TableCell colSpan={3} className="h-24 text-center text-muted-foreground">
                                                No plugins registered.
                                            </TableCell>
                                        </TableRow>
                                    ) : (
                                        plugins.map((plugin) => (
                                            <TableRow key={plugin.id}>
                                                <TableCell className="font-medium">{plugin.name}</TableCell>
                                                <TableCell>
                                                    <Badge variant={plugin.active_status === 'Active' ? 'default' : 'secondary'}>
                                                        {plugin.active_status || 'Inactive'}
                                                    </Badge>
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    {canEdit ? (
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="sm"
                                                            onClick={() => router.post(`/settings/plugins/${plugin.id}/toggle`)}
                                                        >
                                                            {plugin.active_status === 'Active' ? 'Disable' : 'Enable'}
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
                </TabsContent>

                <TabsContent value="partners">
                    <Card className="border-border/60 shadow-2xs">
                        <CardHeader className="border-b border-border/60 pb-4">
                            <CardTitle className="text-base font-semibold">Active Delivery Partners</CardTitle>
                        </CardHeader>
                        <CardContent className="p-0">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Partner</TableHead>
                                        <TableHead>Description</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {deliveryPartners.length === 0 ? (
                                        <TableRow>
                                            <TableCell colSpan={2} className="h-24 text-center text-muted-foreground">
                                                No delivery partners configured. Configure them in Currencies &amp; Methods.
                                            </TableCell>
                                        </TableRow>
                                    ) : (
                                        deliveryPartners.map((dp) => (
                                            <TableRow key={dp.id}>
                                                <TableCell className="font-medium">{dp.name}</TableCell>
                                                <TableCell className="text-muted-foreground">{dp.description || '—'}</TableCell>
                                            </TableRow>
                                        ))
                                    )}
                                </TableBody>
                            </Table>
                        </CardContent>
                    </Card>
                </TabsContent>
            </Tabs>
        </MerchantShell>
    );
}
