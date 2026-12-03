import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { MerchantShell } from '@/components/patterns/MerchantShell';
import { ConfirmDangerDialog, FormField, PageHeader } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { Button } from '@/components/ui/button';
import { ActionButton } from '@/components/ui/button-group';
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
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';

interface CurrencyRow {
    id: number;
    currency: string;
    conversion_rate: string | number;
}

interface MethodRow {
    id: number;
    name: string;
    description?: string | null;
    order_by?: number | null;
}

interface DenominationRow {
    id: number;
    amount: string | number;
    description?: string | null;
}

interface PartnerRow {
    id: number;
    name: string;
    aggregator_tran_code?: string | null;
    description?: string | null;
}

export default function FinanceCurrenciesMethods({
    currencies,
    paymentMethods,
    denominations,
    deliveryPartners,
    canAdd,
    canEdit,
    canDelete,
}: {
    currencies: CurrencyRow[];
    paymentMethods: MethodRow[];
    denominations: DenominationRow[];
    deliveryPartners: PartnerRow[];
    canAdd: boolean;
    canEdit: boolean;
    canDelete: boolean;
}) {
    const [editCur, setEditCur] = useState<CurrencyRow | null>(null);
    const curForm = useForm({ currency: '', conversion_rate: '1' });

    const [editMethod, setEditMethod] = useState<MethodRow | null>(null);
    const methodForm = useForm({ name: '', description: '', order_by: '0' });

    const denomForm = useForm({ amount: '', description: '' });
    const partnerForm = useForm({ name: '', aggregator_tran_code: '', description: '' });

    return (
        <MerchantShell header="Currencies, Payments & Tenders">
            <Head title="Currencies & Payment Methods" />
            <PageHeader
                title="Currencies & Payment Methods"
                subtitle="Exchange rates, tender types, register denominations, and delivery partners"
            />

            <Tabs defaultValue="currencies" className="space-y-4">
                <TabsList>
                    <TabsTrigger value="currencies">Currencies ({currencies.length})</TabsTrigger>
                    <TabsTrigger value="methods">Payment Methods ({paymentMethods.length})</TabsTrigger>
                    <TabsTrigger value="denominations">Denominations ({denominations.length})</TabsTrigger>
                    <TabsTrigger value="partners">Delivery Partners ({deliveryPartners.length})</TabsTrigger>
                </TabsList>

                <TabsContent value="currencies">
                    <div className="grid gap-6 lg:grid-cols-12">
                        {canAdd || (editCur && canEdit) ? (
                            <Card className="border-border/60 shadow-2xs lg:col-span-4">
                                <CardHeader className="border-b border-border/60 pb-4">
                                    <CardTitle className="text-base font-semibold">
                                        {editCur ? `Edit ${editCur.currency}` : 'Add Currency'}
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="pt-5">
                                    <form
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            const reset = () => {
                                                setEditCur(null);
                                                curForm.setData({ currency: '', conversion_rate: '1' });
                                            };
                                            if (editCur) {
                                                curForm.put(`/finance/currencies/${editCur.id}`, { onSuccess: reset });
                                            } else {
                                                curForm.post('/finance/currencies', { onSuccess: reset });
                                            }
                                        }}
                                        className="space-y-4"
                                    >
                                        <FormField id="cur_code" label="Currency Code / Symbol" required error={curForm.errors.currency}>
                                            <Input
                                                id="cur_code"
                                                required
                                                maxLength={10}
                                                placeholder="SAR"
                                                value={curForm.data.currency}
                                                onChange={(e) => curForm.setData('currency', e.target.value)}
                                            />
                                        </FormField>
                                        <FormField id="cur_rate" label="Conversion Rate" required error={curForm.errors.conversion_rate}>
                                            <Input
                                                id="cur_rate"
                                                type="number"
                                                step="0.0001"
                                                min="0.0001"
                                                required
                                                value={curForm.data.conversion_rate}
                                                onChange={(e) => curForm.setData('conversion_rate', e.target.value)}
                                            />
                                        </FormField>
                                        <div className="flex gap-2">
                                            <ActionButton type="submit" disabled={curForm.processing} icon={<ZoloIcon name="check" />}>
                                                {editCur ? 'Update Currency' : 'Save Currency'}
                                            </ActionButton>
                                            {editCur ? (
                                                <Button type="button" variant="outline" size="sm" onClick={() => setEditCur(null)}>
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
                                <CardTitle className="text-base font-semibold">Configured Currencies</CardTitle>
                            </CardHeader>
                            <CardContent className="p-0">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Currency</TableHead>
                                            <TableHead className="text-right">Rate</TableHead>
                                            <TableHead className="text-right">Actions</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {currencies.map((row) => (
                                            <TableRow key={row.id}>
                                                <TableCell className="font-mono font-semibold">{row.currency}</TableCell>
                                                <TableCell className="text-right font-mono tabular-nums">{row.conversion_rate}</TableCell>
                                                <TableCell className="text-right">
                                                    <div className="inline-flex gap-1.5">
                                                        {canEdit ? (
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                                size="sm"
                                                                onClick={() => {
                                                                    setEditCur(row);
                                                                    curForm.setData({
                                                                        currency: row.currency,
                                                                        conversion_rate: String(row.conversion_rate),
                                                                    });
                                                                }}
                                                            >
                                                                Edit
                                                            </Button>
                                                        ) : null}
                                                        {canDelete ? (
                                                            <ConfirmDangerDialog
                                                                triggerLabel="Archive"
                                                                title={`Archive currency "${row.currency}"?`}
                                                                description="Archived currencies will no longer appear at POS checkout."
                                                                confirmLabel="Archive Currency"
                                                                onConfirm={() => router.delete(`/finance/currencies/${row.id}`)}
                                                            />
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

                <TabsContent value="methods">
                    <div className="grid gap-6 lg:grid-cols-12">
                        {canAdd || (editMethod && canEdit) ? (
                            <Card className="border-border/60 shadow-2xs lg:col-span-4">
                                <CardHeader className="border-b border-border/60 pb-4">
                                    <CardTitle className="text-base font-semibold">
                                        {editMethod ? `Edit ${editMethod.name}` : 'Add Payment Method'}
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="pt-5">
                                    <form
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            const reset = () => {
                                                setEditMethod(null);
                                                methodForm.setData({ name: '', description: '', order_by: '0' });
                                            };
                                            if (editMethod) {
                                                methodForm.put(`/finance/payment-methods/${editMethod.id}`, { onSuccess: reset });
                                            } else {
                                                methodForm.post('/finance/payment-methods', { onSuccess: reset });
                                            }
                                        }}
                                        className="space-y-4"
                                    >
                                        <FormField id="pm_name" label="Name" required error={methodForm.errors.name}>
                                            <Input
                                                id="pm_name"
                                                required
                                                maxLength={100}
                                                value={methodForm.data.name}
                                                onChange={(e) => methodForm.setData('name', e.target.value)}
                                            />
                                        </FormField>
                                        <FormField id="pm_order" label="Sort Order" error={methodForm.errors.order_by}>
                                            <Input
                                                id="pm_order"
                                                type="number"
                                                min="0"
                                                value={methodForm.data.order_by}
                                                onChange={(e) => methodForm.setData('order_by', e.target.value)}
                                            />
                                        </FormField>
                                        <FormField id="pm_desc" label="Description" error={methodForm.errors.description}>
                                            <Input
                                                id="pm_desc"
                                                maxLength={250}
                                                value={methodForm.data.description}
                                                onChange={(e) => methodForm.setData('description', e.target.value)}
                                            />
                                        </FormField>
                                        <div className="flex gap-2">
                                            <ActionButton type="submit" disabled={methodForm.processing} icon={<ZoloIcon name="check" />}>
                                                {editMethod ? 'Update Method' : 'Save Method'}
                                            </ActionButton>
                                            {editMethod ? (
                                                <Button type="button" variant="outline" size="sm" onClick={() => setEditMethod(null)}>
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
                                <CardTitle className="text-base font-semibold">Payment Methods</CardTitle>
                            </CardHeader>
                            <CardContent className="p-0">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Name</TableHead>
                                            <TableHead>Order</TableHead>
                                            <TableHead>Description</TableHead>
                                            <TableHead className="text-right">Actions</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {paymentMethods.map((row) => (
                                            <TableRow key={row.id}>
                                                <TableCell className="font-medium">{row.name}</TableCell>
                                                <TableCell className="font-mono text-xs">{row.order_by ?? 0}</TableCell>
                                                <TableCell className="text-muted-foreground">{row.description || '—'}</TableCell>
                                                <TableCell className="text-right">
                                                    <div className="inline-flex gap-1.5">
                                                        {canEdit ? (
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                                size="sm"
                                                                onClick={() => {
                                                                    setEditMethod(row);
                                                                    methodForm.setData({
                                                                        name: row.name,
                                                                        description: row.description ?? '',
                                                                        order_by: String(row.order_by ?? 0),
                                                                    });
                                                                }}
                                                            >
                                                                Edit
                                                            </Button>
                                                        ) : null}
                                                        {canDelete ? (
                                                            <ConfirmDangerDialog
                                                                triggerLabel="Archive"
                                                                title={`Archive method "${row.name}"?`}
                                                                description="Existing sale payments remain linked to this record."
                                                                confirmLabel="Archive Method"
                                                                onConfirm={() => router.delete(`/finance/payment-methods/${row.id}`)}
                                                            />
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

                <TabsContent value="denominations">
                    <div className="grid gap-6 lg:grid-cols-12">
                        {canAdd ? (
                            <Card className="border-border/60 shadow-2xs lg:col-span-4">
                                <CardHeader className="border-b border-border/60 pb-4">
                                    <CardTitle className="text-base font-semibold">Add Cash Denomination</CardTitle>
                                </CardHeader>
                                <CardContent className="pt-5">
                                    <form
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            denomForm.post('/finance/denominations', {
                                                onSuccess: () => denomForm.setData({ amount: '', description: '' }),
                                            });
                                        }}
                                        className="space-y-4"
                                    >
                                        <FormField id="den_amount" label="Note / Coin Amount" required error={denomForm.errors.amount}>
                                            <Input
                                                id="den_amount"
                                                type="number"
                                                step="0.01"
                                                min="0.01"
                                                required
                                                value={denomForm.data.amount}
                                                onChange={(e) => denomForm.setData('amount', e.target.value)}
                                            />
                                        </FormField>
                                        <FormField id="den_desc" label="Label / Description" error={denomForm.errors.description}>
                                            <Input
                                                id="den_desc"
                                                maxLength={50}
                                                placeholder="100 Bill"
                                                value={denomForm.data.description}
                                                onChange={(e) => denomForm.setData('description', e.target.value)}
                                            />
                                        </FormField>
                                        <ActionButton type="submit" disabled={denomForm.processing} icon={<ZoloIcon name="check" />}>
                                            Save Denomination
                                        </ActionButton>
                                    </form>
                                </CardContent>
                            </Card>
                        ) : null}

                        <Card className="border-border/60 shadow-2xs lg:col-span-8">
                            <CardHeader className="border-b border-border/60 pb-4">
                                <CardTitle className="text-base font-semibold">Cash Drawer Denominations</CardTitle>
                            </CardHeader>
                            <CardContent className="p-0">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead className="text-right">Amount</TableHead>
                                            <TableHead>Description</TableHead>
                                            <TableHead className="text-right">Actions</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {denominations.map((row) => (
                                            <TableRow key={row.id}>
                                                <TableCell className="text-right font-mono font-semibold">{row.amount}</TableCell>
                                                <TableCell className="text-muted-foreground">{row.description || '—'}</TableCell>
                                                <TableCell className="text-right">
                                                    {canDelete ? (
                                                        <ConfirmDangerDialog
                                                            triggerLabel="Archive"
                                                            title={`Archive denomination ${row.amount}?`}
                                                            description="Cash register close screen will omit this denomination."
                                                            confirmLabel="Archive Denomination"
                                                            onConfirm={() => router.delete(`/finance/denominations/${row.id}`)}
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

                <TabsContent value="partners">
                    <div className="grid gap-6 lg:grid-cols-12">
                        {canAdd ? (
                            <Card className="border-border/60 shadow-2xs lg:col-span-4">
                                <CardHeader className="border-b border-border/60 pb-4">
                                    <CardTitle className="text-base font-semibold">Add Delivery Partner</CardTitle>
                                </CardHeader>
                                <CardContent className="pt-5">
                                    <form
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            partnerForm.post('/finance/delivery-partners', {
                                                onSuccess: () =>
                                                    partnerForm.setData({
                                                        name: '',
                                                        aggregator_tran_code: '',
                                                        description: '',
                                                    }),
                                            });
                                        }}
                                        className="space-y-4"
                                    >
                                        <FormField id="dp_name" label="Partner Name" required error={partnerForm.errors.name}>
                                            <Input
                                                id="dp_name"
                                                required
                                                maxLength={50}
                                                value={partnerForm.data.name}
                                                onChange={(e) => partnerForm.setData('name', e.target.value)}
                                            />
                                        </FormField>
                                        <FormField id="dp_code" label="Aggregator Code" error={partnerForm.errors.aggregator_tran_code}>
                                            <Input
                                                id="dp_code"
                                                maxLength={50}
                                                value={partnerForm.data.aggregator_tran_code}
                                                onChange={(e) => partnerForm.setData('aggregator_tran_code', e.target.value)}
                                            />
                                        </FormField>
                                        <FormField id="dp_desc" label="Description" error={partnerForm.errors.description}>
                                            <Input
                                                id="dp_desc"
                                                maxLength={100}
                                                value={partnerForm.data.description}
                                                onChange={(e) => partnerForm.setData('description', e.target.value)}
                                            />
                                        </FormField>
                                        <ActionButton type="submit" disabled={partnerForm.processing} icon={<ZoloIcon name="check" />}>
                                            Save Partner
                                        </ActionButton>
                                    </form>
                                </CardContent>
                            </Card>
                        ) : null}

                        <Card className="border-border/60 shadow-2xs lg:col-span-8">
                            <CardHeader className="border-b border-border/60 pb-4">
                                <CardTitle className="text-base font-semibold">Delivery Partners</CardTitle>
                            </CardHeader>
                            <CardContent className="p-0">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Partner</TableHead>
                                            <TableHead>Code</TableHead>
                                            <TableHead>Description</TableHead>
                                            <TableHead className="text-right">Actions</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {deliveryPartners.map((row) => (
                                            <TableRow key={row.id}>
                                                <TableCell className="font-medium">{row.name}</TableCell>
                                                <TableCell className="font-mono text-xs">{row.aggregator_tran_code || '—'}</TableCell>
                                                <TableCell className="text-muted-foreground">{row.description || '—'}</TableCell>
                                                <TableCell className="text-right">
                                                    {canDelete ? (
                                                        <ConfirmDangerDialog
                                                            triggerLabel="Archive"
                                                            title={`Archive partner "${row.name}"?`}
                                                            description="Existing delivery orders retain this partner label."
                                                            confirmLabel="Archive Partner"
                                                            onConfirm={() => router.delete(`/finance/delivery-partners/${row.id}`)}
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
