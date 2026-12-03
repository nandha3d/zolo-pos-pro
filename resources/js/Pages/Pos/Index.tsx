import { Head, Link } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { ActionButton, ButtonGroup, DangerButton, IconButton, ToggleButton } from '@/components/ui/button-group';
import { Card, CardContent, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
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
import { applyTheme, initThemeFromStorage } from '@/design-system/theme-switcher';
import { POS_LAYOUTS, THEME_CATALOG, type PosLayoutId, type ThemeId, type ThemeMode } from '@/design-system/tokens.generated';
import { apiRequest } from '@/lib/http';
import { cn } from '@/lib/utils';
import { PosCart, type CartModifier } from '@/pos/cart';
import { type MenuSize, type MobilePane, recommendPosLayoutForWidth } from '@/pos/layout-switcher';
import type { ScopePartition } from '@/pos/offline-db';
import {
    enqueueOfflineSale,
    exportPendingOperationsJson,
    getRemainingSyncPreview,
    replayPendingQueue,
    type SyncPreviewRow,
} from '@/pos/sync-queue';

interface PosCategory {
    id: number;
    name: string;
}

interface SelectPerson {
    id: number;
    name: string;
}

interface DenominationItem {
    id: number;
    amount: string | number;
    description?: string | null;
}

interface CatalogModifier {
    id: number;
    name: string;
    price: number | string;
}

interface CatalogMenu {
    id: number;
    code?: string;
    name: string;
    category_id: number;
    sale_price: number | string;
    sale_price_take_away?: number | string;
    sale_price_delivery?: number | string;
    product_type?: number | string;
    veg_item?: string;
    beverage_item?: string;
    is_combo?: number | string;
    alternative_name?: string;
    modifiers?: CatalogModifier[];
}

interface RunningOrder {
    id: number;
    sale_no?: string;
    waiter_name?: string;
    table_name?: string;
    order_type?: number;
    total_payable?: number | string;
    revision?: number;
    items?: Array<{ id: number; food_menu_id: number; menu_name: string; qty: number }>;
}

interface CatalogPayload {
    categories?: Array<{ id: number; category_name: string }>;
    food_menus?: CatalogMenu[];
    customers?: SelectPerson[];
    tables?: SelectPerson[];
    modifiers?: CatalogModifier[];
}

export default function PosWorkspace({
    companyId,
    outletId,
    userId,
    outletName,
    counterName,
    counterId,
    currency = '₹',
    canApplyDiscount,
    categories: initialCategories,
    waiters,
    customers: initialCustomers,
    paymentMethods,
    denominations,
    deliveryPartners,
}: {
    companyId: number;
    outletId: number;
    userId: number;
    outletName: string;
    counterName: string;
    counterId: number | null;
    currency?: string;
    canApplyDiscount: boolean;
    categories: PosCategory[];
    waiters: SelectPerson[];
    customers: SelectPerson[];
    paymentMethods: SelectPerson[];
    denominations: DenominationItem[];
    deliveryPartners: SelectPerson[];
}) {
    const scope = useMemo<ScopePartition>(
        () => ({
            tenantId: String(companyId),
            outletId: String(outletId),
            deviceId: typeof localStorage !== 'undefined' ? localStorage.getItem('zolo_device_id') ?? 'web-pos-1' : 'web-pos-1',
            userId: String(userId),
        }),
        [companyId, outletId, userId],
    );

    const cartRef = useRef<PosCart | null>(null);
    if (!cartRef.current) {
        cartRef.current = new PosCart({ allowDuplicateLines: false, permissions: { canApplyDiscount } });
    }
    const cart = cartRef.current;

    const [cartTick, setCartTick] = useState(0);
    const bumpCart = () => setCartTick((t) => t + 1);

    const [layoutId, setLayoutId] = useState<PosLayoutId>(() => {
        if (typeof window === 'undefined') return 'stitch-3col';
        const saved = localStorage.getItem('zolo_pos_layout') as PosLayoutId | null;
        return saved && POS_LAYOUTS.some((l) => l.id === saved) ? saved : recommendPosLayoutForWidth(window.innerWidth);
    });
    const [menuSize, setMenuSize] = useState<MenuSize>(() => {
        if (typeof window === 'undefined') return 'md';
        const saved = localStorage.getItem('zolo_pos_menu_size') as MenuSize | null;
        return saved === 'sm' || saved === 'md' || saved === 'lg' ? saved : 'md';
    });
    const [mobilePane, setMobilePane] = useState<MobilePane>('catalog');
    const [themeState, setThemeState] = useState<{ themeId: ThemeId; mode: ThemeMode }>({ themeId: 'stitch-ember', mode: 'light' });
    const [isOnline, setIsOnline] = useState<boolean>(() => (typeof navigator !== 'undefined' ? navigator.onLine : true));

    const [menus, setMenus] = useState<CatalogMenu[]>([]);
    const [allModifiers, setAllModifiers] = useState<CatalogModifier[]>([]);
    const [customers, setCustomers] = useState<SelectPerson[]>(initialCustomers);
    const [tables, setTables] = useState<SelectPerson[]>([]);
    const [runningOrders, setRunningOrders] = useState<RunningOrder[]>([]);
    const [selectedRunningId, setSelectedRunningId] = useState<number | null>(null);

    const [orderType, setOrderType] = useState<1 | 2 | 3>(1);
    const [waiterId, setWaiterId] = useState<string>('');
    const [customerId, setCustomerId] = useState<string>('');
    const [tableId, setTableId] = useState<string>('');
    const [deliveryPartnerId, setDeliveryPartnerId] = useState<string>('');

    const [menuSearch, setMenuSearch] = useState('');
    const [runningSearch, setRunningSearch] = useState('');
    const [selectedCategory, setSelectedCategory] = useState<string>('all');
    const [quickFilter, setQuickFilter] = useState<'veg' | 'bev' | 'combo' | null>(null);

    const [feedback, setFeedback] = useState<{ tone: 'default' | 'destructive'; text: string } | null>(null);
    const [busyPay, setBusyPay] = useState(false);
    const [pendingRows, setPendingRows] = useState<SyncPreviewRow[]>([]);
    const [syncModalOpen, setSyncModalOpen] = useState(false);

    const [tenderModalOpen, setTenderModalOpen] = useState(false);
    const [selectedPaymentId, setSelectedPaymentId] = useState<string>(paymentMethods[0] ? String(paymentMethods[0].id) : '');
    const [givenAmount, setGivenAmount] = useState('');
    const [deliveryCharge, setDeliveryCharge] = useState('0');
    const [tipsAmount, setTipsAmount] = useState('0');
    const [orderDiscountPct, setOrderDiscountPct] = useState('0');

    const [modEditRowUid, setModEditRowUid] = useState<string | null>(null);
    const [modEditNote, setModEditNote] = useState('');
    const [modEditSelectedIds, setModEditSelectedIds] = useState<number[]>([]);

    const [moveTableOpen, setMoveTableOpen] = useState(false);
    const [moveTargetTableId, setMoveTargetTableId] = useState('');
    const [invoiceOpen, setInvoiceOpen] = useState(false);
    const [invoiceHtmlData, setInvoiceHtmlData] = useState<Record<string, unknown> | null>(null);

    const onlineAttemptRef = useRef<{ id: string; body: string } | undefined>(undefined);

    const refreshSyncPreview = useCallback(async () => {
        try {
            const rows = await getRemainingSyncPreview(scope);
            setPendingRows(rows);
        } catch {
            // IndexedDB unavailable
        }
    }, [scope]);

    const fetchRunningOrders = useCallback(async () => {
        try {
            const res = await apiRequest<{ data?: RunningOrder[] }>('/api/v1/pos/sync/running-orders', { method: 'GET' });
            setRunningOrders(res.data ?? []);
        } catch {
            // ignore transient network errors
        }
    }, []);

    useEffect(() => {
        setThemeState(initThemeFromStorage());
        void refreshSyncPreview();
        void fetchRunningOrders();

        apiRequest<{ data?: CatalogPayload } & CatalogPayload>('/api/v1/pos/catalog', { method: 'GET' })
            .then((res) => {
                const payload = res.data ?? res;
                setMenus(payload.food_menus ?? []);
                setAllModifiers(payload.modifiers ?? []);
                if (Array.isArray(payload.customers) && payload.customers.length > 0) setCustomers(payload.customers);
                if (Array.isArray(payload.tables)) setTables(payload.tables);
            })
            .catch(() => {
                setFeedback({ tone: 'destructive', text: 'Unable to load POS catalog.' });
            });
    }, [fetchRunningOrders, refreshSyncPreview]);

    useEffect(() => {
        const onOnline = () => {
            setIsOnline(true);
            void refreshSyncPreview();
        };
        const onOffline = () => setIsOnline(false);

        window.addEventListener('online', onOnline);
        window.addEventListener('offline', onOffline);
        return () => {
            window.removeEventListener('online', onOnline);
            window.removeEventListener('offline', onOffline);
        };
    }, [refreshSyncPreview]);

    const items = [...cart.getItems()];
    const rawSubtotal = useMemo(
        () =>
            cart.getItems().reduce((sum, it) => {
                const modSum = it.modifiers.reduce((mSum, m) => mSum + Number(m.price || 0), 0);
                const gross = (it.unit_price + modSum) * it.qty;
                const disc =
                    it.discount_type === 'percent'
                        ? (gross * Math.min(100, Math.max(0, it.discount_value))) / 100
                        : Math.max(0, it.discount_value);
                return sum + Math.max(0, gross - disc);
            }, 0),
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [cartTick],
    );
    const updateCartLineQty = (rowUid: string, delta: number) => {
        const snapshot = cart.getItems().map((it) => ({ ...it }));
        cart.clear();
        for (const it of snapshot) {
            const nextQty = it.row_uid === rowUid ? it.qty + delta : it.qty;
            if (nextQty <= 0) continue;
            const added = cart.addItem({
                menu_id: it.menu_id,
                name: it.name,
                unit_price: it.unit_price,
                qty: nextQty,
                note: it.note,
                modifiers: it.modifiers,
            });
            if (it.discount_value > 0 && canApplyDiscount) {
                cart.applyItemDiscount(added.row_uid, it.discount_type, it.discount_value);
            }
        }
        bumpCart();
    };
    const discPct = canApplyDiscount ? Math.max(0, Math.min(100, Number(orderDiscountPct || 0))) : 0;
    const netTotal = useMemo(() => {
        const base = rawSubtotal - (rawSubtotal * discPct) / 100;
        const extra = Number(deliveryCharge || 0) + Number(tipsAmount || 0);
        return Math.max(0, base + (Number.isFinite(extra) ? extra : 0));
    }, [rawSubtotal, discPct, deliveryCharge, tipsAmount]);

    // Broadcast live cart updates to Customer Display tab
    useEffect(() => {
        const snapshot = {
            items: cart.getItems().map((it) => {
                const modSum = it.modifiers.reduce((s, m) => s + Number(m.price || 0), 0);
                return {
                    name: it.name,
                    qty: it.qty,
                    lineTotal: (it.unit_price + modSum) * it.qty,
                };
            }),
            total: netTotal.toFixed(2),
        };
        try {
            localStorage.setItem('zolo_customer_display_state', JSON.stringify(snapshot));
            if (typeof BroadcastChannel !== 'undefined') {
                const bc = new BroadcastChannel('zolo-customer-display');
                bc.postMessage(snapshot);
                bc.close();
            }
        } catch {
            // ignore storage errors
        }
    });

    const filteredMenus = useMemo(() => {
        const term = menuSearch.trim().toLowerCase();
        return menus.filter((m) => {
            if (selectedCategory !== 'all' && String(m.category_id) !== selectedCategory) return false;
            if (quickFilter === 'veg' && m.veg_item !== 'Veg Yes') return false;
            if (quickFilter === 'bev' && m.beverage_item !== 'Beverage Yes' && m.beverage_item !== 'Bev Yes') return false;
            if (quickFilter === 'combo' && Number(m.product_type ?? 1) !== 2 && Number(m.is_combo ?? 0) !== 1) return false;
            if (!term) return true;
            return (
                m.name.toLowerCase().includes(term) ||
                (m.code ?? '').toLowerCase().includes(term) ||
                (m.alternative_name ?? '').toLowerCase().includes(term)
            );
        });
    }, [menus, selectedCategory, quickFilter, menuSearch]);

    const filteredRunning = useMemo(() => {
        const term = runningSearch.trim().toLowerCase();
        if (!term) return runningOrders;
        return runningOrders.filter(
            (o) =>
                (o.sale_no ?? '').toLowerCase().includes(term) ||
                (o.waiter_name ?? '').toLowerCase().includes(term) ||
                (o.table_name ?? '').toLowerCase().includes(term),
        );
    }, [runningOrders, runningSearch]);

    const channelPrice = (menu: CatalogMenu): number => {
        if (orderType === 2 && Number(menu.sale_price_take_away ?? 0) > 0) {
            return Number(menu.sale_price_take_away);
        }
        if (orderType === 3 && Number(menu.sale_price_delivery ?? 0) > 0) {
            return Number(menu.sale_price_delivery);
        }
        return Number(menu.sale_price ?? 0);
    };

    const handleAddMenu = (menu: CatalogMenu) => {
        cart.addItem({
            menu_id: menu.id,
            name: menu.name,
            unit_price: channelPrice(menu),
            qty: 1,
        });
        bumpCart();
    };

    const selectedRunningOrder = useMemo(
        () => runningOrders.find((o) => o.id === selectedRunningId) ?? runningOrders[0] ?? null,
        [runningOrders, selectedRunningId],
    );

    const buildOrderPayload = (withPayment?: boolean) => ({
        kitchen_sale_id: selectedRunningId ?? undefined,
        order_type: orderType,
        waiter_id: waiterId ? Number(waiterId) : null,
        customer_id: customerId ? Number(customerId) : null,
        table_id: tableId ? Number(tableId) : null,
        counter_id: counterId ?? undefined,
        delivery_partner_id: orderType === 3 && deliveryPartnerId ? Number(deliveryPartnerId) : undefined,
        sub_total_discount_value: discPct > 0 ? String(discPct) : undefined,
        sub_total_discount_type: discPct > 0 ? ('percentage' as const) : undefined,
        delivery_charge: Number(deliveryCharge || 0) > 0 ? String(deliveryCharge) : undefined,
        tips_amount: Number(tipsAmount || 0) > 0 ? String(tipsAmount) : undefined,
        given_amount: withPayment && Number(givenAmount || 0) > 0 ? Number(givenAmount) : undefined,
        payments:
            withPayment && selectedPaymentId
                ? [
                      {
                          payment_id: Number(selectedPaymentId),
                          amount: Number(givenAmount || netTotal.toFixed(2)) || netTotal,
                      },
                  ]
                : undefined,
        items: items.map((item) => ({
            food_menu_id: item.menu_id,
            qty: item.qty,
            menu_discount_value: item.discount_value > 0 ? String(item.discount_value) : undefined,
            discount_type:
                item.discount_value > 0 ? (item.discount_type === 'percent' ? ('percentage' as const) : ('fixed' as const)) : undefined,
            menu_note: item.note || undefined,
            modifiers: item.modifiers.map((m) => m.id),
        })),
    });

    const finalizeCheckout = async (withPaymentModal = false) => {
        if (items.length === 0 || busyPay) return;
        const payload = buildOrderPayload(withPaymentModal);
        const body = JSON.stringify(payload);
        setBusyPay(true);

        try {
            if (typeof navigator === 'undefined' || navigator.onLine) {
                const attempt =
                    onlineAttemptRef.current?.body === body
                        ? onlineAttemptRef.current
                        : { id: crypto.randomUUID(), body };
                onlineAttemptRef.current = attempt;

                const response = await apiRequest<{ data: { sale_no: string } }>('/api/v1/pos/sales', {
                    method: 'POST',
                    idempotencyKey: attempt.id,
                    deviceId: scope.deviceId,
                    body: JSON.stringify({ ...payload, client_operation_id: attempt.id }),
                });

                setFeedback({ tone: 'default', text: `Sale finalized: ${response.data.sale_no}` });
                onlineAttemptRef.current = undefined;
                setSelectedRunningId(null);
                setTenderModalOpen(false);
                void fetchRunningOrders();
            } else {
                if (onlineAttemptRef.current?.body === body) {
                    setFeedback({ tone: 'destructive', text: 'Reconnect to verify the outcome of this sale.' });
                    return;
                }
                const pending = await enqueueOfflineSale(scope, 'OFF-' + Date.now(), {
                    ...payload,
                    customer_name: customers.find((c) => String(c.id) === customerId)?.name ?? 'Walk-in Customer',
                    total_payable: Number(netTotal.toFixed(2)),
                });
                await refreshSyncPreview();
                setFeedback({ tone: 'default', text: `Queued offline for sync. ${pending.local_order_id}` });
                setTenderModalOpen(false);
            }
            cart.clear();
            bumpCart();
        } catch (err) {
            setFeedback({
                tone: 'destructive',
                text: err instanceof Error ? err.message : 'Unable to record sale.',
            });
        } finally {
            setBusyPay(false);
        }
    };

    const saveKotToKitchen = async () => {
        if (items.length === 0 || busyPay) return;
        setBusyPay(true);
        try {
            const res = await apiRequest<{ data: { kitchen_sale_id?: number; sale_no?: string } }>(
                '/api/v1/pos/running-orders',
                {
                    method: 'POST',
                    idempotencyKey: crypto.randomUUID(),
                    deviceId: scope.deviceId,
                    body: JSON.stringify(buildOrderPayload(false)),
                },
            );
            setFeedback({ tone: 'default', text: `KOT sent to kitchen: ${res.data.sale_no ?? 'Saved'}` });
            cart.clear();
            setSelectedRunningId(null);
            bumpCart();
            void fetchRunningOrders();
        } catch (err) {
            setFeedback({ tone: 'destructive', text: err instanceof Error ? err.message : 'Unable to send KOT.' });
        } finally {
            setBusyPay(false);
        }
    };

    const holdDraft = async () => {
        if (items.length === 0) {
            setFeedback({ tone: 'destructive', text: 'Add items before saving a draft hold.' });
            return;
        }
        try {
            await apiRequest('/api/v1/pos/holds', {
                method: 'POST',
                idempotencyKey: crypto.randomUUID(),
                deviceId: scope.deviceId,
                body: JSON.stringify({
                    order_type: orderType,
                    customer_id: customerId ? Number(customerId) : null,
                    table_id: tableId ? Number(tableId) : null,
                    items: items.map((i) => ({ food_menu_id: i.menu_id, qty: i.qty })),
                }),
            });
            cart.clear();
            bumpCart();
            setFeedback({ tone: 'default', text: 'Draft order placed on hold.' });
            void fetchRunningOrders();
        } catch (err) {
            setFeedback({ tone: 'destructive', text: err instanceof Error ? err.message : 'Unable to save hold.' });
        }
    };

    const openModifiersModal = (rowUid: string) => {
        const line = items.find((i) => i.row_uid === rowUid);
        if (!line) return;
        setModEditRowUid(rowUid);
        setModEditNote(line.note);
        setModEditSelectedIds(line.modifiers.map((m) => m.id));
    };

    const saveModifiersModal = () => {
        if (!modEditRowUid) return;
        const chosen: CartModifier[] = allModifiers
            .filter((m) => modEditSelectedIds.includes(m.id))
            .map((m) => ({ id: m.id, name: m.name, price: Number(m.price ?? 0) }));
        const updated = cart.getItems().map((it) =>
            it.row_uid === modEditRowUid ? { ...it, note: modEditNote, modifiers: chosen } : it,
        );
        cart.clear();
        for (const it of updated) {
            const added = cart.addItem({
                menu_id: it.menu_id,
                name: it.name,
                unit_price: it.unit_price,
                qty: it.qty,
                note: it.note,
                modifiers: it.modifiers,
            });
            if (it.discount_value > 0 && canApplyDiscount) {
                cart.applyItemDiscount(added.row_uid, it.discount_type, it.discount_value);
            }
        }
        setModEditRowUid(null);
        bumpCart();
    };

    const handleMoveTable = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!selectedRunningOrder || !moveTargetTableId) return;
        try {
            await apiRequest('/api/v1/pos/tables/move', {
                method: 'POST',
                body: JSON.stringify({
                    kitchen_sale_id: selectedRunningOrder.id,
                    target_table_id: Number(moveTargetTableId),
                }),
            });
            setMoveTableOpen(false);
            setFeedback({ tone: 'default', text: 'Order moved to new table.' });
            void fetchRunningOrders();
        } catch (err) {
            setFeedback({ tone: 'destructive', text: err instanceof Error ? err.message : 'Move table failed.' });
        }
    };

    const handleCancelOrder = async () => {
        if (!selectedRunningOrder) {
            setFeedback({ tone: 'destructive', text: 'Select a running order to cancel.' });
            return;
        }
        try {
            await apiRequest(`/api/v1/kitchen/orders/${selectedRunningOrder.id}/cancel`, {
                method: 'POST',
                body: JSON.stringify({ reason: 'Cancelled from POS terminal' }),
            });
            setSelectedRunningId(null);
            setFeedback({ tone: 'default', text: `Order #${selectedRunningOrder.sale_no ?? selectedRunningOrder.id} cancelled.` });
            void fetchRunningOrders();
        } catch (err) {
            setFeedback({ tone: 'destructive', text: err instanceof Error ? err.message : 'Unable to cancel order.' });
        }
    };

    const handleInvoice = async (printNow: boolean) => {
        if (!selectedRunningOrder) {
            setFeedback({ tone: 'destructive', text: 'Select a running order first.' });
            return;
        }
        try {
            const res = await apiRequest<{ data: Record<string, unknown> }>(
                `/api/v1/pos/sales/${selectedRunningOrder.id}/invoice`,
                { method: 'GET' },
            );
            setInvoiceHtmlData(res.data);
            setInvoiceOpen(true);
            if (printNow && typeof window !== 'undefined' && typeof window.print === 'function') {
                window.print();
            }
        } catch (err) {
            setFeedback({ tone: 'destructive', text: err instanceof Error ? err.message : 'Invoice unavailable.' });
        }
    };

    const handleLayoutChange = (next: PosLayoutId) => {
        setLayoutId(next);
        if (typeof localStorage !== 'undefined') localStorage.setItem('zolo_pos_layout', next);
    };

    const handleMenuSizeChange = (size: MenuSize) => {
        setMenuSize(size);
        if (typeof localStorage !== 'undefined') localStorage.setItem('zolo_pos_menu_size', size);
    };

    const isMobileLayout = layoutId === 'mobile-tabbed';
    const isBottomDock = layoutId === 'bottom-dock';
    const isWide4Col = layoutId === 'wide-4col';
    const isCatalogFirst = layoutId === 'catalog-first' || layoutId === 'kiosk-grid';
    const showQuickKeys = isWide4Col;

    const gridContainerClass = useMemo(() => {
        if (isWide4Col) return 'grid gap-2.5 xl:grid-cols-12';
        if (isBottomDock) return 'flex flex-col gap-2.5';
        return 'grid gap-2.5 lg:grid-cols-12';
    }, [isWide4Col, isBottomDock]);

    const menuCardColsClass =
        menuSize === 'sm'
            ? 'grid-cols-2 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-5'
            : menuSize === 'lg'
                ? 'grid-cols-1 sm:grid-cols-2 xl:grid-cols-3'
                : 'grid-cols-2 sm:grid-cols-3 xl:grid-cols-4';

    return (
        <div className="flex min-h-screen flex-col bg-background text-foreground lg:h-dvh lg:overflow-hidden">
            <Head title={`POS — ${outletName}`} />

            <header className="flex h-11 shrink-0 items-center justify-between gap-2 overflow-x-auto border-b border-border/60 bg-card px-3">
                <div className="flex min-w-0 shrink-0 items-center gap-2">
                    <Badge variant="default" className="h-6 px-1.5 font-mono text-[11px]">
                        ZP
                    </Badge>
                    <span className="max-w-48 truncate text-xs font-semibold sm:max-w-xs">
                        {outletName} · {counterName}
                    </span>
                    <Badge variant={isOnline ? 'secondary' : 'destructive'} className="h-5 px-2 text-[11px]">
                        {isOnline ? 'Online' : 'Offline Mode'}
                    </Badge>
                </div>

                <div className="flex shrink-0 items-center gap-1.5 whitespace-nowrap">
                    <NativeSelect
                        id="pos-layout-select"
                        aria-label="POS Layout"
                        className="h-7 w-40 shrink-0 px-2 py-0 text-xs"
                        value={layoutId}
                        onChange={(e) => handleLayoutChange(e.target.value as PosLayoutId)}
                    >
                        {POS_LAYOUTS.map((l) => (
                            <option key={l.id} value={l.id}>
                                {l.name}
                            </option>
                        ))}
                    </NativeSelect>

                    <NativeSelect
                        aria-label="Theme"
                        className="h-7 w-32 shrink-0 px-2 py-0 text-xs"
                        value={themeState.themeId}
                        onChange={(e) => {
                            const next = { ...themeState, themeId: e.target.value as ThemeId };
                            setThemeState(next);
                            applyTheme(next.themeId, next.mode);
                        }}
                    >
                        {THEME_CATALOG.map((t) => (
                            <option key={t.id} value={t.id}>
                                {t.name}
                            </option>
                        ))}
                    </NativeSelect>

                    <IconButton
                        type="button"
                        variant="outline"
                        size="icon-xs"
                        className="h-7 w-7 shrink-0"
                        ariaLabel="Toggle Dark Mode"
                        onClick={() => {
                            const next = {
                                ...themeState,
                                mode: (themeState.mode === 'dark' ? 'light' : 'dark') as ThemeMode,
                            };
                            setThemeState(next);
                            applyTheme(next.themeId, next.mode);
                        }}
                    >
                        <ZoloIcon name={themeState.mode === 'dark' ? 'sun' : 'moon'} />
                    </IconButton>

                    <Button
                        type="button"
                        variant="outline"
                        size="xs"
                        className="h-7 shrink-0 px-2 text-xs"
                        aria-label="Toggle Fullscreen"
                        onClick={() => {
                            if (!document.fullscreenElement) {
                                void document.documentElement.requestFullscreen?.().catch(() => {});
                            } else {
                                void document.exitFullscreen?.().catch(() => {});
                            }
                        }}
                    >
                        <ZoloIcon name="display" />
                        <span className="hidden xl:inline">Fullscreen</span>
                    </Button>

                    <Button
                        id="pos-sync-badge"
                        type="button"
                        variant={pendingRows.length > 0 ? 'destructive' : 'outline'}
                        size="xs"
                        className="h-7 shrink-0 px-2 font-mono text-xs"
                        data-pending-count={String(pendingRows.length)}
                        aria-label={`Sync: ${pendingRows.length} - Remaining Sync Sales Data Preview`}
                        onClick={() => {
                            void refreshSyncPreview();
                            setSyncModalOpen(true);
                        }}
                    >
                        Sync: {pendingRows.length}
                    </Button>

                    <Button variant="outline" size="xs" className="h-7 shrink-0 px-2 text-xs" asChild>
                        <Link href="/customer-display" target="_blank">
                            <ZoloIcon name="user" />
                            <span>Display</span>
                        </Link>
                    </Button>

                    <Button variant="ghost" size="xs" className="h-7 shrink-0 px-2 text-xs" asChild>
                        <Link href="/dashboard">
                            <ZoloIcon name="dashboard" />
                            <span>Dashboard</span>
                        </Link>
                    </Button>
                </div>
            </header>

            {isMobileLayout ? (
                <div className="border-b border-border/60 bg-card px-4 py-2">
                    <ButtonGroup ariaLabel="POS Mobile Panes" className="w-full">
                        <ToggleButton
                            size="sm"
                            className="min-h-11 flex-1"
                            pressed={mobilePane === 'orders'}
                            onClick={() => setMobilePane('orders')}
                        >
                            Running Orders
                        </ToggleButton>
                        <ToggleButton
                            size="sm"
                            className="min-h-11 flex-1"
                            pressed={mobilePane === 'catalog'}
                            onClick={() => setMobilePane('catalog')}
                        >
                            Catalog
                        </ToggleButton>
                        <ToggleButton
                            size="sm"
                            className="min-h-11 flex-1"
                            pressed={mobilePane === 'cart'}
                            onClick={() => setMobilePane('cart')}
                        >
                            Cart ({items.length})
                        </ToggleButton>
                    </ButtonGroup>
                </div>
            ) : null}

            <main
                id="pos-app-root"
                className={cn('min-h-0 flex-1 p-2.5 lg:overflow-hidden', gridContainerClass)}
                data-pos-layout={layoutId}
                data-menu-size={menuSize}
            >
                {/* Running Orders Rail */}
                {(!isMobileLayout || mobilePane === 'orders') && layoutId !== 'classic-2col' && layoutId !== 'kiosk-grid' ? (
                    <section
                        aria-label="Running Orders"
                        className={cn(
                            'min-h-0',
                            isWide4Col ? 'xl:col-span-2' : 'lg:col-span-2',
                            isCatalogFirst && 'order-3',
                        )}
                    >
                        <Card className="flex h-full min-h-0 flex-col border-border/60 shadow-2xs">
                            <CardHeader className="space-y-2 border-b border-border/60 p-2.5">
                                <div className="flex items-center justify-between gap-2">
                                    <CardTitle className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                                        Running Orders
                                    </CardTitle>
                                    <IconButton
                                        type="button"
                                        variant="outline"
                                        size="icon-xs"
                                        ariaLabel="Refresh Running Orders"
                                        onClick={() => void fetchRunningOrders()}
                                    >
                                        <ZoloIcon name="refresh" />
                                    </IconButton>
                                </div>
                                <Input
                                    id="pos-running-search"
                                    type="search"
                                    className="h-8 text-xs"
                                    placeholder="Table, Order #, Waiter"
                                    aria-label="Filter Orders"
                                    value={runningSearch}
                                    onChange={(e) => setRunningSearch(e.target.value)}
                                />
                            </CardHeader>
                            <CardContent className="flex-1 space-y-2 overflow-y-auto p-3">
                                {filteredRunning.length === 0 ? (
                                    <p className="text-xs text-muted-foreground">No active running orders.</p>
                                ) : (
                                    filteredRunning.map((ord) => {
                                        const active = selectedRunningOrder?.id === ord.id;
                                        return (
                                            <Button
                                                key={ord.id}
                                                type="button"
                                                variant={active ? 'default' : 'outline'}
                                                size="sm"
                                                className="h-auto min-h-11 w-full flex-col items-start gap-0.5 py-2 text-left"
                                                onClick={() => setSelectedRunningId(ord.id)}
                                            >
                                                <div className="flex w-full justify-between font-mono text-xs font-semibold">
                                                    <span>#{ord.sale_no ?? ord.id}</span>
                                                    <span>
                                                        {currency} {Number(ord.total_payable ?? 0).toFixed(2)}
                                                    </span>
                                                </div>
                                                <div className="text-xs opacity-80">
                                                    {ord.table_name || 'No Table'} · {ord.waiter_name || 'Staff'}
                                                </div>
                                            </Button>
                                        );
                                    })
                                )}
                            </CardContent>
                            <CardFooter className="grid grid-cols-2 gap-1.5 border-t border-border/60 p-2.5">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    className="min-h-11 text-xs"
                                    onClick={() => {
                                        if (selectedRunningOrder) {
                                            setMoveTargetTableId(tables[0] ? String(tables[0].id) : '');
                                            setMoveTableOpen(true);
                                        }
                                    }}
                                >
                                    Move Table
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    className="min-h-11 text-xs"
                                    onClick={() => void handleInvoice(true)}
                                >
                                    Bill / Print
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    className="min-h-11 text-xs"
                                    onClick={async () => {
                                        if (!selectedRunningOrder) return;
                                        await apiRequest(`/api/v1/pos/sales/${selectedRunningOrder.id}/reprint`, {
                                            method: 'POST',
                                            body: JSON.stringify({ reason: 'KOT reprint from POS' }),
                                        });
                                        setFeedback({
                                            tone: 'default',
                                            text: `Reprint queued for #${selectedRunningOrder.sale_no ?? selectedRunningOrder.id}.`,
                                        });
                                    }}
                                >
                                    Re-print KOT
                                </Button>
                                <DangerButton
                                    type="button"
                                    mode="soft"
                                    size="sm"
                                    className="min-h-11 text-xs"
                                    onClick={() => void handleCancelOrder()}
                                >
                                    Cancel
                                </DangerButton>
                            </CardFooter>
                        </Card>
                    </section>
                ) : null}

                {/* Order Cart */}
                {!isMobileLayout || mobilePane === 'cart' ? (
                    <section
                        aria-label="Order Cart"
                        className={cn(
                            'min-h-0',
                            isWide4Col
                                ? 'xl:col-span-3'
                                : layoutId === 'classic-2col'
                                    ? 'lg:col-span-4'
                                    : 'lg:col-span-4',
                            isCatalogFirst && 'order-2',
                        )}
                    >
                        <Card className="flex h-full min-h-0 flex-col border-border/60 shadow-2xs">
                            <CardHeader className="space-y-2 border-b border-border/60 p-2.5">
                                <div className="flex items-center justify-between">
                                    <CardTitle className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                                        Order Cart
                                    </CardTitle>
                                    {selectedRunningId ? (
                                        <Badge variant="secondary">Editing #{selectedRunningOrder?.sale_no ?? selectedRunningId}</Badge>
                                    ) : null}
                                </div>

                                <div className="grid grid-cols-3 gap-1.5" role="group" aria-label="Order Type">
                                    <ToggleButton
                                        size="sm"
                                        className="min-h-11"
                                        pressed={orderType === 1}
                                        onClick={() => setOrderType(1)}
                                    >
                                        Dine In
                                    </ToggleButton>
                                    <ToggleButton
                                        size="sm"
                                        className="min-h-11"
                                        pressed={orderType === 2}
                                        onClick={() => setOrderType(2)}
                                    >
                                        Take Away
                                    </ToggleButton>
                                    <ToggleButton
                                        size="sm"
                                        className="min-h-11"
                                        pressed={orderType === 3}
                                        onClick={() => setOrderType(3)}
                                    >
                                        Delivery
                                    </ToggleButton>
                                </div>

                                <div className="grid grid-cols-3 gap-1.5">
                                    <NativeSelect
                                        id="pos-waiter-select"
                                        aria-label="Select Waiter"
                                        value={waiterId}
                                        onChange={(e) => setWaiterId(e.target.value)}
                                    >
                                        <option value="">Waiter</option>
                                        {waiters.map((w) => (
                                            <option key={w.id} value={String(w.id)}>
                                                {w.name}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                    <NativeSelect
                                        id="pos-customer-select"
                                        aria-label="Select Customer"
                                        value={customerId}
                                        onChange={(e) => setCustomerId(e.target.value)}
                                    >
                                        <option value="">Walk-in Customer</option>
                                        {customers.map((c) => (
                                            <option key={c.id} value={String(c.id)}>
                                                {c.name}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                    <NativeSelect
                                        id="pos-table-select"
                                        aria-label="Select Table"
                                        value={tableId}
                                        onChange={(e) => setTableId(e.target.value)}
                                    >
                                        <option value="">Table</option>
                                        {tables.map((t) => (
                                            <option key={t.id} value={String(t.id)}>
                                                {t.name}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </div>

                                {orderType === 3 && deliveryPartners.length > 0 ? (
                                    <NativeSelect
                                        aria-label="Select Delivery Partner"
                                        value={deliveryPartnerId}
                                        onChange={(e) => setDeliveryPartnerId(e.target.value)}
                                    >
                                        <option value="">Direct Delivery</option>
                                        {deliveryPartners.map((dp) => (
                                            <option key={dp.id} value={String(dp.id)}>
                                                {dp.name}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                ) : null}
                            </CardHeader>

                            <CardContent id="pos-cart-items" className="flex-1 divide-y divide-border/60 overflow-y-auto p-3">
                                {items.length === 0 ? (
                                    <p className="py-6 text-center text-xs text-muted-foreground">
                                        Select items from the menu to begin.
                                    </p>
                                ) : (
                                    items.map((item) => {
                                        const modSum = item.modifiers.reduce((s, m) => s + Number(m.price || 0), 0);
                                        const lineTotal = (item.unit_price + modSum) * item.qty;
                                        return (
                                            <div key={item.row_uid} className="flex items-center justify-between gap-2 py-2">
                                                <div className="min-w-0 flex-1">
                                                    <div className="truncate text-sm font-medium">{item.name}</div>
                                                    <div className="text-xs text-muted-foreground">
                                                        {currency} {item.unit_price.toFixed(2)}
                                                        {item.modifiers.length > 0
                                                            ? ` + ${item.modifiers.map((m) => m.name).join(', ')}`
                                                            : ''}
                                                        {item.note ? ` · "${item.note}"` : ''}
                                                    </div>
                                                </div>
                                                <div className="flex items-center gap-1">
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        className="min-h-11 px-2.5"
                                                        aria-label={`Decrease ${item.name}`}
                                                        onClick={() => updateCartLineQty(item.row_uid, -1)}
                                                    >
                                                        -
                                                    </Button>
                                                    <span className="w-6 text-center font-mono text-xs font-semibold">
                                                        {item.qty}
                                                    </span>
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        className="min-h-11 px-2.5"
                                                        aria-label={`Increase ${item.name}`}
                                                        onClick={() => updateCartLineQty(item.row_uid, 1)}
                                                    >
                                                        +
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="sm"
                                                        className="min-h-11 px-2 text-xs"
                                                        onClick={() => openModifiersModal(item.row_uid)}
                                                    >
                                                        Note
                                                    </Button>
                                                </div>
                                                <div className="w-16 text-right font-mono text-xs font-semibold tabular-nums">
                                                    {lineTotal.toFixed(2)}
                                                </div>
                                            </div>
                                        );
                                    })
                                )}
                            </CardContent>

                            <div className="space-y-2 border-t border-border/60 bg-muted/30 px-4 py-3">
                                <div className="flex items-center justify-between">
                                    <span className="text-sm font-semibold">Total Payable</span>
                                    <span id="pos-cart-total" className="font-mono text-2xl font-bold tabular-nums">
                                        {netTotal.toFixed(2)}
                                    </span>
                                </div>
                                <div id="pos-order-feedback" className="min-h-5 text-xs">
                                    {feedback ? (
                                        <span className={feedback.tone === 'destructive' ? 'text-destructive font-medium' : 'text-foreground font-medium'}>
                                            {feedback.text}
                                        </span>
                                    ) : null}
                                </div>
                            </div>

                            <CardFooter className="grid grid-cols-2 gap-2 border-t border-border/60 p-3 sm:grid-cols-3">
                                <DangerButton
                                    id="pos-clear-cart-btn"
                                    type="button"
                                    mode="solid"
                                    size="sm"
                                    className="min-h-11"
                                    onClick={() => {
                                        cart.clear();
                                        setSelectedRunningId(null);
                                        bumpCart();
                                    }}
                                >
                                    Cancel
                                </DangerButton>
                                {canApplyDiscount ? (
                                    <Button
                                        id="pos-discount-btn"
                                        type="button"
                                        variant={discPct > 0 ? 'warning' : 'soft-warning'}
                                        size="sm"
                                        className="min-h-11"
                                        onClick={() => {
                                            setOrderDiscountPct((prev) => (prev === '10' ? '0' : '10'));
                                            setFeedback({
                                                tone: 'default',
                                                text: orderDiscountPct === '10' ? 'Cleared 10% discount.' : 'Applied 10% discount.',
                                            });
                                        }}
                                    >
                                        Discount {discPct > 0 ? `(${discPct}%)` : ''}
                                    </Button>
                                ) : null}
                                <Button
                                    id="pos-hold-btn"
                                    type="button"
                                    variant="draft"
                                    size="sm"
                                    className="min-h-11"
                                    onClick={() => void holdDraft()}
                                >
                                    Draft
                                </Button>
                                <Button
                                    type="button"
                                    variant="soft-info"
                                    size="sm"
                                    className="min-h-11"
                                    onClick={() => void saveKotToKitchen()}
                                >
                                    Save KOT
                                </Button>
                                <Button
                                    id="pos-quick-invoice-btn"
                                    type="button"
                                    variant="info"
                                    size="sm"
                                    className="min-h-11"
                                    onClick={() => {
                                        setGivenAmount(netTotal.toFixed(2));
                                        setTenderModalOpen(true);
                                    }}
                                >
                                    Multi-Tender
                                </Button>
                                <ActionButton
                                    id="pos-pay-btn"
                                    type="button"
                                    variant="confirm"
                                    size="sm"
                                    className="min-h-11"
                                    disabled={busyPay || items.length === 0}
                                    icon={<ZoloIcon name="printer" />}
                                    onClick={() => void finalizeCheckout(false)}
                                >
                                    Place Order
                                </ActionButton>
                            </CardFooter>
                        </Card>
                    </section>
                ) : null}

                {/* Menu Catalog */}
                {!isMobileLayout || mobilePane === 'catalog' ? (
                    <section
                        aria-label="Menu Catalog"
                        className={cn(
                            'min-h-0',
                            isWide4Col
                                ? 'xl:col-span-5'
                                : layoutId === 'classic-2col'
                                    ? 'lg:col-span-8'
                                    : 'lg:col-span-6',
                            isCatalogFirst && 'order-1',
                        )}
                    >
                        <Card className="flex h-full min-h-0 flex-col border-border/60 shadow-2xs">
                            <CardHeader className="space-y-2 border-b border-border/60 p-2.5">
                                <div className="flex flex-wrap items-center gap-2">
                                    <CardTitle className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                                        Catalog
                                    </CardTitle>
                                    <Input
                                        id="pos-menu-search"
                                        type="search"
                                        className="h-8 min-w-44 flex-1 text-xs"
                                        placeholder="Name, Code, Category or Barcode"
                                        aria-label="Search Menu Items"
                                        value={menuSearch}
                                        onChange={(e) => setMenuSearch(e.target.value)}
                                    />
                                    <div id="pos-menu-size-bar">
                                        <ButtonGroup ariaLabel="Menu Item Card Size">
                                            {(['sm', 'md', 'lg'] as MenuSize[]).map((sz) => (
                                                <ToggleButton
                                                    key={sz}
                                                    size="xs"
                                                    pressed={menuSize === sz}
                                                    onClick={() => handleMenuSizeChange(sz)}
                                                >
                                                    {sz === 'sm' ? 'Small' : sz === 'md' ? 'Medium' : 'Large'}
                                                </ToggleButton>
                                            ))}
                                        </ButtonGroup>
                                    </div>
                                </div>

                                <div className="flex flex-wrap items-center gap-1.5">
                                    <div className="flex items-center gap-1" role="group" aria-label="Catalog Quick Filters">
                                        {(
                                            [
                                                ['veg', 'Veg', 'soft-success', 'confirm'],
                                                ['bev', 'Beverage', 'soft-info', 'info'],
                                                ['combo', 'Combo', 'soft-purple', 'draft'],
                                            ] as const
                                        ).map(([key, label, idleVar, activeVar]) => (
                                            <Button
                                                key={key}
                                                type="button"
                                                variant={quickFilter === key ? activeVar : idleVar}
                                                aria-pressed={quickFilter === key}
                                                className="h-7 rounded-full px-2.5 text-xs"
                                                size="xs"
                                                onClick={() => setQuickFilter(quickFilter === key ? null : key)}
                                            >
                                                {label}
                                            </Button>
                                        ))}
                                    </div>

                                    <div className="flex flex-wrap items-center gap-1" id="pos-category-tabs">
                                        <ToggleButton
                                            className="h-7 rounded-full px-2.5 text-xs"
                                            size="xs"
                                            pressed={selectedCategory === 'all'}
                                            onClick={() => setSelectedCategory('all')}
                                        >
                                            All
                                        </ToggleButton>
                                        {initialCategories.map((cat) => (
                                            <ToggleButton
                                                key={cat.id}
                                                className="h-7 rounded-full px-2.5 text-xs"
                                                size="xs"
                                                pressed={selectedCategory === String(cat.id)}
                                                onClick={() => setSelectedCategory(String(cat.id))}
                                            >
                                                {cat.name}
                                            </ToggleButton>
                                        ))}
                                    </div>
                                </div>
                            </CardHeader>

                            <CardContent className="flex-1 overflow-y-auto p-3">
                                <div id="pos-menu-grid" className={cn('grid gap-2.5', menuCardColsClass)}>
                                    {filteredMenus.map((menu) => (
                                        <Button
                                            key={menu.id}
                                            type="button"
                                            variant="outline"
                                            className="h-auto min-h-14 flex-col items-start justify-between gap-1.5 p-3 text-left"
                                            onClick={() => handleAddMenu(menu)}
                                        >
                                            <span className="line-clamp-2 text-sm font-medium">{menu.name}</span>
                                            <div className="flex w-full items-center justify-between text-xs text-muted-foreground">
                                                <span className="font-mono">{menu.code || `#${menu.id}`}</span>
                                                <Badge variant="secondary" className="font-mono">
                                                    {currency} {channelPrice(menu).toFixed(2)}
                                                </Badge>
                                            </div>
                                        </Button>
                                    ))}
                                </div>
                            </CardContent>
                        </Card>
                    </section>
                ) : null}

                {/* Quick Keys Rail (shown on Wide 4-Col) */}
                {showQuickKeys && (!isMobileLayout || mobilePane === 'cart') ? (
                    <section aria-label="Quick Keys" className="min-h-0 xl:col-span-2">
                        <Card className="flex h-full min-h-0 flex-col border-border/60 shadow-2xs">
                            <CardHeader className="border-b border-border/60 p-2.5">
                                <CardTitle className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                                    Quick Keys
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="flex flex-1 flex-col gap-3 overflow-y-auto p-2.5">
                                <div className="grid gap-1.5">
                                    <span className="text-[11px] font-medium uppercase tracking-wide text-muted-foreground">
                                        Settlement
                                    </span>
                                    <ActionButton
                                        type="button"
                                        variant="confirm"
                                        size="sm"
                                        className="min-h-11 justify-start"
                                        icon={<ZoloIcon name="wallet" />}
                                        disabled={busyPay || items.length === 0}
                                        onClick={() => void finalizeCheckout(false)}
                                    >
                                        Exact Cash
                                    </ActionButton>
                                    <Button
                                        type="button"
                                        variant="secondary"
                                        size="sm"
                                        className="min-h-11 justify-start"
                                        disabled={busyPay || items.length === 0}
                                        onClick={() => {
                                            setGivenAmount(netTotal.toFixed(2));
                                            setTenderModalOpen(true);
                                        }}
                                    >
                                        <ZoloIcon name="credit" />
                                        Card / Split
                                    </Button>
                                </div>

                                {canApplyDiscount ? (
                                    <div className="grid gap-1.5">
                                        <span className="text-[11px] font-medium uppercase tracking-wide text-muted-foreground">
                                            Quick Discount
                                        </span>
                                        <div className="grid grid-cols-2 gap-1.5">
                                            {(['0', '5', '10', '15'] as const).map((pct) => (
                                                <ToggleButton
                                                    key={pct}
                                                    size="sm"
                                                    className="min-h-11 font-mono text-xs"
                                                    pressed={String(discPct) === pct}
                                                    onClick={() => {
                                                        setOrderDiscountPct(pct);
                                                        setFeedback({
                                                            tone: 'default',
                                                            text: pct === '0' ? 'Discount cleared.' : `Applied ${pct}% discount.`,
                                                        });
                                                    }}
                                                >
                                                    {pct === '0' ? 'None' : `${pct}%`}
                                                </ToggleButton>
                                            ))}
                                        </div>
                                    </div>
                                ) : null}

                                {denominations.length > 0 ? (
                                    <div className="grid gap-1.5">
                                        <span className="text-[11px] font-medium uppercase tracking-wide text-muted-foreground">
                                            Cash Tender
                                        </span>
                                        <div className="grid grid-cols-2 gap-1.5">
                                            {denominations.slice(0, 6).map((d) => (
                                                <Button
                                                    key={d.id}
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    className="min-h-11 font-mono text-xs"
                                                    disabled={items.length === 0}
                                                    onClick={() => {
                                                        setGivenAmount(String(d.amount));
                                                        setTenderModalOpen(true);
                                                    }}
                                                >
                                                    {currency} {d.amount}
                                                </Button>
                                            ))}
                                        </div>
                                    </div>
                                ) : null}

                                <div className="mt-auto grid gap-1.5 border-t border-border/60 pt-2.5">
                                    <span className="text-[11px] font-medium uppercase tracking-wide text-muted-foreground">
                                        Hardware &amp; Shift
                                    </span>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        className="min-h-11 justify-start"
                                        onClick={() =>
                                            setFeedback({
                                                tone: 'default',
                                                text: 'Print Bridge drawer kick requires paired hardware device on /devices.',
                                            })
                                        }
                                    >
                                        <ZoloIcon name="printer" />
                                        Open Drawer
                                    </Button>
                                    <Button variant="outline" size="sm" className="min-h-11 justify-start" asChild>
                                        <Link href="/register">
                                            <ZoloIcon name="wallet" />
                                            Cash Register
                                        </Link>
                                    </Button>
                                </div>
                            </CardContent>
                        </Card>
                    </section>
                ) : null}
            </main>

            {/* Remaining Sync Modal */}
            <Dialog open={syncModalOpen} onOpenChange={setSyncModalOpen}>
                <DialogContent className="max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>Remaining Offline Sync Sales ({pendingRows.length})</DialogTitle>
                    </DialogHeader>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Local ID</TableHead>
                                <TableHead>Customer</TableHead>
                                <TableHead className="text-right">Total</TableHead>
                                <TableHead>Status</TableHead>
                                <TableHead>Error</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody id="remaining-sync-table-body">
                            {pendingRows.length === 0 ? (
                                <TableRow>
                                    <TableCell colSpan={5} className="h-20 text-center text-muted-foreground">
                                        All queued operations are synced.
                                    </TableCell>
                                </TableRow>
                            ) : (
                                pendingRows.map((row) => (
                                    <TableRow key={row.operation_id}>
                                        <TableCell className="font-mono text-xs">{row.local_order_id}</TableCell>
                                        <TableCell>{row.customer_name}</TableCell>
                                        <TableCell className="text-right font-mono">{row.total_payable.toFixed(2)}</TableCell>
                                        <TableCell>
                                            <Badge variant={row.status === 'failed' ? 'destructive' : 'secondary'}>
                                                {row.status}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="text-xs text-muted-foreground">{row.last_error || '—'}</TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                    <DialogFooter className="gap-2">
                        <Button
                            id="pos-export-sync-btn"
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => {
                                const blob = new Blob([exportPendingOperationsJson(pendingRows)], {
                                    type: 'application/json',
                                });
                                const url = URL.createObjectURL(blob);
                                const a = document.createElement('a');
                                a.href = url;
                                a.download = `zolo-pending-sync-${scope.deviceId}.json`;
                                a.click();
                                URL.revokeObjectURL(url);
                            }}
                        >
                            Export Pending JSON
                        </Button>
                        <ActionButton
                            id="pos-sync-now-btn"
                            type="button"
                            size="sm"
                            icon={<ZoloIcon name="refresh" />}
                            onClick={async () => {
                                const syncResult = await replayPendingQueue(scope, '/api/v1/pos/sync/offline-batch');
                                await refreshSyncPreview();
                                setFeedback({
                                    tone: 'default',
                                    text: `Synced ${syncResult.synced} pending sale(s). Remaining: ${syncResult.remaining}.`,
                                });
                            }}
                        >
                            Sync Now
                        </ActionButton>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Multi-Tender Payment Modal */}
            <Dialog open={tenderModalOpen} onOpenChange={setTenderModalOpen}>
                <DialogContent className="max-w-lg">
                    <DialogHeader>
                        <DialogTitle>Settle Payment — {currency} {netTotal.toFixed(2)}</DialogTitle>
                    </DialogHeader>
                    <div className="space-y-4">
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div>
                                <Label htmlFor="mt_method">Payment Method</Label>
                                <NativeSelect
                                    id="mt_method"
                                    value={selectedPaymentId}
                                    onChange={(e) => setSelectedPaymentId(e.target.value)}
                                >
                                    {paymentMethods.map((pm) => (
                                        <option key={pm.id} value={String(pm.id)}>
                                            {pm.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                            <div>
                                <Label htmlFor="mt_given">Tendered Amount</Label>
                                <Input
                                    id="mt_given"
                                    type="number"
                                    step="0.01"
                                    value={givenAmount}
                                    onChange={(e) => setGivenAmount(e.target.value)}
                                />
                            </div>
                        </div>

                        {denominations.length > 0 ? (
                            <div className="flex flex-wrap gap-1.5">
                                {denominations.map((den) => (
                                    <Button
                                        key={den.id}
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() => setGivenAmount(String(den.amount))}
                                    >
                                        {currency} {den.amount}
                                    </Button>
                                ))}
                            </div>
                        ) : null}

                        <div className="grid gap-3 sm:grid-cols-3">
                            <div>
                                <Label htmlFor="mt_disc">Discount %</Label>
                                <Input
                                    id="mt_disc"
                                    type="number"
                                    min="0"
                                    max="100"
                                    disabled={!canApplyDiscount}
                                    value={orderDiscountPct}
                                    onChange={(e) => setOrderDiscountPct(e.target.value)}
                                />
                            </div>
                            <div>
                                <Label htmlFor="mt_del">Delivery Fee</Label>
                                <Input
                                    id="mt_del"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    value={deliveryCharge}
                                    onChange={(e) => setDeliveryCharge(e.target.value)}
                                />
                            </div>
                            <div>
                                <Label htmlFor="mt_tips">Tips</Label>
                                <Input
                                    id="mt_tips"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    value={tipsAmount}
                                    onChange={(e) => setTipsAmount(e.target.value)}
                                />
                            </div>
                        </div>

                        {Number(givenAmount || 0) > netTotal ? (
                            <Alert>
                                <AlertDescription className="font-mono font-semibold">
                                    Change Due: {currency} {(Number(givenAmount) - netTotal).toFixed(2)}
                                </AlertDescription>
                            </Alert>
                        ) : null}
                    </div>
                    <DialogFooter>
                        <ActionButton
                            type="button"
                            className="min-h-11"
                            disabled={busyPay}
                            icon={<ZoloIcon name="check" />}
                            onClick={() => void finalizeCheckout(true)}
                        >
                            Confirm Settlement
                        </ActionButton>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Modifier & Note Modal */}
            <Dialog open={modEditRowUid !== null} onOpenChange={(open) => !open && setModEditRowUid(null)}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>Modifiers &amp; Kitchen Note</DialogTitle>
                    </DialogHeader>
                    <div className="space-y-4">
                        <div>
                            <Label htmlFor="line_note">Preparation Note</Label>
                            <Input
                                id="line_note"
                                maxLength={150}
                                placeholder="No onions, extra spicy..."
                                value={modEditNote}
                                onChange={(e) => setModEditNote(e.target.value)}
                            />
                        </div>
                        {allModifiers.length > 0 ? (
                            <div className="max-h-48 space-y-2 overflow-y-auto rounded-lg border border-border/60 p-3">
                                {allModifiers.map((mod) => {
                                    const checked = modEditSelectedIds.includes(mod.id);
                                    return (
                                        <div key={mod.id} className="flex items-center justify-between text-xs">
                                            <div className="flex items-center gap-2">
                                                <Checkbox
                                                    id={`pos-mod-${mod.id}`}
                                                    checked={checked}
                                                    onCheckedChange={(c) =>
                                                        setModEditSelectedIds((prev) =>
                                                            c === true ? [...prev, mod.id] : prev.filter((x) => x !== mod.id),
                                                        )
                                                    }
                                                />
                                                <Label htmlFor={`pos-mod-${mod.id}`}>{mod.name}</Label>
                                            </div>
                                            <span className="font-mono">
                                                +{currency} {Number(mod.price ?? 0).toFixed(2)}
                                            </span>
                                        </div>
                                    );
                                })}
                            </div>
                        ) : null}
                    </div>
                    <DialogFooter>
                        <ActionButton type="button" icon={<ZoloIcon name="check" />} onClick={saveModifiersModal}>
                            Apply Line Options
                        </ActionButton>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Move Table Modal */}
            <Dialog open={moveTableOpen} onOpenChange={setMoveTableOpen}>
                <DialogContent className="max-w-sm">
                    <DialogHeader>
                        <DialogTitle>Move Running Order Table</DialogTitle>
                    </DialogHeader>
                    <form onSubmit={handleMoveTable} className="space-y-4">
                        <div>
                            <Label htmlFor="move_tbl_select">Target Table</Label>
                            <NativeSelect
                                id="move_tbl_select"
                                value={moveTargetTableId}
                                onChange={(e) => setMoveTargetTableId(e.target.value)}
                            >
                                {tables.map((t) => (
                                    <option key={t.id} value={String(t.id)}>
                                        {t.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                        <DialogFooter>
                            <ActionButton type="submit" icon={<ZoloIcon name="table" />}>
                                Confirm Move
                            </ActionButton>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Invoice Preview Modal */}
            <Dialog open={invoiceOpen} onOpenChange={setInvoiceOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Order Invoice Preview</DialogTitle>
                    </DialogHeader>
                    <pre className="max-h-72 overflow-auto rounded-lg bg-muted p-3 font-mono text-xs">
                        {JSON.stringify(invoiceHtmlData ?? {}, null, 2)}
                    </pre>
                    <DialogFooter>
                        <Button type="button" size="sm" onClick={() => window.print()}>
                            Print
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
