import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { FormField, PageHeader } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { ActionButton } from '@/components/ui/button-group';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

interface PublicMenu {
    id: number;
    code: string;
    name: string;
    category_id?: number;
    sale_price: number | string;
    description?: string | null;
}

interface PublicCategory {
    id: number;
    category_name: string;
}

export default function PublicOnlineOrder({
    siteName = 'Online Order — Zolo POS Pro',
    currency = '$',
    menus = [],
    categories = [],
    token = '',
}: {
    siteName?: string;
    currency?: string;
    menus?: PublicMenu[];
    categories?: PublicCategory[];
    token?: string;
}) {
    const [selectedCat, setSelectedCat] = useState<string>('all');
    const [search, setSearch] = useState('');
    const [cart, setCart] = useState<Record<number, number>>({});
    const [orderMsg, setOrderMsg] = useState<{ kind: 'default' | 'destructive'; text: string } | null>(null);
    const [busy, setBusy] = useState(false);

    const visibleMenus = useMemo(() => {
        const needle = search.trim().toLowerCase();
        return menus.filter((m) => {
            if (selectedCat !== 'all' && String(m.category_id ?? '') !== selectedCat) return false;
            if (!needle) return true;
            return m.name.toLowerCase().includes(needle) || (m.code ?? '').toLowerCase().includes(needle);
        });
    }, [menus, selectedCat, search]);

    const cartEntries = useMemo(() => {
        return Object.entries(cart)
            .filter(([, qty]) => qty > 0)
            .map(([id, qty]) => {
                const menu = menus.find((m) => m.id === Number(id));
                return menu ? { menu, qty } : null;
            })
            .filter((x): x is { menu: PublicMenu; qty: number } => x !== null);
    }, [cart, menus]);

    const cartTotal = useMemo(
        () => cartEntries.reduce((sum, entry) => sum + Number(entry.menu.sale_price ?? 0) * entry.qty, 0),
        [cartEntries],
    );

    const updateQty = (menuId: number, delta: number) => {
        setCart((prev) => {
            const next = Math.max(0, (prev[menuId] ?? 0) + delta);
            return { ...prev, [menuId]: next };
        });
    };

    const submitSelfOrder = async () => {
        if (!token || cartEntries.length === 0) return;
        setBusy(true);
        setOrderMsg(null);
        try {
            const res = await fetch(`/api/v1/public/self-order/${encodeURIComponent(token)}`, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Idempotency-Key': crypto.randomUUID(),
                },
                body: JSON.stringify({
                    items: cartEntries.map((c) => ({ food_menu_id: c.menu.id, qty: c.qty })),
                }),
            });
            const data = (await res.json().catch(() => ({}))) as { message?: string; data?: { sale_no?: string } };
            if (!res.ok) throw new Error(data.message ?? 'Order could not be placed.');
            setCart({});
            setOrderMsg({
                kind: 'default',
                text: `Order submitted successfully (#${data.data?.sale_no ?? 'confirmed'}).`,
            });
        } catch (err) {
            setOrderMsg({ kind: 'destructive', text: err instanceof Error ? err.message : 'Unable to submit order.' });
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className="min-h-screen bg-background p-4 md:p-6">
            <Head title={siteName} />
            <div className="mx-auto max-w-6xl space-y-6">
                <PageHeader title={siteName} subtitle="Public online menu and ordering storefront" />

                {orderMsg ? (
                    <Alert variant={orderMsg.kind}>
                        <AlertDescription>{orderMsg.text}</AlertDescription>
                    </Alert>
                ) : null}

                {menus.length === 0 ? (
                    <Alert id="online-order-menu">
                        <AlertDescription>
                            No published menu items are available for online ordering right now.
                        </AlertDescription>
                    </Alert>
                ) : (
                    <div className="grid gap-6 lg:grid-cols-12">
                        <div className="space-y-4 lg:col-span-8">
                            <div className="flex flex-wrap items-center gap-2">
                                <div className="w-full max-w-xs">
                                    <FormField id="pub_search" label="Search Menu">
                                        <Input
                                            id="pub_search"
                                            type="search"
                                            placeholder="Search dishes..."
                                            value={search}
                                            onChange={(e) => setSearch(e.target.value)}
                                        />
                                    </FormField>
                                </div>
                                <div className="flex flex-wrap gap-1.5 pt-4">
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant={selectedCat === 'all' ? 'default' : 'outline'}
                                        onClick={() => setSelectedCat('all')}
                                    >
                                        All
                                    </Button>
                                    {categories.map((cat) => (
                                        <Button
                                            key={cat.id}
                                            type="button"
                                            size="sm"
                                            variant={selectedCat === String(cat.id) ? 'default' : 'outline'}
                                            onClick={() => setSelectedCat(String(cat.id))}
                                        >
                                            {cat.category_name}
                                        </Button>
                                    ))}
                                </div>
                            </div>

                            <div id="online-order-menu" className="grid gap-4 sm:grid-cols-2">
                                {visibleMenus.map((menu) => (
                                    <Card key={menu.id} className="border-border/60 shadow-2xs">
                                        <CardHeader className="pb-2">
                                            <div className="flex items-start justify-between gap-2">
                                                <div>
                                                    <CardTitle className="text-base font-semibold">{menu.name}</CardTitle>
                                                    <CardDescription className="font-mono text-xs">#{menu.code}</CardDescription>
                                                </div>
                                                <Badge variant="secondary" className="font-mono">
                                                    {currency} {Number(menu.sale_price ?? 0).toFixed(2)}
                                                </Badge>
                                            </div>
                                        </CardHeader>
                                        <CardContent className="flex items-center justify-between gap-2 pt-2">
                                            <p className="line-clamp-2 text-xs text-muted-foreground">
                                                {menu.description || 'Prepared fresh to order.'}
                                            </p>
                                            {token ? (
                                                <div className="flex shrink-0 items-center gap-1">
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        className="min-h-11"
                                                        onClick={() => updateQty(menu.id, -1)}
                                                    >
                                                        -
                                                    </Button>
                                                    <span className="w-6 text-center font-mono text-xs">
                                                        {cart[menu.id] ?? 0}
                                                    </span>
                                                    <Button
                                                        type="button"
                                                        variant="default"
                                                        size="sm"
                                                        className="min-h-11"
                                                        onClick={() => updateQty(menu.id, 1)}
                                                    >
                                                        +
                                                    </Button>
                                                </div>
                                            ) : null}
                                        </CardContent>
                                    </Card>
                                ))}
                            </div>
                        </div>

                        {token ? (
                            <Card className="h-fit border-border/60 shadow-2xs lg:col-span-4">
                                <CardHeader className="border-b border-border/60 pb-4">
                                    <CardTitle className="text-base font-semibold">Your Table Order</CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-4 pt-4">
                                    {cartEntries.length === 0 ? (
                                        <p className="text-xs text-muted-foreground">Add menu items to place an order.</p>
                                    ) : (
                                        <div className="space-y-2">
                                            {cartEntries.map(({ menu, qty }) => (
                                                <div key={menu.id} className="flex justify-between text-xs">
                                                    <span>
                                                        {qty}x {menu.name}
                                                    </span>
                                                    <span className="font-mono">
                                                        {currency} {(Number(menu.sale_price ?? 0) * qty).toFixed(2)}
                                                    </span>
                                                </div>
                                            ))}
                                            <div className="flex justify-between border-t border-border/60 pt-2 font-semibold">
                                                <span>Total</span>
                                                <span className="font-mono">
                                                    {currency} {cartTotal.toFixed(2)}
                                                </span>
                                            </div>
                                        </div>
                                    )}
                                    <ActionButton
                                        type="button"
                                        className="min-h-11 w-full"
                                        disabled={busy || cartEntries.length === 0}
                                        onClick={() => void submitSelfOrder()}
                                        icon={<ZoloIcon name="check" />}
                                    >
                                        Submit Table Order
                                    </ActionButton>
                                </CardContent>
                            </Card>
                        ) : null}
                    </div>
                )}
            </div>
        </div>
    );
}
