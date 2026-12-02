import { Head, Link, router, useForm } from '@inertiajs/react';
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

interface PromotionRow {
    id: number;
    title: string;
    start_date: string;
    end_date: string;
    type: number;
    food_menu_id?: string | null;
    qty?: number | null;
    get_food_menu_id?: string | null;
    get_qty?: number | null;
    discount?: string | null;
    promotion_code?: string | null;
    status: number;
}

interface SelectOption {
    id: string;
    name: string;
}

export default function CatalogPromotions({
    promotions,
    menuOptions,
    canAdd,
    canEdit,
    canDelete,
}: {
    promotions: PromotionRow[];
    menuOptions: SelectOption[];
    canAdd: boolean;
    canEdit: boolean;
    canDelete: boolean;
}) {
    const [editing, setEditing] = useState<PromotionRow | null>(null);
    const today = new Date().toISOString().slice(0, 10);
    const nextMonth = new Date(Date.now() + 30 * 86400000).toISOString().slice(0, 10);

    const form = useForm({
        title: '',
        start_date: today,
        end_date: nextMonth,
        type: '1',
        food_menu_id: menuOptions[0]?.id ?? '',
        qty: '1',
        get_food_menu_id: menuOptions[0]?.id ?? '',
        get_qty: '1',
        discount: '10%',
        promotion_code: '',
        status: '1',
    });

    const resetForm = () => {
        setEditing(null);
        form.setData({
            title: '',
            start_date: today,
            end_date: nextMonth,
            type: '1',
            food_menu_id: menuOptions[0]?.id ?? '',
            qty: '1',
            get_food_menu_id: menuOptions[0]?.id ?? '',
            get_qty: '1',
            discount: '10%',
            promotion_code: '',
            status: '1',
        });
    };

    const startEdit = (row: PromotionRow) => {
        setEditing(row);
        form.setData({
            title: row.title,
            start_date: row.start_date,
            end_date: row.end_date,
            type: String(row.type ?? 1),
            food_menu_id: String(row.food_menu_id ?? ''),
            qty: String(row.qty ?? 1),
            get_food_menu_id: String(row.get_food_menu_id ?? ''),
            get_qty: String(row.get_qty ?? 1),
            discount: row.discount ?? '',
            promotion_code: row.promotion_code ?? '',
            status: String(row.status ?? 1),
        });
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (editing) {
            form.put(`/promotions/${editing.id}`, { onSuccess: resetForm });
        } else {
            form.post('/promotions', { onSuccess: resetForm });
        }
    };

    const menuLabel = (id?: string | null) =>
        menuOptions.find((m) => m.id === String(id ?? ''))?.name ?? (id || 'Any');

    return (
        <MerchantShell header="Promotions & Offers">
            <Head title="Promotions" />
            <PageHeader
                title="Promotions"
                subtitle="Percentage discounts, promo codes, and Buy-X-Get-Y campaigns"
                actions={
                    <Button variant="outline" size="sm" asChild>
                        <Link href="/pos">
                            <ZoloIcon name="pos" />
                            Open POS
                        </Link>
                    </Button>
                }
            />

            <div className="grid gap-6 lg:grid-cols-12">
                {canAdd || (editing && canEdit) ? (
                    <Card className="border-border/60 shadow-2xs lg:col-span-5">
                        <CardHeader className="border-b border-border/60 pb-4">
                            <CardTitle className="text-base font-semibold">
                                {editing ? `Edit ${editing.title}` : 'Create Promotion'}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="pt-5">
                            <form onSubmit={handleSubmit} className="space-y-4">
                                <FormField id="promo_title" label="Promotion Title" required error={form.errors.title}>
                                    <Input
                                        id="promo_title"
                                        required
                                        maxLength={250}
                                        value={form.data.title}
                                        onChange={(e) => form.setData('title', e.target.value)}
                                    />
                                </FormField>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <FormField id="promo_start" label="Start Date" required error={form.errors.start_date}>
                                        <Input
                                            id="promo_start"
                                            type="date"
                                            required
                                            value={form.data.start_date}
                                            onChange={(e) => form.setData('start_date', e.target.value)}
                                        />
                                    </FormField>
                                    <FormField id="promo_end" label="End Date" required error={form.errors.end_date}>
                                        <Input
                                            id="promo_end"
                                            type="date"
                                            required
                                            value={form.data.end_date}
                                            onChange={(e) => form.setData('end_date', e.target.value)}
                                        />
                                    </FormField>
                                </div>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <FormField id="promo_type" label="Offer Type" required error={form.errors.type}>
                                        <NativeSelect
                                            id="promo_type"
                                            value={form.data.type}
                                            onChange={(e) => form.setData('type', e.target.value)}
                                        >
                                            <option value="1">Discount (% or Flat)</option>
                                            <option value="2">Buy X Get Y</option>
                                        </NativeSelect>
                                    </FormField>
                                    <FormField id="promo_code" label="Promo Code" error={form.errors.promotion_code}>
                                        <Input
                                            id="promo_code"
                                            maxLength={50}
                                            placeholder="Optional code"
                                            value={form.data.promotion_code}
                                            onChange={(e) => form.setData('promotion_code', e.target.value)}
                                        />
                                    </FormField>
                                </div>

                                {form.data.type === '1' ? (
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <FormField id="promo_menu" label="Menu Item (optional)" error={form.errors.food_menu_id}>
                                            <NativeSelect
                                                id="promo_menu"
                                                value={form.data.food_menu_id}
                                                onChange={(e) => form.setData('food_menu_id', e.target.value)}
                                            >
                                                <option value="">All Items</option>
                                                {menuOptions.map((m) => (
                                                    <option key={m.id} value={m.id}>
                                                        {m.name}
                                                    </option>
                                                ))}
                                            </NativeSelect>
                                        </FormField>
                                        <FormField id="promo_discount" label="Discount" error={form.errors.discount}>
                                            <Input
                                                id="promo_discount"
                                                maxLength={10}
                                                placeholder="10% or 5.00"
                                                value={form.data.discount}
                                                onChange={(e) => form.setData('discount', e.target.value)}
                                            />
                                        </FormField>
                                    </div>
                                ) : (
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <FormField id="promo_buy_menu" label="Buy Item" error={form.errors.food_menu_id}>
                                            <NativeSelect
                                                id="promo_buy_menu"
                                                value={form.data.food_menu_id}
                                                onChange={(e) => form.setData('food_menu_id', e.target.value)}
                                            >
                                                {menuOptions.map((m) => (
                                                    <option key={m.id} value={m.id}>
                                                        {m.name}
                                                    </option>
                                                ))}
                                            </NativeSelect>
                                        </FormField>
                                        <FormField id="promo_buy_qty" label="Buy Qty" error={form.errors.qty}>
                                            <Input
                                                id="promo_buy_qty"
                                                type="number"
                                                min="1"
                                                value={form.data.qty}
                                                onChange={(e) => form.setData('qty', e.target.value)}
                                            />
                                        </FormField>
                                        <FormField id="promo_get_menu" label="Get Item" error={form.errors.get_food_menu_id}>
                                            <NativeSelect
                                                id="promo_get_menu"
                                                value={form.data.get_food_menu_id}
                                                onChange={(e) => form.setData('get_food_menu_id', e.target.value)}
                                            >
                                                {menuOptions.map((m) => (
                                                    <option key={m.id} value={m.id}>
                                                        {m.name}
                                                    </option>
                                                ))}
                                            </NativeSelect>
                                        </FormField>
                                        <FormField id="promo_get_qty" label="Get Qty" error={form.errors.get_qty}>
                                            <Input
                                                id="promo_get_qty"
                                                type="number"
                                                min="1"
                                                value={form.data.get_qty}
                                                onChange={(e) => form.setData('get_qty', e.target.value)}
                                            />
                                        </FormField>
                                    </div>
                                )}

                                <FormField id="promo_status" label="Status" error={form.errors.status}>
                                    <NativeSelect
                                        id="promo_status"
                                        value={form.data.status}
                                        onChange={(e) => form.setData('status', e.target.value)}
                                    >
                                        <option value="1">Active</option>
                                        <option value="2">Inactive</option>
                                    </NativeSelect>
                                </FormField>

                                <div className="flex flex-wrap gap-2 pt-2">
                                    <ActionButton type="submit" disabled={form.processing} icon={<ZoloIcon name="check" />}>
                                        {editing ? 'Update Promotion' : 'Save Promotion'}
                                    </ActionButton>
                                    {editing ? (
                                        <Button type="button" variant="outline" size="sm" onClick={resetForm}>
                                            Cancel
                                        </Button>
                                    ) : null}
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                ) : null}

                <Card className="border-border/60 shadow-2xs lg:col-span-7">
                    <CardHeader className="border-b border-border/60 pb-4">
                        <CardTitle className="text-base font-semibold">Promotions ({promotions.length})</CardTitle>
                    </CardHeader>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Title</TableHead>
                                    <TableHead>Rule</TableHead>
                                    <TableHead>Window</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead className="text-right">Actions</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {promotions.length === 0 ? (
                                    <TableRow>
                                        <TableCell colSpan={5} className="h-24 text-center text-muted-foreground">
                                            No promotions configured yet.
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    promotions.map((row) => (
                                        <TableRow key={row.id}>
                                            <TableCell className="font-medium">
                                                <div>{row.title}</div>
                                                {row.promotion_code ? (
                                                    <div className="font-mono text-xs text-muted-foreground">
                                                        Code: {row.promotion_code}
                                                    </div>
                                                ) : null}
                                            </TableCell>
                                            <TableCell className="text-xs text-muted-foreground">
                                                {row.type === 1
                                                    ? `${row.discount || '0'} off ${menuLabel(row.food_menu_id)}`
                                                    : `Buy ${row.qty ?? 1} ${menuLabel(row.food_menu_id)} \u2192 Get ${row.get_qty ?? 1} ${menuLabel(row.get_food_menu_id)}`}
                                            </TableCell>
                                            <TableCell className="text-xs font-mono">
                                                {row.start_date} to {row.end_date}
                                            </TableCell>
                                            <TableCell>
                                                <Badge variant={row.status === 1 ? 'default' : 'secondary'}>
                                                    {row.status === 1 ? 'Active' : 'Inactive'}
                                                </Badge>
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <div className="inline-flex items-center justify-end gap-1.5">
                                                    {canEdit ? (
                                                        <>
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                                size="sm"
                                                                onClick={() => router.post(`/promotions/${row.id}/toggle`)}
                                                            >
                                                                {row.status === 1 ? 'Pause' : 'Activate'}
                                                            </Button>
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                                size="sm"
                                                                onClick={() => startEdit(row)}
                                                            >
                                                                Edit
                                                            </Button>
                                                        </>
                                                    ) : null}
                                                    {canDelete ? (
                                                        <ConfirmDangerDialog
                                                            triggerLabel="Archive"
                                                            title={`Archive "${row.title}"?`}
                                                            description="Archived promotions will no longer apply at checkout."
                                                            confirmLabel="Archive Promotion"
                                                            onConfirm={() => router.delete(`/promotions/${row.id}`)}
                                                        />
                                                    ) : null}
                                                </div>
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
