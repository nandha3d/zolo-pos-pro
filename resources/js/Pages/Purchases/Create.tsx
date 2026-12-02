import { Head, Link, useForm } from '@inertiajs/react';
import { MerchantShell } from '@/components/patterns/MerchantShell';
import { FormField, PageHeader } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { ActionButton, DangerButton } from '@/components/ui/button-group';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';

interface SelectOption {
    id: string;
    name: string;
}

interface PurchaseLine {
    ingredient_id: string;
    quantity_amount: string;
    unit_price: string;
}

export default function PurchasesCreate({
    suppliers,
    ingredients,
    paymentMethods,
    operationId,
    initialItems,
}: {
    suppliers: SelectOption[];
    ingredients: SelectOption[];
    paymentMethods: SelectOption[];
    operationId: string;
    initialItems: PurchaseLine[];
}) {
    const form = useForm({
        client_operation_id: operationId,
        supplier_id: '',
        date: '',
        other: '',
        paid: '',
        payment_id: '',
        note: '',
        items: initialItems.length > 0 ? initialItems : [{ ingredient_id: '', quantity_amount: '', unit_price: '' }],
    });

    const addLine = () => {
        form.setData('items', [...form.data.items, { ingredient_id: '', quantity_amount: '', unit_price: '' }]);
    };

    const removeLine = (idx: number) => {
        if (form.data.items.length <= 1) {
            return;
        }
        form.setData(
            'items',
            form.data.items.filter((_, i) => i !== idx),
        );
    };

    const updateLine = (idx: number, field: keyof PurchaseLine, value: string) => {
        const next = form.data.items.map((item, i) => (i === idx ? { ...item, [field]: value } : item));
        form.setData('items', next);
    };

    const errorList = Object.values(form.errors).filter(Boolean);

    const handleSubmit = (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        form.post('/purchases');
    };

    return (
        <MerchantShell header="Record purchase">
            <Head title="Record purchase" />
            <PageHeader
                title="Record purchase"
                subtitle="Multi-line stock intake with atomic ledger and idempotency protection"
                actions={
                    <Button variant="outline" size="sm" asChild>
                        <Link href="/purchases">
                            <ZoloIcon name="back" />
                            Back to Purchases
                        </Link>
                    </Button>
                }
            />

            {errorList.length > 0 ? (
                <Alert variant="destructive" className="mb-4">
                    <ZoloIcon name="alert" />
                    <AlertDescription>
                        <ul className="list-disc pl-4">
                            {errorList.map((err, i) => (
                                <li key={i}>{err}</li>
                            ))}
                        </ul>
                    </AlertDescription>
                </Alert>
            ) : null}

            <Card className="border-border/60 shadow-2xs">
                <CardHeader className="border-b border-border/60 pb-4">
                    <CardTitle className="text-base font-semibold">Purchase Invoice Details</CardTitle>
                </CardHeader>
                <CardContent className="pt-5">
                    <form id="purchase-form" onSubmit={handleSubmit} className="space-y-6">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField id="supplier_id" label="Supplier" required error={form.errors.supplier_id}>
                                <NativeSelect
                                    id="supplier_id"
                                    name="supplier_id"
                                    required
                                    value={form.data.supplier_id}
                                    onChange={(e) => form.setData('supplier_id', e.target.value)}
                                >
                                    <option value="">Select supplier</option>
                                    {suppliers.map((s) => (
                                        <option key={s.id} value={s.id}>
                                            {s.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </FormField>

                            <FormField id="date" label="Date" error={form.errors.date}>
                                <Input
                                    id="date"
                                    name="date"
                                    type="date"
                                    value={form.data.date}
                                    onChange={(e) => form.setData('date', e.target.value)}
                                />
                            </FormField>
                        </div>

                        <div className="space-y-3">
                            <div className="flex items-center justify-between">
                                <h2 className="text-sm font-semibold">Ingredients</h2>
                                <Button
                                    id="purchase-add-item"
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={addLine}
                                >
                                    <ZoloIcon name="add" />
                                    Add ingredient
                                </Button>
                            </div>

                            <div id="purchase-items" className="space-y-3">
                                {form.data.items.map((item, idx) => (
                                    <div
                                        key={idx}
                                        data-purchase-item
                                        className="grid items-end gap-3 rounded-md border border-border/60 p-3 sm:grid-cols-12"
                                    >
                                        <div className="sm:col-span-5">
                                            <FormField id={`ingredient_${idx}`} label="Ingredient" required>
                                                <NativeSelect
                                                    id={`ingredient_${idx}`}
                                                    name={`items[${idx}][ingredient_id]`}
                                                    required
                                                    value={item.ingredient_id}
                                                    onChange={(e) => updateLine(idx, 'ingredient_id', e.target.value)}
                                                >
                                                    <option value="">Select ingredient</option>
                                                    {ingredients.map((ing) => (
                                                        <option key={ing.id} value={ing.id}>
                                                            {ing.name}
                                                        </option>
                                                    ))}
                                                </NativeSelect>
                                            </FormField>
                                        </div>

                                        <div className="sm:col-span-3">
                                            <FormField id={`quantity_${idx}`} label="Quantity" required>
                                                <Input
                                                    id={`quantity_${idx}`}
                                                    name={`items[${idx}][quantity_amount]`}
                                                    inputMode="decimal"
                                                    required
                                                    value={item.quantity_amount}
                                                    onChange={(e) => updateLine(idx, 'quantity_amount', e.target.value)}
                                                />
                                            </FormField>
                                        </div>

                                        <div className="sm:col-span-3">
                                            <FormField id={`price_${idx}`} label="Unit price" required>
                                                <Input
                                                    id={`price_${idx}`}
                                                    name={`items[${idx}][unit_price]`}
                                                    inputMode="decimal"
                                                    required
                                                    value={item.unit_price}
                                                    onChange={(e) => updateLine(idx, 'unit_price', e.target.value)}
                                                />
                                            </FormField>
                                        </div>

                                        <div className="sm:col-span-1">
                                            <DangerButton
                                                mode="ghost"
                                                type="button"
                                                icon={<ZoloIcon name="trash" />}
                                                disabled={form.data.items.length <= 1}
                                                onClick={() => removeLine(idx)}
                                            >
                                                <span className="sr-only">Remove ingredient</span>
                                            </DangerButton>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField id="other" label="Other charges" error={form.errors.other}>
                                <Input
                                    id="other"
                                    name="other"
                                    inputMode="decimal"
                                    value={form.data.other}
                                    onChange={(e) => form.setData('other', e.target.value)}
                                />
                            </FormField>

                            <FormField id="paid" label="Amount paid" error={form.errors.paid}>
                                <Input
                                    id="paid"
                                    name="paid"
                                    inputMode="decimal"
                                    value={form.data.paid}
                                    onChange={(e) => form.setData('paid', e.target.value)}
                                />
                            </FormField>

                            <FormField id="payment_id" label="Payment method" error={form.errors.payment_id}>
                                <NativeSelect
                                    id="payment_id"
                                    name="payment_id"
                                    value={form.data.payment_id}
                                    onChange={(e) => form.setData('payment_id', e.target.value)}
                                >
                                    <option value="">Default</option>
                                    {paymentMethods.map((pm) => (
                                        <option key={pm.id} value={pm.id}>
                                            {pm.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </FormField>

                            <FormField id="note" label="Note" error={form.errors.note}>
                                <Input
                                    id="note"
                                    name="note"
                                    maxLength={200}
                                    value={form.data.note}
                                    onChange={(e) => form.setData('note', e.target.value)}
                                />
                            </FormField>
                        </div>

                        <div className="flex justify-end gap-2 border-t border-border/60 pt-4">
                            <Button variant="outline" size="sm" asChild>
                                <Link href="/purchases">Cancel</Link>
                            </Button>
                            <ActionButton type="submit" disabled={form.processing} icon={<ZoloIcon name="check" />}>
                                Save purchase
                            </ActionButton>
                        </div>
                    </form>
                </CardContent>
            </Card>
        </MerchantShell>
    );
}
