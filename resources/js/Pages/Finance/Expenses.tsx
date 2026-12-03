import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { MerchantShell } from '@/components/patterns/MerchantShell';
import { ConfirmDangerDialog, FormField, PageHeader } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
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

interface ExpenseRow {
    id: number;
    date: string;
    category_id: number;
    payment_id: number;
    amount: string | number;
    note?: string | null;
    category_name?: string | null;
    payment_name?: string | null;
}

interface ExpenseCategoryRow {
    id: number;
    name: string;
    description?: string | null;
}

interface SelectOption {
    id: string;
    name: string;
}

export default function FinanceExpenses({
    currency,
    expenses,
    categories,
    categoryOptions,
    paymentOptions,
    canAdd,
    canEdit,
    canDelete,
}: {
    currency: string;
    expenses: ExpenseRow[];
    categories: ExpenseCategoryRow[];
    categoryOptions: SelectOption[];
    paymentOptions: SelectOption[];
    canAdd: boolean;
    canEdit: boolean;
    canDelete: boolean;
}) {
    const today = new Date().toISOString().slice(0, 10);
    const [editingExpense, setEditingExpense] = useState<ExpenseRow | null>(null);
    const [editingCat, setEditingCat] = useState<ExpenseCategoryRow | null>(null);

    const expForm = useForm({
        date: today,
        category_id: categoryOptions[0]?.id ?? '',
        payment_id: paymentOptions[0]?.id ?? '',
        amount: '',
        note: '',
    });

    const catForm = useForm({
        name: '',
        description: '',
    });

    const resetExp = () => {
        setEditingExpense(null);
        expForm.setData({
            date: today,
            category_id: categoryOptions[0]?.id ?? '',
            payment_id: paymentOptions[0]?.id ?? '',
            amount: '',
            note: '',
        });
    };

    const resetCat = () => {
        setEditingCat(null);
        catForm.setData({ name: '', description: '' });
    };

    return (
        <MerchantShell header="Expenses">
            <Head title="Expenses" />
            <PageHeader
                title="Expenses"
                subtitle="Record outlet operating expenses and manage expense categories"
            />

            <Tabs defaultValue="expenses" className="space-y-4">
                <TabsList>
                    <TabsTrigger value="expenses">Expenses ({expenses.length})</TabsTrigger>
                    <TabsTrigger value="categories">Categories ({categories.length})</TabsTrigger>
                </TabsList>

                <TabsContent value="expenses">
                    <div className="grid gap-6 lg:grid-cols-12">
                        {canAdd || (editingExpense && canEdit) ? (
                            <Card className="border-border/60 shadow-2xs lg:col-span-4">
                                <CardHeader className="border-b border-border/60 pb-4">
                                    <CardTitle className="text-base font-semibold">
                                        {editingExpense ? `Edit Expense #${editingExpense.id}` : 'Record Expense'}
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="pt-5">
                                    <form
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            if (editingExpense) {
                                                expForm.put(`/expenses/${editingExpense.id}`, { onSuccess: resetExp });
                                            } else {
                                                expForm.post('/expenses', { onSuccess: resetExp });
                                            }
                                        }}
                                        className="space-y-4"
                                    >
                                        {editingExpense ? (
                                            <FormField id="exp_date" label="Date" error={expForm.errors.date}>
                                                <Input
                                                    id="exp_date"
                                                    type="date"
                                                    value={expForm.data.date}
                                                    onChange={(e) => expForm.setData('date', e.target.value)}
                                                />
                                            </FormField>
                                        ) : null}
                                        <FormField id="exp_cat" label="Category" required error={expForm.errors.category_id}>
                                            <NativeSelect
                                                id="exp_cat"
                                                value={expForm.data.category_id}
                                                onChange={(e) => expForm.setData('category_id', e.target.value)}
                                            >
                                                {categoryOptions.map((c) => (
                                                    <option key={c.id} value={c.id}>
                                                        {c.name}
                                                    </option>
                                                ))}
                                            </NativeSelect>
                                        </FormField>
                                        <FormField id="exp_pay" label="Payment Method" required error={expForm.errors.payment_id}>
                                            <NativeSelect
                                                id="exp_pay"
                                                value={expForm.data.payment_id}
                                                onChange={(e) => expForm.setData('payment_id', e.target.value)}
                                            >
                                                {paymentOptions.map((p) => (
                                                    <option key={p.id} value={p.id}>
                                                        {p.name}
                                                    </option>
                                                ))}
                                            </NativeSelect>
                                        </FormField>
                                        <FormField id="exp_amount" label="Amount" required error={expForm.errors.amount}>
                                            <Input
                                                id="exp_amount"
                                                type="number"
                                                step="0.01"
                                                min="0.01"
                                                required
                                                value={expForm.data.amount}
                                                onChange={(e) => expForm.setData('amount', e.target.value)}
                                            />
                                        </FormField>
                                        <FormField id="exp_note" label="Note" error={expForm.errors.note}>
                                            <Input
                                                id="exp_note"
                                                maxLength={200}
                                                value={expForm.data.note}
                                                onChange={(e) => expForm.setData('note', e.target.value)}
                                            />
                                        </FormField>
                                        <div className="flex flex-wrap gap-2">
                                            <ActionButton type="submit" disabled={expForm.processing} icon={<ZoloIcon name="check" />}>
                                                {editingExpense ? 'Update Expense' : 'Save Expense'}
                                            </ActionButton>
                                            {editingExpense ? (
                                                <Button type="button" variant="outline" size="sm" onClick={resetExp}>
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
                                <CardTitle className="text-base font-semibold">Expense Ledger</CardTitle>
                            </CardHeader>
                            <CardContent className="p-0">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Date</TableHead>
                                            <TableHead>Category</TableHead>
                                            <TableHead>Method</TableHead>
                                            <TableHead className="text-right">Amount</TableHead>
                                            <TableHead>Note</TableHead>
                                            <TableHead className="text-right">Actions</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {expenses.length === 0 ? (
                                            <TableRow>
                                                <TableCell colSpan={6} className="h-24 text-center text-muted-foreground">
                                                    No expenses logged yet.
                                                </TableCell>
                                            </TableRow>
                                        ) : (
                                            expenses.map((row) => (
                                                <TableRow key={row.id}>
                                                    <TableCell className="font-mono text-xs">{row.date}</TableCell>
                                                    <TableCell className="font-medium">{row.category_name || '—'}</TableCell>
                                                    <TableCell className="text-xs text-muted-foreground">{row.payment_name || '—'}</TableCell>
                                                    <TableCell className="text-right font-mono tabular-nums font-semibold">
                                                        {currency} {Number(row.amount ?? 0).toFixed(2)}
                                                    </TableCell>
                                                    <TableCell className="text-muted-foreground">{row.note || '—'}</TableCell>
                                                    <TableCell className="text-right">
                                                        <div className="inline-flex items-center justify-end gap-1.5">
                                                            {canEdit ? (
                                                                <Button
                                                                    type="button"
                                                                    variant="outline"
                                                                    size="sm"
                                                                    onClick={() => {
                                                                        setEditingExpense(row);
                                                                        expForm.setData({
                                                                            date: row.date,
                                                                            category_id: String(row.category_id),
                                                                            payment_id: String(row.payment_id),
                                                                            amount: String(row.amount),
                                                                            note: row.note ?? '',
                                                                        });
                                                                    }}
                                                                >
                                                                    Edit
                                                                </Button>
                                                            ) : null}
                                                            {canDelete ? (
                                                                <ConfirmDangerDialog
                                                                    triggerLabel="Archive"
                                                                    title={`Archive expense #${row.id}?`}
                                                                    description="Archived expenses are excluded from active totals while retaining audit history."
                                                                    confirmLabel="Archive Expense"
                                                                    onConfirm={() => router.delete(`/expenses/${row.id}`)}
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
                </TabsContent>

                <TabsContent value="categories">
                    <div className="grid gap-6 lg:grid-cols-12">
                        {canAdd || (editingCat && canEdit) ? (
                            <Card className="border-border/60 shadow-2xs lg:col-span-4">
                                <CardHeader className="border-b border-border/60 pb-4">
                                    <CardTitle className="text-base font-semibold">
                                        {editingCat ? `Edit ${editingCat.name}` : 'Add Expense Category'}
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="pt-5">
                                    <form
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            if (editingCat) {
                                                catForm.put(`/expenses/categories/${editingCat.id}`, { onSuccess: resetCat });
                                            } else {
                                                catForm.post('/expenses/categories', { onSuccess: resetCat });
                                            }
                                        }}
                                        className="space-y-4"
                                    >
                                        <FormField id="ec_name" label="Category Name" required error={catForm.errors.name}>
                                            <Input
                                                id="ec_name"
                                                required
                                                maxLength={50}
                                                value={catForm.data.name}
                                                onChange={(e) => catForm.setData('name', e.target.value)}
                                            />
                                        </FormField>
                                        <FormField id="ec_desc" label="Description" error={catForm.errors.description}>
                                            <Input
                                                id="ec_desc"
                                                maxLength={50}
                                                value={catForm.data.description}
                                                onChange={(e) => catForm.setData('description', e.target.value)}
                                            />
                                        </FormField>
                                        <div className="flex flex-wrap gap-2">
                                            <ActionButton type="submit" disabled={catForm.processing} icon={<ZoloIcon name="check" />}>
                                                {editingCat ? 'Update Category' : 'Save Category'}
                                            </ActionButton>
                                            {editingCat ? (
                                                <Button type="button" variant="outline" size="sm" onClick={resetCat}>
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
                                <CardTitle className="text-base font-semibold">Expense Categories</CardTitle>
                            </CardHeader>
                            <CardContent className="p-0">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Name</TableHead>
                                            <TableHead>Description</TableHead>
                                            <TableHead className="text-right">Actions</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {categories.map((cat) => (
                                            <TableRow key={cat.id}>
                                                <TableCell className="font-medium">{cat.name}</TableCell>
                                                <TableCell className="text-muted-foreground">{cat.description || '—'}</TableCell>
                                                <TableCell className="text-right">
                                                    <div className="inline-flex items-center justify-end gap-1.5">
                                                        {canEdit ? (
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                                size="sm"
                                                                onClick={() => {
                                                                    setEditingCat(cat);
                                                                    catForm.setData({
                                                                        name: cat.name,
                                                                        description: cat.description ?? '',
                                                                    });
                                                                }}
                                                            >
                                                                Edit
                                                            </Button>
                                                        ) : null}
                                                        {canDelete ? (
                                                            <ConfirmDangerDialog
                                                                triggerLabel="Archive"
                                                                title={`Archive "${cat.name}"?`}
                                                                description="Past expenses retain their category reference."
                                                                confirmLabel="Archive Category"
                                                                onConfirm={() => router.delete(`/expenses/categories/${cat.id}`)}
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
            </Tabs>
        </MerchantShell>
    );
}
