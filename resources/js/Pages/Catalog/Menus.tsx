import { Head, Link, router, useForm } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { MerchantShell } from '@/components/patterns/MerchantShell';
import {
    ConfirmDangerDialog,
    DataListPage,
    FormField,
    StatusBadge,
} from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { Button } from '@/components/ui/button';
import { ActionButton, ButtonGroup } from '@/components/ui/button-group';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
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
import { Textarea } from '@/components/ui/textarea';

interface MenuRow {
    id: number;
    code: string;
    name: string;
    alternative_name?: string | null;
    category_id: number;
    category_name?: string | null;
    sale_price: string | number;
    sale_price_take_away?: string | number | null;
    sale_price_delivery?: string | number | null;
    product_type?: number | null;
    veg_item?: string | null;
    beverage_item?: string | null;
    bar_item?: string | null;
    description?: string | null;
    loyalty_point?: string | number | null;
}

interface OptionItem {
    id: string;
    name: string;
}

type RecipeLine = {
    ingredient_id: string;
    ingredient_name?: string;
    consumption: string;
};

interface ModifierItem {
    id: number;
    name: string;
    price: string;
}

export default function CatalogMenus({
    currency,
    categories,
    menus,
    recipesByMenu,
    modifiersByMenu,
    ingredientOptions,
    modifierOptions,
    canAdd,
    canEdit,
    canDelete,
    canUpload,
}: {
    currency: string;
    categories: OptionItem[];
    menus: MenuRow[];
    recipesByMenu: Record<number, RecipeLine[]>;
    modifiersByMenu: Record<number, number[]>;
    ingredientOptions: OptionItem[];
    modifierOptions: ModifierItem[];
    canAdd: boolean;
    canEdit: boolean;
    canDelete: boolean;
    canUpload: boolean;
}) {
    const [search, setSearch] = useState('');
    const [editingMenu, setEditingMenu] = useState<MenuRow | null>(null);
    const [menuDialogOpen, setMenuDialogOpen] = useState(false);
    const [recipeMenu, setRecipeMenu] = useState<MenuRow | null>(null);
    const [recipeLines, setRecipeLines] = useState<RecipeLine[]>([]);
    const [modifierMenu, setModifierMenu] = useState<MenuRow | null>(null);
    const [selectedModIds, setSelectedModIds] = useState<number[]>([]);
    const [barcodeMenu, setBarcodeMenu] = useState<MenuRow | null>(null);
    const [importOpen, setImportOpen] = useState(false);

    const form = useForm({
        code: '',
        name: '',
        alternative_name: '',
        category_id: categories[0]?.id ?? '',
        sale_price: '0.00',
        sale_price_take_away: '',
        sale_price_delivery: '',
        product_type: '1',
        veg_item: 'Veg No',
        beverage_item: 'Beverage No',
        bar_item: 'Bar No',
        loyalty_point: '0',
        description: '',
    });

    const importForm = useForm<{ file: File | null }>({ file: null });

    const filtered = useMemo(() => {
        const q = search.trim().toLowerCase();
        if (!q) return menus;
        return menus.filter(
            (m) =>
                m.code.toLowerCase().includes(q) ||
                m.name.toLowerCase().includes(q) ||
                (m.category_name ?? '').toLowerCase().includes(q),
        );
    }, [menus, search]);

    const openCreate = () => {
        setEditingMenu(null);
        form.setData({
            code: '',
            name: '',
            alternative_name: '',
            category_id: categories[0]?.id ?? '',
            sale_price: '0.00',
            sale_price_take_away: '',
            sale_price_delivery: '',
            product_type: '1',
            veg_item: 'Veg No',
            beverage_item: 'Beverage No',
            bar_item: 'Bar No',
            loyalty_point: '0',
            description: '',
        });
        setMenuDialogOpen(true);
    };

    const openEdit = (menu: MenuRow) => {
        setEditingMenu(menu);
        form.setData({
            code: menu.code ?? '',
            name: menu.name ?? '',
            alternative_name: menu.alternative_name ?? '',
            category_id: String(menu.category_id ?? categories[0]?.id ?? ''),
            sale_price: String(Number(menu.sale_price ?? 0).toFixed(2)),
            sale_price_take_away: menu.sale_price_take_away !== null && menu.sale_price_take_away !== undefined
                ? String(Number(menu.sale_price_take_away).toFixed(2))
                : '',
            sale_price_delivery: menu.sale_price_delivery !== null && menu.sale_price_delivery !== undefined
                ? String(Number(menu.sale_price_delivery).toFixed(2))
                : '',
            product_type: String(menu.product_type ?? 1),
            veg_item: menu.veg_item ?? 'Veg No',
            beverage_item: menu.beverage_item ?? 'Beverage No',
            bar_item: menu.bar_item ?? 'Bar No',
            loyalty_point: String(menu.loyalty_point ?? 0),
            description: menu.description ?? '',
        });
        setMenuDialogOpen(true);
    };

    const submitMenu = (e: React.FormEvent) => {
        e.preventDefault();
        if (editingMenu) {
            form.put(`/catalog/menus/${editingMenu.id}`, {
                onSuccess: () => setMenuDialogOpen(false),
            });
        } else {
            form.post('/catalog/menus', {
                onSuccess: () => setMenuDialogOpen(false),
            });
        }
    };

    const openRecipe = (menu: MenuRow) => {
        setRecipeMenu(menu);
        const existing = recipesByMenu[menu.id] ?? [];
        setRecipeLines(
            existing.length > 0
                ? existing.map((r) => ({ ingredient_id: r.ingredient_id, consumption: r.consumption }))
                : [{ ingredient_id: ingredientOptions[0]?.id ?? '', consumption: '1' }],
        );
    };

    const saveRecipe = (e: React.FormEvent) => {
        e.preventDefault();
        if (!recipeMenu) return;
        router.put(`/catalog/menus/${recipeMenu.id}/recipe`, {
            ingredients: recipeLines.filter((l) => l.ingredient_id && Number(l.consumption) > 0),
        }, {
            onSuccess: () => setRecipeMenu(null),
        });
    };

    const openModifiers = (menu: MenuRow) => {
        setModifierMenu(menu);
        setSelectedModIds(modifiersByMenu[menu.id] ?? []);
    };

    const saveModifiers = (e: React.FormEvent) => {
        e.preventDefault();
        if (!modifierMenu) return;
        router.post(`/catalog/menus/${modifierMenu.id}/modifiers`, {
            modifier_ids: selectedModIds,
        }, {
            onSuccess: () => setModifierMenu(null),
        });
    };

    return (
        <MerchantShell header="Menu & Catalog">
            <Head title="Food Menus" />
            <DataListPage
                title="Food Menus"
                subtitle="Categories, multi-channel pricing, recipes, modifiers, barcodes, and bulk import"
                cardTitle={`Menu Catalog (${menus.length})`}
                searchValue={search}
                onSearchChange={setSearch}
                searchPlaceholder="Search menu code or name..."
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <ButtonGroup ariaLabel="Catalog Sections">
                            <Button variant="outline" size="sm" asChild>
                                <Link href="/catalog/categories">Categories</Link>
                            </Button>
                            <Button variant="outline" size="sm" asChild>
                                <Link href="/catalog/ingredients">Ingredients</Link>
                            </Button>
                            <Button variant="outline" size="sm" asChild>
                                <Link href="/catalog/units">Units</Link>
                            </Button>
                            <Button variant="outline" size="sm" asChild>
                                <Link href="/catalog/modifiers">Modifiers</Link>
                            </Button>
                            <Button variant="outline" size="sm" asChild>
                                <Link href="/catalog/pre-made-foods">Pre-Made Foods</Link>
                            </Button>
                            <Button variant="secondary" size="sm" asChild>
                                <Link href="/promotions">Promotions</Link>
                            </Button>
                        </ButtonGroup>

                        {canUpload ? (
                            <Button variant="outline" size="sm" type="button" onClick={() => setImportOpen(true)}>
                                <ZoloIcon name="spreadsheet" />
                                Import
                            </Button>
                        ) : null}

                        {canAdd ? (
                            <ActionButton type="button" onClick={openCreate} icon={<ZoloIcon name="add" />}>
                                Add Food Menu
                            </ActionButton>
                        ) : null}
                    </div>
                }
            >
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Code</TableHead>
                            <TableHead>Name</TableHead>
                            <TableHead>Category</TableHead>
                            <TableHead>Type / Tags</TableHead>
                            <TableHead className="text-right">Dine-In</TableHead>
                            <TableHead className="text-right">Takeaway</TableHead>
                            <TableHead className="text-right">Delivery</TableHead>
                            <TableHead className="text-right">Actions</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {filtered.length === 0 ? (
                            <TableRow>
                                <TableCell colSpan={8} className="py-8 text-center text-muted-foreground">
                                    No menus found.
                                </TableCell>
                            </TableRow>
                        ) : (
                            filtered.map((menu) => (
                                <TableRow key={menu.id}>
                                    <TableCell className="font-mono text-xs font-semibold">{menu.code}</TableCell>
                                    <TableCell>
                                        <div className="font-medium">{menu.name}</div>
                                        {menu.alternative_name ? (
                                            <div className="text-xs text-muted-foreground">{menu.alternative_name}</div>
                                        ) : null}
                                    </TableCell>
                                    <TableCell>{menu.category_name ?? '—'}</TableCell>
                                    <TableCell>
                                        <div className="flex flex-wrap gap-1">
                                            {Number(menu.product_type ?? 1) === 2 ? (
                                                <StatusBadge tone="warning">COMBO</StatusBadge>
                                            ) : Number(menu.product_type ?? 1) === 3 ? (
                                                <StatusBadge tone="info">PRE-MADE</StatusBadge>
                                            ) : (
                                                <StatusBadge tone="neutral">REGULAR</StatusBadge>
                                            )}
                                            {menu.veg_item === 'Veg Yes' ? <StatusBadge tone="live">VEG</StatusBadge> : null}
                                            {menu.beverage_item === 'Beverage Yes' ? <StatusBadge tone="info">BEV</StatusBadge> : null}
                                        </div>
                                    </TableCell>
                                    <TableCell className="text-right font-mono font-semibold">
                                        {currency}
                                        {Number(menu.sale_price ?? 0).toFixed(2)}
                                    </TableCell>
                                    <TableCell className="text-right font-mono text-xs text-muted-foreground">
                                        {currency}
                                        {Number(menu.sale_price_take_away ?? menu.sale_price ?? 0).toFixed(2)}
                                    </TableCell>
                                    <TableCell className="text-right font-mono text-xs text-muted-foreground">
                                        {currency}
                                        {Number(menu.sale_price_delivery ?? menu.sale_price ?? 0).toFixed(2)}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <div className="flex flex-wrap justify-end gap-1">
                                            <Button variant="ghost" size="xs" type="button" onClick={() => setBarcodeMenu(menu)}>
                                                Barcode
                                            </Button>
                                            {canEdit ? (
                                                <>
                                                    <Button variant="ghost" size="xs" type="button" onClick={() => openRecipe(menu)}>
                                                        Recipe ({recipesByMenu[menu.id]?.length ?? 0})
                                                    </Button>
                                                    <Button variant="ghost" size="xs" type="button" onClick={() => openModifiers(menu)}>
                                                        Mods ({modifiersByMenu[menu.id]?.length ?? 0})
                                                    </Button>
                                                    <Button variant="outline" size="xs" type="button" onClick={() => openEdit(menu)}>
                                                        <ZoloIcon name="pencil" />
                                                        Edit
                                                    </Button>
                                                </>
                                            ) : null}
                                            {canDelete ? (
                                                <ConfirmDangerDialog
                                                    triggerLabel="Archive"
                                                    title={`Archive ${menu.name}?`}
                                                    description="Archived items stay intact in past sale invoices and reports."
                                                    confirmLabel="Archive"
                                                    onConfirm={() => router.delete(`/catalog/menus/${menu.id}`)}
                                                />
                                            ) : null}
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ))
                        )}
                    </TableBody>
                </Table>
            </DataListPage>

            <Dialog open={menuDialogOpen} onOpenChange={setMenuDialogOpen}>
                <DialogContent className="max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>{editingMenu ? `Edit ${editingMenu.name}` : 'Add Food Menu'}</DialogTitle>
                    </DialogHeader>
                    <form onSubmit={submitMenu} className="space-y-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField id="code" label="Item Code" required error={form.errors.code}>
                                <Input id="code" name="code" required value={form.data.code} onChange={(e) => form.setData('code', e.target.value)} />
                            </FormField>
                            <FormField id="name" label="Item Name" required error={form.errors.name}>
                                <Input id="name" name="name" required value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                            </FormField>
                            <FormField id="alternative_name" label="Alternative / Secondary Name" error={form.errors.alternative_name}>
                                <Input id="alternative_name" value={form.data.alternative_name} onChange={(e) => form.setData('alternative_name', e.target.value)} />
                            </FormField>
                            <FormField id="category_id" label="Category" required error={form.errors.category_id}>
                                <NativeSelect id="category_id" value={form.data.category_id} onChange={(e) => form.setData('category_id', e.target.value)} required>
                                    {categories.map((c) => (
                                        <option key={c.id} value={c.id}>
                                            {c.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </FormField>
                            <FormField id="sale_price" label="Dine-In Price" required error={form.errors.sale_price}>
                                <Input id="sale_price" type="number" step="0.01" min="0" required value={form.data.sale_price} onChange={(e) => form.setData('sale_price', e.target.value)} />
                            </FormField>
                            <FormField id="sale_price_take_away" label="Takeaway Price" error={form.errors.sale_price_take_away}>
                                <Input id="sale_price_take_away" type="number" step="0.01" min="0" placeholder="Defaults to Dine-In" value={form.data.sale_price_take_away} onChange={(e) => form.setData('sale_price_take_away', e.target.value)} />
                            </FormField>
                            <FormField id="sale_price_delivery" label="Delivery Price" error={form.errors.sale_price_delivery}>
                                <Input id="sale_price_delivery" type="number" step="0.01" min="0" placeholder="Defaults to Dine-In" value={form.data.sale_price_delivery} onChange={(e) => form.setData('sale_price_delivery', e.target.value)} />
                            </FormField>
                            <FormField id="loyalty_point" label="Loyalty Points" error={form.errors.loyalty_point}>
                                <Input id="loyalty_point" type="number" step="0.01" min="0" value={form.data.loyalty_point} onChange={(e) => form.setData('loyalty_point', e.target.value)} />
                            </FormField>
                            <FormField id="product_type" label="Product Type">
                                <NativeSelect id="product_type" value={form.data.product_type} onChange={(e) => form.setData('product_type', e.target.value)}>
                                    <option value="1">Regular</option>
                                    <option value="2">Combo</option>
                                    <option value="3">Pre-Made</option>
                                </NativeSelect>
                            </FormField>
                            <FormField id="veg_item" label="Vegetarian">
                                <NativeSelect id="veg_item" value={form.data.veg_item} onChange={(e) => form.setData('veg_item', e.target.value)}>
                                    <option value="Veg No">No</option>
                                    <option value="Veg Yes">Yes</option>
                                </NativeSelect>
                            </FormField>
                            <FormField id="beverage_item" label="Beverage">
                                <NativeSelect id="beverage_item" value={form.data.beverage_item} onChange={(e) => form.setData('beverage_item', e.target.value)}>
                                    <option value="Beverage No">No</option>
                                    <option value="Beverage Yes">Yes</option>
                                </NativeSelect>
                            </FormField>
                            <FormField id="bar_item" label="Bar Item">
                                <NativeSelect id="bar_item" value={form.data.bar_item} onChange={(e) => form.setData('bar_item', e.target.value)}>
                                    <option value="Bar No">No</option>
                                    <option value="Bar Yes">Yes</option>
                                </NativeSelect>
                            </FormField>
                        </div>

                        <FormField id="description" label="Description" error={form.errors.description}>
                            <Textarea id="description" value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
                        </FormField>

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setMenuDialogOpen(false)}>
                                Cancel
                            </Button>
                            <ActionButton type="submit" disabled={form.processing} icon={<ZoloIcon name="check" />}>
                                Save Menu Item
                            </ActionButton>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={recipeMenu !== null} onOpenChange={(o) => !o && setRecipeMenu(null)}>
                <DialogContent className="max-w-lg">
                    <DialogHeader>
                        <DialogTitle>Recipe Consumption — {recipeMenu?.name}</DialogTitle>
                    </DialogHeader>
                    <form onSubmit={saveRecipe} className="space-y-3">
                        {recipeLines.map((line, idx) => (
                            <div key={idx} className="grid grid-cols-12 items-end gap-2">
                                <div className="col-span-7">
                                    <Label htmlFor={`rec-ing-${idx}`}>Ingredient</Label>
                                    <NativeSelect
                                        id={`rec-ing-${idx}`}
                                        value={line.ingredient_id}
                                        onChange={(e) => setRecipeLines((prev) => prev.map((r, i) => (i === idx ? { ...r, ingredient_id: e.target.value } : r)))}
                                    >
                                        {ingredientOptions.map((opt) => (
                                            <option key={opt.id} value={opt.id}>
                                                {opt.name}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </div>
                                <div className="col-span-3">
                                    <Label htmlFor={`rec-qty-${idx}`}>Qty</Label>
                                    <Input
                                        id={`rec-qty-${idx}`}
                                        type="number"
                                        step="0.001"
                                        min="0.001"
                                        value={line.consumption}
                                        onChange={(e) => setRecipeLines((prev) => prev.map((r, i) => (i === idx ? { ...r, consumption: e.target.value } : r)))}
                                    />
                                </div>
                                <div className="col-span-2">
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon-sm"
                                        aria-label="Remove ingredient"
                                        onClick={() => setRecipeLines((prev) => prev.filter((_, i) => i !== idx))}
                                    >
                                        <ZoloIcon name="trash" />
                                    </Button>
                                </div>
                            </div>
                        ))}
                        <Button
                            type="button"
                            variant="outline"
                            size="xs"
                            onClick={() => setRecipeLines((prev) => [...prev, { ingredient_id: ingredientOptions[0]?.id ?? '', consumption: '1' }])}
                        >
                            <ZoloIcon name="add" />
                            Add Recipe Line
                        </Button>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setRecipeMenu(null)}>
                                Cancel
                            </Button>
                            <ActionButton type="submit" icon={<ZoloIcon name="check" />}>
                                Save Recipe
                            </ActionButton>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={modifierMenu !== null} onOpenChange={(o) => !o && setModifierMenu(null)}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>Assign Modifiers — {modifierMenu?.name}</DialogTitle>
                    </DialogHeader>
                    <form onSubmit={saveModifiers} className="space-y-4">
                        <div className="max-h-64 space-y-2 overflow-y-auto">
                            {modifierOptions.map((mod) => {
                                const checked = selectedModIds.includes(mod.id);
                                return (
                                    <label key={mod.id} className="flex items-center justify-between rounded-md border border-border/60 px-3 py-2 text-sm">
                                        <span className="flex items-center gap-2">
                                            <Checkbox
                                                checked={checked}
                                                onCheckedChange={(v) =>
                                                    setSelectedModIds((prev) =>
                                                        v ? [...prev, mod.id] : prev.filter((id) => id !== mod.id),
                                                    )
                                                }
                                            />
                                            <span>{mod.name}</span>
                                        </span>
                                        <span className="font-mono text-xs text-muted-foreground">
                                            +{currency}
                                            {Number(mod.price).toFixed(2)}
                                        </span>
                                    </label>
                                );
                            })}
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setModifierMenu(null)}>
                                Cancel
                            </Button>
                            <ActionButton type="submit" icon={<ZoloIcon name="check" />}>
                                Save Modifiers
                            </ActionButton>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={barcodeMenu !== null} onOpenChange={(o) => !o && setBarcodeMenu(null)}>
                <DialogContent className="max-w-sm">
                    <DialogHeader>
                        <DialogTitle>Barcode Label — {barcodeMenu?.name}</DialogTitle>
                    </DialogHeader>
                    <div className="rounded-md border border-border p-4 text-center">
                        <div className="text-sm font-semibold">{barcodeMenu?.name}</div>
                        <div className="mt-1 font-mono text-lg tracking-widest">{barcodeMenu?.code}</div>
                        <div className="mt-1 font-mono text-sm text-muted-foreground">
                            {currency}
                            {Number(barcodeMenu?.sale_price ?? 0).toFixed(2)}
                        </div>
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => window.print()}>
                            <ZoloIcon name="printer" />
                            Print Label
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={importOpen} onOpenChange={setImportOpen}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>Import Food Menus (CSV / XLSX)</DialogTitle>
                    </DialogHeader>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            importForm.post('/catalog/menus/import', {
                                forceFormData: true,
                                onSuccess: () => setImportOpen(false),
                            });
                        }}
                        className="space-y-4"
                    >
                        <FormField id="menu-import-file" label="Spreadsheet (.csv or .xlsx)" required>
                            <Input
                                id="menu-import-file"
                                type="file"
                                accept=".csv,.xlsx"
                                required
                                onChange={(e) => importForm.setData('file', e.target.files?.[0] ?? null)}
                            />
                        </FormField>
                        <p className="text-xs text-muted-foreground">Columns: Code, Name, Sale Price, Category Name</p>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setImportOpen(false)}>
                                Cancel
                            </Button>
                            <ActionButton type="submit" disabled={importForm.processing} icon={<ZoloIcon name="check" />}>
                                Upload &amp; Import
                            </ActionButton>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </MerchantShell>
    );
}
