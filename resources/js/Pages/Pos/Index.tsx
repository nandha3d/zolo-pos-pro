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
import { type MobilePane, recommendPosLayoutForWidth } from '@/pos/layout-switcher';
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
    waiter_id?: number | null;
    waiter_name?: string;
    customer_id?: number | null;
    customer_name?: string;
    table_id?: number | null;
    table_name?: string;
    order_type?: number;
    total_payable?: number | string;
    revision?: number;
    order_time?: string;
    items?: Array<{ id: number; food_menu_id: number; menu_name: string; qty: number; unit_price?: number; menu_note?: string }>;
}

type ColorShade = 'light' | 'medium' | 'dark';

interface PosPreferences {
    catalogView: 'grid' | 'list';
    boxSize: 1 | 2 | 3 | 4 | 5;
    menuCols: 0 | 2 | 3 | 4 | 5 | 6 | 7 | 8;
    listCols: 1 | 2 | 3;
    showItemCode: boolean;
    colorfulCards: boolean;
    cardShade: ColorShade;
    headerShade: ColorShade;
    shadowOrders: boolean;
    shadowCart: boolean;
    shadowCatalog: boolean;
    shadowQuickKeys: boolean;
    shadowMenuItems: boolean;
    showWaiterField: boolean;
    showCustomerField: boolean;
    showTableField: boolean;
    cartTwoColumns: boolean;
    showRunningOrders: boolean;
    ordersColSpan: 2 | 3 | 4;
    cartColSpan: 3 | 4 | 5 | 6;
}

const POS_PREFS_STORAGE_KEY = 'zolo_pos_custom_prefs_v1';

const DEFAULT_POS_PREFS: PosPreferences = {
    catalogView: 'grid',
    boxSize: 3,
    menuCols: 0,
    listCols: 1,
    showItemCode: true,
    colorfulCards: true,
    cardShade: 'light',
    headerShade: 'light',
    shadowOrders: true,
    shadowCart: true,
    shadowCatalog: true,
    shadowQuickKeys: true,
    shadowMenuItems: false,
    showWaiterField: true,
    showCustomerField: true,
    showTableField: true,
    cartTwoColumns: false,
    showRunningOrders: true,
    ordersColSpan: 2,
    cartColSpan: 4,
};

const LIST_COLS_BY_COUNT: Record<1 | 2 | 3, string> = {
    1: 'grid-cols-1',
    2: 'grid-cols-1 sm:grid-cols-2',
    3: 'grid-cols-1 sm:grid-cols-2 xl:grid-cols-3',
};

const GRID_COLS_BY_COUNT: Record<2 | 3 | 4 | 5 | 6 | 7 | 8, string> = {
    2: 'grid-cols-2',
    3: 'grid-cols-2 sm:grid-cols-3',
    4: 'grid-cols-2 sm:grid-cols-3 lg:grid-cols-4',
    5: 'grid-cols-2 sm:grid-cols-3 lg:grid-cols-5',
    6: 'grid-cols-2 sm:grid-cols-4 lg:grid-cols-6',
    7: 'grid-cols-2 sm:grid-cols-4 lg:grid-cols-7',
    8: 'grid-cols-2 sm:grid-cols-4 lg:grid-cols-8',
};

const AUTO_GRID_COLS_BY_BOX_SIZE: Record<1 | 2 | 3 | 4 | 5, string> = {
    1: 'grid-cols-2 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-6',
    2: 'grid-cols-2 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-5',
    3: 'grid-cols-2 sm:grid-cols-3 xl:grid-cols-4',
    4: 'grid-cols-1 sm:grid-cols-2 xl:grid-cols-3',
    5: 'grid-cols-1 sm:grid-cols-2 xl:grid-cols-2',
};

const BOX_SIZE_CARD_CLASSES: Record<1 | 2 | 3 | 4 | 5, string> = {
    1: 'min-h-14 gap-1 p-2 text-xs',
    2: 'min-h-16 gap-1.5 p-2.5 text-xs',
    3: 'min-h-20 gap-1.5 p-3 text-sm',
    4: 'min-h-24 gap-2 p-3.5 text-sm',
    5: 'min-h-28 gap-2 p-4 text-base',
};

const BOX_SIZE_LIST_CLASSES: Record<1 | 2 | 3 | 4 | 5, string> = {
    1: 'min-h-10 px-2.5 py-1.5 text-xs',
    2: 'min-h-11 px-3 py-2 text-xs',
    3: 'min-h-12 px-3 py-2.5 text-sm',
    4: 'min-h-14 px-3.5 py-3 text-sm',
    5: 'min-h-16 px-4 py-3.5 text-base',
};

const LG_SPAN_CLASS: Record<number, string> = {
    2: 'lg:col-span-2',
    3: 'lg:col-span-3',
    4: 'lg:col-span-4',
    5: 'lg:col-span-5',
    6: 'lg:col-span-6',
    7: 'lg:col-span-7',
    8: 'lg:col-span-8',
    9: 'lg:col-span-9',
    10: 'lg:col-span-10',
};

const XL_SPAN_CLASS: Record<number, string> = {
    2: 'xl:col-span-2',
    3: 'xl:col-span-3',
    4: 'xl:col-span-4',
    5: 'xl:col-span-5',
    6: 'xl:col-span-6',
    7: 'xl:col-span-7',
    8: 'xl:col-span-8',
    9: 'xl:col-span-9',
    10: 'xl:col-span-10',
};

function loadInitialPosPrefs(): PosPreferences {
    if (typeof window === 'undefined') return DEFAULT_POS_PREFS;
    try {
        const raw = localStorage.getItem(POS_PREFS_STORAGE_KEY);
        if (!raw) return DEFAULT_POS_PREFS;
        const parsed = JSON.parse(raw) as Partial<PosPreferences>;
        return {
            catalogView: parsed.catalogView === 'list' ? 'list' : 'grid',
            boxSize:
                parsed.boxSize && parsed.boxSize >= 1 && parsed.boxSize <= 5
                    ? (Number(parsed.boxSize) as 1 | 2 | 3 | 4 | 5)
                    : 3,
            menuCols:
                parsed.menuCols !== undefined &&
                Number(parsed.menuCols) >= 0 &&
                Number(parsed.menuCols) <= 8 &&
                Number(parsed.menuCols) !== 1
                    ? (Number(parsed.menuCols) as PosPreferences['menuCols'])
                    : 0,
            listCols:
                parsed.listCols === 2 || parsed.listCols === 3 ? parsed.listCols : 1,
            showItemCode: typeof parsed.showItemCode === 'boolean' ? parsed.showItemCode : true,
            colorfulCards: typeof parsed.colorfulCards === 'boolean' ? parsed.colorfulCards : true,
            cardShade:
                parsed.cardShade === 'medium' || parsed.cardShade === 'dark' ? parsed.cardShade : 'light',
            headerShade:
                parsed.headerShade === 'medium' || parsed.headerShade === 'dark' ? parsed.headerShade : 'light',
            shadowOrders: typeof parsed.shadowOrders === 'boolean' ? parsed.shadowOrders : true,
            shadowCart: typeof parsed.shadowCart === 'boolean' ? parsed.shadowCart : true,
            shadowCatalog: typeof parsed.shadowCatalog === 'boolean' ? parsed.shadowCatalog : true,
            shadowQuickKeys: typeof parsed.shadowQuickKeys === 'boolean' ? parsed.shadowQuickKeys : true,
            shadowMenuItems: typeof parsed.shadowMenuItems === 'boolean' ? parsed.shadowMenuItems : false,
            showWaiterField: typeof parsed.showWaiterField === 'boolean' ? parsed.showWaiterField : true,
            showCustomerField: typeof parsed.showCustomerField === 'boolean' ? parsed.showCustomerField : true,
            showTableField: typeof parsed.showTableField === 'boolean' ? parsed.showTableField : true,
            cartTwoColumns: typeof parsed.cartTwoColumns === 'boolean' ? parsed.cartTwoColumns : false,
            showRunningOrders: typeof parsed.showRunningOrders === 'boolean' ? parsed.showRunningOrders : true,
            ordersColSpan:
                parsed.ordersColSpan === 3 || parsed.ordersColSpan === 4 ? parsed.ordersColSpan : 2,
            cartColSpan:
                parsed.cartColSpan && parsed.cartColSpan >= 3 && parsed.cartColSpan <= 6
                    ? (Number(parsed.cartColSpan) as 3 | 4 | 5 | 6)
                    : 4,
        };
    } catch {
        return DEFAULT_POS_PREFS;
    }
}

function getSectionHeaderClass(
    tone: 'warning' | 'primary' | 'info' | 'purple',
    shade: ColorShade,
): string {
    if (shade === 'dark') {
        if (tone === 'warning') return 'border-warning bg-warning text-warning-foreground';
        if (tone === 'info') return 'border-info bg-info text-info-foreground';
        if (tone === 'purple') return 'border-purple bg-purple text-purple-foreground';
        return 'border-primary bg-primary text-primary-foreground';
    }
    if (shade === 'medium') {
        if (tone === 'warning') return 'border-warning/40 bg-warning/20 text-foreground';
        if (tone === 'info') return 'border-info/40 bg-info/20 text-foreground';
        if (tone === 'purple') return 'border-purple/40 bg-purple/20 text-foreground';
        return 'border-primary/40 bg-primary/20 text-foreground';
    }
    if (tone === 'warning') return 'border-warning/25 bg-warning/10 text-foreground';
    if (tone === 'info') return 'border-info/25 bg-info/10 text-foreground';
    if (tone === 'purple') return 'border-purple/25 bg-purple/10 text-foreground';
    return 'border-primary/25 bg-primary/10 text-foreground';
}

function getMenuTintMeta(
    menu: CatalogMenu,
    colorful: boolean,
    shade: ColorShade,
): {
    cardClass: string;
    dotClass: string;
    titleClass: string;
    codeClass: string;
    priceClass: string;
} {
    if (!colorful) {
        if (shade === 'dark') {
            return {
                cardClass: 'border-border bg-secondary hover:bg-secondary/80',
                dotClass: 'bg-secondary-foreground/70',
                titleClass: 'text-secondary-foreground',
                codeClass: 'text-secondary-foreground/80',
                priceClass: 'border-border/60 bg-background text-foreground',
            };
        }
        if (shade === 'medium') {
            return {
                cardClass: 'border-border bg-muted/70 hover:bg-muted',
                dotClass: 'bg-muted-foreground',
                titleClass: 'text-foreground',
                codeClass: 'text-muted-foreground',
                priceClass: 'border-border/70 bg-card text-foreground',
            };
        }
        return {
            cardClass: 'border-border/70 bg-card hover:border-primary/40 hover:bg-accent/50',
            dotClass: 'bg-muted-foreground',
            titleClass: 'text-foreground',
            codeClass: 'text-muted-foreground',
            priceClass: 'border-border/60 bg-muted/50 text-foreground',
        };
    }

    const isBev = menu.beverage_item === 'Beverage Yes' || menu.beverage_item === 'Bev Yes';
    const isCombo = Number(menu.product_type ?? 1) === 2 || Number(menu.is_combo ?? 0) === 1;
    const isVeg = menu.veg_item === 'Veg Yes';
    const categoryTone: 'info' | 'purple' | 'success' | 'warning' = isBev
        ? 'info'
        : isCombo
            ? 'purple'
            : isVeg
                ? 'success'
                : 'warning';

    if (shade === 'dark') {
        const darkMap = {
            info: 'border-info bg-info hover:bg-info/90',
            purple: 'border-purple bg-purple hover:bg-purple/90',
            success: 'border-success bg-success hover:bg-success/90',
            warning: 'border-warning bg-warning hover:bg-warning/90',
        } as const;
        const textMap = {
            info: 'text-info-foreground',
            purple: 'text-purple-foreground',
            success: 'text-success-foreground',
            warning: 'text-warning-foreground',
        } as const;
        return {
            cardClass: darkMap[categoryTone],
            dotClass: 'bg-background',
            titleClass: textMap[categoryTone],
            codeClass: `${textMap[categoryTone]} opacity-90`,
            priceClass: 'border-transparent bg-background text-foreground',
        };
    }

    if (shade === 'medium') {
        const medMap = {
            info: {
                card: 'border-info/45 bg-info/15 hover:border-info/70 hover:bg-info/25',
                dot: 'bg-info',
            },
            purple: {
                card: 'border-purple/45 bg-purple/15 hover:border-purple/70 hover:bg-purple/25',
                dot: 'bg-purple',
            },
            success: {
                card: 'border-success/45 bg-success/15 hover:border-success/70 hover:bg-success/25',
                dot: 'bg-success',
            },
            warning: {
                card: 'border-warning/45 bg-warning/15 hover:border-warning/70 hover:bg-warning/25',
                dot: 'bg-warning',
            },
        } as const;
        return {
            cardClass: medMap[categoryTone].card,
            dotClass: medMap[categoryTone].dot,
            titleClass: 'text-foreground',
            codeClass: 'text-foreground/75',
            priceClass: 'border-border/70 bg-background text-foreground',
        };
    }

    const lightMap = {
        info: {
            card: 'border-info/25 bg-info/5 hover:border-info/55 hover:bg-info/10',
            dot: 'bg-info',
        },
        purple: {
            card: 'border-purple/25 bg-purple/5 hover:border-purple/55 hover:bg-purple/10',
            dot: 'bg-purple',
        },
        success: {
            card: 'border-success/25 bg-success/5 hover:border-success/55 hover:bg-success/10',
            dot: 'bg-success',
        },
        warning: {
            card: 'border-warning/25 bg-warning/5 hover:border-warning/55 hover:bg-warning/10',
            dot: 'bg-warning',
        },
    } as const;

    return {
        cardClass: lightMap[categoryTone].card,
        dotClass: lightMap[categoryTone].dot,
        titleClass: 'text-foreground',
        codeClass: 'text-muted-foreground',
        priceClass: 'border-border/60 bg-card text-foreground',
    };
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
    const [prefs, setPrefs] = useState<PosPreferences>(() => loadInitialPosPrefs());
    const [customizeOpen, setCustomizeOpen] = useState(false);

    const updatePrefs = useCallback((patch: Partial<PosPreferences>) => {
        setPrefs((prev) => {
            const next = { ...prev, ...patch };
            if (typeof localStorage !== 'undefined') {
                localStorage.setItem(POS_PREFS_STORAGE_KEY, JSON.stringify(next));
            }
            return next;
        });
    }, []);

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
            return res.data ?? [];
        } catch {
            return [];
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
            modifiers: item.modifiers.map((m) => ({ modifier_id: m.id })),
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
            const existingOrder = runningOrders.find((o) => o.id === selectedRunningId);
            const res = await apiRequest<{ data: { kitchen_sale_id?: number; sale_no?: string } }>(
                '/api/v1/pos/running-orders',
                {
                    method: 'POST',
                    idempotencyKey: crypto.randomUUID(),
                    deviceId: scope.deviceId,
                    body: JSON.stringify({
                        ...buildOrderPayload(false),
                        expected_revision: existingOrder?.revision ?? undefined,
                    }),
                },
            );
            const placedId = res.data.kitchen_sale_id ?? null;
            setFeedback({
                tone: 'default',
                text: `Placed in Running Orders: #${res.data.sale_no ?? placedId ?? 'KOT'}`,
            });
            cart.clear();
            setSelectedRunningId(placedId);
            bumpCart();
            await fetchRunningOrders();
        } catch (err) {
            setFeedback({ tone: 'destructive', text: err instanceof Error ? err.message : 'Unable to send KOT.' });
        } finally {
            setBusyPay(false);
        }
    };

    const loadRunningOrderIntoCart = (ord: RunningOrder) => {
        setSelectedRunningId(ord.id);
        const nextType = ord.order_type === 2 ? 2 : ord.order_type === 3 ? 3 : 1;
        setOrderType(nextType);
        setWaiterId(ord.waiter_id ? String(ord.waiter_id) : '');
        setCustomerId(ord.customer_id ? String(ord.customer_id) : '');
        setTableId(ord.table_id ? String(ord.table_id) : '');
        cart.clear();
        for (const it of ord.items ?? []) {
            const matchedMenu = menus.find((m) => m.id === it.food_menu_id);
            const unitPrice = matchedMenu ? channelPrice(matchedMenu) : Number(it.unit_price ?? 0);
            cart.addItem({
                menu_id: it.food_menu_id,
                name: it.menu_name,
                unit_price: unitPrice,
                qty: Number(it.qty || 1),
                note: it.menu_note ?? '',
            });
        }
        bumpCart();
        setFeedback({
            tone: 'default',
            text: `Loaded #${ord.sale_no ?? ord.id} into Order Cart.`,
        });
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

    const isMobileLayout = layoutId === 'mobile-tabbed';
    const isBottomDock = layoutId === 'bottom-dock';
    const isWide4Col = layoutId === 'wide-4col';
    const isCatalogFirst = layoutId === 'catalog-first' || layoutId === 'kiosk-grid';
    const showQuickKeys = isWide4Col;
    const showOrdersPane =
        prefs.showRunningOrders && layoutId !== 'classic-2col' && layoutId !== 'kiosk-grid';
    const quickKeysCols = showQuickKeys ? 2 : 0;
    const activeOrdersCols = showOrdersPane ? prefs.ordersColSpan : 0;
    const maxCartAllowed = Math.max(3, 12 - activeOrdersCols - quickKeysCols - 3);
    const activeCartCols = Math.min(prefs.cartColSpan, maxCartAllowed);
    const activeCatalogCols = Math.max(3, 12 - activeOrdersCols - activeCartCols - quickKeysCols);

    const gridContainerClass = useMemo(() => {
        if (isWide4Col) return 'grid gap-2.5 xl:grid-cols-12';
        if (isBottomDock) return 'flex flex-col gap-2.5';
        return 'grid gap-2.5 lg:grid-cols-12';
    }, [isWide4Col, isBottomDock]);

    const menuCardColsClass = useMemo(() => {
        if (prefs.catalogView === 'list') return LIST_COLS_BY_COUNT[prefs.listCols];
        if (prefs.menuCols !== 0) return GRID_COLS_BY_COUNT[prefs.menuCols];
        return AUTO_GRID_COLS_BY_BOX_SIZE[prefs.boxSize];
    }, [prefs.catalogView, prefs.listCols, prefs.menuCols, prefs.boxSize]);

    const enabledCartSelectorsCount = [
        prefs.showWaiterField,
        prefs.showCustomerField,
        prefs.showTableField,
    ].filter(Boolean).length;

    const derivedMenuSizeAttr = prefs.boxSize <= 2 ? 'sm' : prefs.boxSize >= 4 ? 'lg' : 'md';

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

                    <Button
                        id="pos-customize-btn"
                        type="button"
                        variant="soft-purple"
                        size="xs"
                        className="h-7 shrink-0 px-2 text-xs"
                        onClick={() => setCustomizeOpen(true)}
                    >
                        <ZoloIcon name="sliders" />
                        <span>Customize</span>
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
                data-menu-size={derivedMenuSizeAttr}
            >
                {/* Running Orders Rail */}
                {showOrdersPane && (!isMobileLayout || mobilePane === 'orders') ? (
                    <section
                        aria-label="Running Orders"
                        className={cn(
                            'min-h-0 min-w-0',
                            isWide4Col ? XL_SPAN_CLASS[activeOrdersCols] : LG_SPAN_CLASS[activeOrdersCols],
                            isCatalogFirst && 'order-3',
                        )}
                    >
                        <Card
                            className={cn(
                                'flex h-full min-h-0 flex-col gap-0 overflow-hidden border-border/60 py-0',
                                prefs.shadowOrders ? 'shadow-md' : 'shadow-none',
                            )}
                        >
                            <CardHeader
                                className={cn(
                                    'flex flex-row items-center justify-between gap-2 border-b px-3 py-2',
                                    getSectionHeaderClass('warning', prefs.headerShade),
                                )}
                            >
                                <div className="flex min-w-0 items-center gap-1.5">
                                    <CardTitle className="truncate text-xs font-bold uppercase tracking-wide text-current">
                                        Running Orders
                                    </CardTitle>
                                    <Badge
                                        variant="secondary"
                                        className="h-5 border border-border/60 bg-background px-1.5 font-mono text-[11px] text-foreground"
                                    >
                                        {runningOrders.length}
                                    </Badge>
                                </div>
                                <IconButton
                                    type="button"
                                    variant="outline"
                                    size="icon-xs"
                                    className="h-7 w-7 shrink-0 border-border/70 bg-card text-foreground hover:bg-accent"
                                    ariaLabel="Refresh Running Orders"
                                    onClick={() => void fetchRunningOrders()}
                                >
                                    <ZoloIcon name="refresh" />
                                </IconButton>
                            </CardHeader>
                            <div className="border-b border-border/60 bg-card p-2">
                                <Input
                                    id="pos-running-search"
                                    type="search"
                                    className="h-8 text-xs"
                                    placeholder="Table, Order #, Waiter"
                                    aria-label="Filter Orders"
                                    value={runningSearch}
                                    onChange={(e) => setRunningSearch(e.target.value)}
                                />
                            </div>
                            <CardContent id="pos-running-orders-list" className="flex-1 space-y-1.5 overflow-y-auto p-2.5">
                                {filteredRunning.length === 0 ? (
                                    <p className="py-4 text-center text-xs text-muted-foreground">No active running orders.</p>
                                ) : (
                                    filteredRunning.map((ord) => {
                                        const active = selectedRunningId === ord.id;
                                        return (
                                            <Button
                                                key={ord.id}
                                                type="button"
                                                variant={active ? 'info' : 'outline'}
                                                size="sm"
                                                className="h-auto min-h-11 w-full min-w-0 flex-col items-start gap-0.5 whitespace-normal px-2.5 py-2 text-left"
                                                onClick={() => loadRunningOrderIntoCart(ord)}
                                            >
                                                <div className="flex w-full items-center justify-between gap-1 font-mono text-xs font-semibold">
                                                    <span className="truncate">#{ord.sale_no ?? ord.id}</span>
                                                    <span className="shrink-0">
                                                        {currency} {Number(ord.total_payable ?? 0).toFixed(2)}
                                                    </span>
                                                </div>
                                                <div className="w-full truncate text-[11px] opacity-85">
                                                    {ord.table_name || 'No Table'} · {ord.waiter_name || 'Staff'}
                                                    {ord.items && ord.items.length > 0 ? ` · ${ord.items.length} item(s)` : ''}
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
                            'min-h-0 min-w-0',
                            layoutId === 'classic-2col'
                                ? LG_SPAN_CLASS[activeCartCols] ?? 'lg:col-span-4'
                                : isWide4Col
                                    ? XL_SPAN_CLASS[activeCartCols] ?? 'xl:col-span-3'
                                    : LG_SPAN_CLASS[activeCartCols] ?? 'lg:col-span-4',
                            isCatalogFirst && 'order-2',
                        )}
                    >
                        <Card
                            className={cn(
                                'flex h-full min-h-0 flex-col gap-0 overflow-hidden border-border/60 py-0',
                                prefs.shadowCart ? 'shadow-md' : 'shadow-none',
                            )}
                        >
                            <CardHeader
                                className={cn(
                                    'flex flex-row items-center justify-between gap-2 border-b px-3 py-2',
                                    getSectionHeaderClass('primary', prefs.headerShade),
                                )}
                            >
                                <div className="flex min-w-0 items-center gap-1.5">
                                    <CardTitle className="truncate text-xs font-bold uppercase tracking-wide text-current">
                                        Order Cart
                                    </CardTitle>
                                    <Badge
                                        variant="secondary"
                                        className="h-5 border border-border/60 bg-background px-1.5 font-mono text-[11px] text-foreground"
                                    >
                                        {items.length}
                                    </Badge>
                                    {selectedRunningId ? (
                                        <Badge
                                            variant="secondary"
                                            className="h-5 border border-border/60 bg-background px-1.5 text-[11px] text-foreground"
                                        >
                                            Editing #{selectedRunningOrder?.sale_no ?? selectedRunningId}
                                        </Badge>
                                    ) : null}
                                </div>
                                <Button
                                    id="pos-cart-cols-btn"
                                    type="button"
                                    variant={prefs.cartTwoColumns ? 'confirm' : 'outline'}
                                    size="xs"
                                    className={cn(
                                        'inline-flex h-7 shrink-0 flex-row items-center gap-1 whitespace-nowrap px-2.5 text-xs font-medium',
                                        !prefs.cartTwoColumns && 'border-border/70 bg-card text-foreground hover:bg-accent',
                                    )}
                                    onClick={() => updatePrefs({ cartTwoColumns: !prefs.cartTwoColumns })}
                                >
                                    <ZoloIcon name={prefs.cartTwoColumns ? 'grid' : 'list'} className="size-3.5" />
                                    <span>{prefs.cartTwoColumns ? '2 Col' : '1 Col'}</span>
                                </Button>
                            </CardHeader>

                            <div className="space-y-2 border-b border-border/60 bg-card p-2.5">
                                {/* Connected Capsule Order Type Bar: outer corners rounded only, center straight both sides */}
                                <div
                                    className="grid grid-cols-3 divide-x divide-border/70 overflow-hidden rounded-full border border-border/70 bg-muted/60"
                                    role="group"
                                    aria-label="Order Type"
                                >
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant={orderType === 1 ? 'confirm' : 'ghost'}
                                        aria-pressed={orderType === 1}
                                        className={cn(
                                            'min-h-9 w-full rounded-none rounded-l-full px-2 text-xs font-semibold sm:min-h-8',
                                            orderType !== 1 && 'text-foreground hover:bg-muted',
                                        )}
                                        onClick={() => setOrderType(1)}
                                    >
                                        Dine In
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant={orderType === 2 ? 'info' : 'ghost'}
                                        aria-pressed={orderType === 2}
                                        className={cn(
                                            'min-h-9 w-full rounded-none px-2 text-xs font-semibold sm:min-h-8',
                                            orderType !== 2 && 'text-foreground hover:bg-muted',
                                        )}
                                        onClick={() => setOrderType(2)}
                                    >
                                        Take Away
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant={orderType === 3 ? 'draft' : 'ghost'}
                                        aria-pressed={orderType === 3}
                                        className={cn(
                                            'min-h-9 w-full rounded-none rounded-r-full px-2 text-xs font-semibold sm:min-h-8',
                                            orderType !== 3 && 'text-foreground hover:bg-muted',
                                        )}
                                        onClick={() => setOrderType(3)}
                                    >
                                        Delivery
                                    </Button>
                                </div>

                                {enabledCartSelectorsCount > 0 ? (
                                    <div
                                        className={cn(
                                            'grid gap-1.5',
                                            enabledCartSelectorsCount === 1
                                                ? 'grid-cols-1'
                                                : enabledCartSelectorsCount === 2
                                                    ? 'grid-cols-2'
                                                    : 'grid-cols-3',
                                        )}
                                    >
                                        {prefs.showWaiterField ? (
                                            <NativeSelect
                                                id="pos-waiter-select"
                                                aria-label="Select Waiter"
                                                className="h-8 text-xs"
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
                                        ) : null}
                                        {prefs.showCustomerField ? (
                                            <NativeSelect
                                                id="pos-customer-select"
                                                aria-label="Select Customer"
                                                className="h-8 text-xs"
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
                                        ) : null}
                                        {prefs.showTableField ? (
                                            <NativeSelect
                                                id="pos-table-select"
                                                aria-label="Select Table"
                                                className="h-8 text-xs"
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
                                        ) : null}
                                    </div>
                                ) : null}

                                {orderType === 3 && deliveryPartners.length > 0 ? (
                                    <NativeSelect
                                        aria-label="Select Delivery Partner"
                                        className="h-8 text-xs"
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
                            </div>

                            <CardContent
                                id="pos-cart-items"
                                className={cn(
                                    'flex-1 overflow-y-auto px-2.5 py-1',
                                    prefs.cartTwoColumns
                                        ? 'grid auto-rows-max grid-cols-1 gap-x-3 sm:grid-cols-2'
                                        : 'divide-y divide-border/60',
                                )}
                            >
                                {items.length === 0 ? (
                                    <p className="col-span-full py-6 text-center text-xs text-muted-foreground">
                                        Select items from the menu to begin.
                                    </p>
                                ) : (
                                    items.map((item) => {
                                        const modSum = item.modifiers.reduce((s, m) => s + Number(m.price || 0), 0);
                                        const lineTotal = (item.unit_price + modSum) * item.qty;
                                        return (
                                            <div
                                                key={item.row_uid}
                                                className={cn(
                                                    'flex items-center justify-between gap-1.5 py-1.5',
                                                    prefs.cartTwoColumns && 'border-b border-border/60',
                                                )}
                                            >
                                                <div className="min-w-0 flex-1">
                                                    <div className="truncate text-xs font-semibold text-foreground">
                                                        {item.name}
                                                    </div>
                                                    <div className="truncate text-[11px] text-muted-foreground">
                                                        {currency} {item.unit_price.toFixed(2)}
                                                        {item.modifiers.length > 0
                                                            ? ` + ${item.modifiers.map((m) => m.name).join(', ')}`
                                                            : ''}
                                                        {item.note ? ` · "${item.note}"` : ''}
                                                    </div>
                                                </div>
                                                <div className="flex shrink-0 items-center gap-1">
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="xs"
                                                        className="h-7 w-7 px-0"
                                                        aria-label={`Decrease ${item.name}`}
                                                        onClick={() => updateCartLineQty(item.row_uid, -1)}
                                                    >
                                                        -
                                                    </Button>
                                                    <span className="w-5 text-center font-mono text-xs font-semibold">
                                                        {item.qty}
                                                    </span>
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="xs"
                                                        className="h-7 w-7 px-0"
                                                        aria-label={`Increase ${item.name}`}
                                                        onClick={() => updateCartLineQty(item.row_uid, 1)}
                                                    >
                                                        +
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="xs"
                                                        className="h-7 px-1.5 text-[11px]"
                                                        onClick={() => openModifiersModal(item.row_uid)}
                                                    >
                                                        Note
                                                    </Button>
                                                </div>
                                                <div className="w-14 shrink-0 text-right font-mono text-xs font-semibold tabular-nums">
                                                    {lineTotal.toFixed(2)}
                                                </div>
                                            </div>
                                        );
                                    })
                                )}
                            </CardContent>

                            <div className="space-y-1.5 border-t border-border/60 bg-muted/30 px-3.5 py-2.5">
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

                            <CardFooter className="grid grid-cols-2 gap-1.5 border-t border-border/60 p-2.5 sm:grid-cols-3">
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
                                    id="pos-place-kot-btn"
                                    type="button"
                                    variant="info"
                                    size="sm"
                                    className="min-h-11"
                                    disabled={busyPay || items.length === 0}
                                    onClick={() => void saveKotToKitchen()}
                                >
                                    {selectedRunningId ? 'Update Order' : 'Place Order'}
                                </Button>
                                <Button
                                    id="pos-quick-invoice-btn"
                                    type="button"
                                    variant="soft-info"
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
                                    Quick Invoice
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
                            'min-h-0 min-w-0',
                            layoutId === 'classic-2col'
                                ? LG_SPAN_CLASS[Math.max(4, 12 - activeCartCols)] ?? 'lg:col-span-8'
                                : isWide4Col
                                    ? XL_SPAN_CLASS[activeCatalogCols] ?? 'xl:col-span-5'
                                    : LG_SPAN_CLASS[activeCatalogCols] ?? 'lg:col-span-6',
                            isCatalogFirst && 'order-1',
                        )}
                    >
                        <Card
                            className={cn(
                                'flex h-full min-h-0 flex-col gap-0 overflow-hidden border-border/60 py-0',
                                prefs.shadowCatalog ? 'shadow-md' : 'shadow-none',
                            )}
                        >
                            <CardHeader
                                className={cn(
                                    'flex flex-row flex-wrap items-center justify-between gap-2 border-b px-3 py-2',
                                    getSectionHeaderClass('info', prefs.headerShade),
                                )}
                            >
                                <div className="flex items-center gap-2">
                                    <CardTitle className="text-xs font-bold uppercase tracking-wide text-current">
                                        Catalog
                                    </CardTitle>
                                    <Badge
                                        variant="secondary"
                                        className="h-5 border border-border/60 bg-background px-1.5 font-mono text-[11px] text-foreground"
                                    >
                                        {filteredMenus.length}
                                    </Badge>
                                </div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <div className="flex items-center gap-1.5 rounded-md border border-border/60 bg-card px-2 py-0.5 text-foreground">
                                        <Label htmlFor="pos-box-size-slider" className="text-[11px] font-medium text-muted-foreground">
                                            Size
                                        </Label>
                                        <Input
                                            id="pos-box-size-slider"
                                            type="range"
                                            min={1}
                                            max={5}
                                            step={1}
                                            aria-label="Menu Box Size Slider"
                                            className="h-5 w-20 cursor-pointer border-0 bg-transparent px-0 py-0 accent-primary shadow-none"
                                            value={prefs.boxSize}
                                            onChange={(e) =>
                                                updatePrefs({
                                                    boxSize: Number(e.target.value) as 1 | 2 | 3 | 4 | 5,
                                                })
                                            }
                                        />
                                    </div>
                                    {prefs.catalogView === 'list' ? (
                                        <NativeSelect
                                            id="pos-list-cols-header"
                                            aria-label="List Columns"
                                            className="h-7 w-20 bg-card px-2 py-0 text-xs text-foreground"
                                            value={String(prefs.listCols)}
                                            onChange={(e) =>
                                                updatePrefs({
                                                    listCols: Number(e.target.value) as 1 | 2 | 3,
                                                })
                                            }
                                        >
                                            <option value="1">1 Col</option>
                                            <option value="2">2 Col</option>
                                            <option value="3">3 Col</option>
                                        </NativeSelect>
                                    ) : null}
                                    <ButtonGroup ariaLabel="Catalog View Mode" className="bg-card text-foreground">
                                        <ToggleButton
                                            size="xs"
                                            icon={<ZoloIcon name="grid" className="size-3.5" />}
                                            className="inline-flex h-7 flex-row items-center gap-1 whitespace-nowrap px-2.5 text-xs"
                                            pressed={prefs.catalogView === 'grid'}
                                            onClick={() => updatePrefs({ catalogView: 'grid' })}
                                        >
                                            Grid
                                        </ToggleButton>
                                        <ToggleButton
                                            size="xs"
                                            icon={<ZoloIcon name="list" className="size-3.5" />}
                                            className="inline-flex h-7 flex-row items-center gap-1 whitespace-nowrap px-2.5 text-xs"
                                            pressed={prefs.catalogView === 'list'}
                                            onClick={() => updatePrefs({ catalogView: 'list' })}
                                        >
                                            List
                                        </ToggleButton>
                                    </ButtonGroup>
                                </div>
                            </CardHeader>

                            <div className="space-y-2 border-b border-border/60 bg-card p-2.5">
                                <div className="flex flex-wrap items-center gap-1.5">
                                    <Input
                                        id="pos-menu-search"
                                        type="search"
                                        className="h-8 min-w-40 flex-1 text-xs"
                                        placeholder="Name, Code, Category or Barcode"
                                        aria-label="Search Menu Items"
                                        value={menuSearch}
                                        onChange={(e) => setMenuSearch(e.target.value)}
                                    />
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

                            <CardContent className="flex-1 overflow-y-auto p-2.5">
                                <div id="pos-menu-grid" className={cn('grid min-w-0 gap-2', menuCardColsClass)}>
                                    {filteredMenus.map((menu) => {
                                        const cardTint = getMenuTintMeta(menu, prefs.colorfulCards, prefs.cardShade);
                                        const itemShadowClass = prefs.shadowMenuItems ? 'shadow-sm hover:shadow-md' : 'shadow-none';
                                        if (prefs.catalogView === 'list') {
                                            return (
                                                <Button
                                                    key={menu.id}
                                                    type="button"
                                                    variant="outline"
                                                    className={cn(
                                                        'h-auto w-full min-w-0 items-center justify-between gap-2 overflow-hidden whitespace-normal text-left transition-all',
                                                        BOX_SIZE_LIST_CLASSES[prefs.boxSize],
                                                        itemShadowClass,
                                                        cardTint.cardClass,
                                                    )}
                                                    onClick={() => handleAddMenu(menu)}
                                                >
                                                    <div className="flex min-w-0 flex-1 items-center gap-2">
                                                        <span
                                                            className={cn('size-2 shrink-0 rounded-full', cardTint.dotClass)}
                                                            aria-hidden="true"
                                                        />
                                                        <span className={cn('min-w-0 flex-1 truncate font-semibold', cardTint.titleClass)}>
                                                            {menu.name}
                                                        </span>
                                                        {prefs.showItemCode ? (
                                                            <span className={cn('shrink-0 font-mono text-[11px]', cardTint.codeClass)}>
                                                                {menu.code || `#${menu.id}`}
                                                            </span>
                                                        ) : null}
                                                    </div>
                                                    <Badge
                                                        variant="secondary"
                                                        className={cn('shrink-0 border px-2 py-0.5 font-mono text-xs font-bold', cardTint.priceClass)}
                                                    >
                                                        {currency} {channelPrice(menu).toFixed(2)}
                                                    </Badge>
                                                </Button>
                                            );
                                        }

                                        return (
                                            <Button
                                                key={menu.id}
                                                type="button"
                                                variant="outline"
                                                className={cn(
                                                    'h-auto w-full min-w-0 flex-col items-start justify-between overflow-hidden whitespace-normal text-left transition-all',
                                                    BOX_SIZE_CARD_CLASSES[prefs.boxSize],
                                                    itemShadowClass,
                                                    cardTint.cardClass,
                                                )}
                                                onClick={() => handleAddMenu(menu)}
                                            >
                                                <span className={cn('line-clamp-2 w-full break-words font-semibold leading-snug', cardTint.titleClass)}>
                                                    {menu.name}
                                                </span>
                                                <div className="flex w-full min-w-0 items-center justify-between gap-1.5 text-xs">
                                                    <div className="flex min-w-0 items-center gap-1.5">
                                                        <span
                                                            className={cn('size-2 shrink-0 rounded-full', cardTint.dotClass)}
                                                            aria-hidden="true"
                                                        />
                                                        {prefs.showItemCode ? (
                                                            <span className={cn('truncate font-mono text-[11px]', cardTint.codeClass)}>
                                                                {menu.code || `#${menu.id}`}
                                                            </span>
                                                        ) : null}
                                                    </div>
                                                    <Badge
                                                        variant="secondary"
                                                        className={cn('ml-auto shrink-0 border px-1.5 py-0.5 font-mono text-[11px] font-bold', cardTint.priceClass)}
                                                    >
                                                        {currency} {channelPrice(menu).toFixed(2)}
                                                    </Badge>
                                                </div>
                                            </Button>
                                        );
                                    })}
                                </div>
                            </CardContent>
                        </Card>
                    </section>
                ) : null}

                {/* Quick Keys Rail (shown on Wide 4-Col) */}
                {showQuickKeys && (!isMobileLayout || mobilePane === 'cart') ? (
                    <section aria-label="Quick Keys" className="min-h-0 min-w-0 xl:col-span-2">
                        <Card
                            className={cn(
                                'flex h-full min-h-0 flex-col gap-0 overflow-hidden border-border/60 py-0',
                                prefs.shadowQuickKeys ? 'shadow-md' : 'shadow-none',
                            )}
                        >
                            <CardHeader
                                className={cn(
                                    'flex flex-row items-center justify-between gap-2 border-b px-3 py-2',
                                    getSectionHeaderClass('purple', prefs.headerShade),
                                )}
                            >
                                <CardTitle className="text-xs font-bold uppercase tracking-wide text-current">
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

            {/* Customize POS Workspace Modal */}
            <Dialog open={customizeOpen} onOpenChange={setCustomizeOpen}>
                <DialogContent className="max-w-xl">
                    <DialogHeader>
                        <DialogTitle>Customize POS Screen</DialogTitle>
                    </DialogHeader>
                    <div className="max-h-[72vh] space-y-3 overflow-y-auto pr-1 text-xs">
                        {/* Menu Catalog Controls */}
                        <div className="space-y-3 rounded-lg border border-border/60 bg-muted/20 p-3.5">
                            <div className="font-semibold uppercase tracking-wide text-muted-foreground">
                                Menu Catalog &amp; Colors
                            </div>
                            <div className="grid gap-3 sm:grid-cols-3">
                                <div className="flex flex-col gap-1.5">
                                    <Label htmlFor="cust_view_mode">Display Mode</Label>
                                    <NativeSelect
                                        id="cust_view_mode"
                                        className="h-8 text-xs"
                                        value={prefs.catalogView}
                                        onChange={(e) =>
                                            updatePrefs({ catalogView: e.target.value === 'list' ? 'list' : 'grid' })
                                        }
                                    >
                                        <option value="grid">Card Grid</option>
                                        <option value="list">Compact List</option>
                                    </NativeSelect>
                                </div>
                                <div className="flex flex-col gap-1.5">
                                    <Label htmlFor="cust_cols">Grid Columns</Label>
                                    <NativeSelect
                                        id="cust_cols"
                                        className="h-8 text-xs"
                                        value={String(prefs.menuCols)}
                                        onChange={(e) =>
                                            updatePrefs({
                                                menuCols: Number(e.target.value) as PosPreferences['menuCols'],
                                            })
                                        }
                                    >
                                        <option value="0">Auto (by Size)</option>
                                        {[2, 3, 4, 5, 6, 7, 8].map((n) => (
                                            <option key={n} value={String(n)}>
                                                {n} columns
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </div>
                                <div className="flex flex-col gap-1.5">
                                    <Label htmlFor="cust_list_cols">List Columns</Label>
                                    <NativeSelect
                                        id="cust_list_cols"
                                        className="h-8 text-xs"
                                        value={String(prefs.listCols)}
                                        onChange={(e) =>
                                            updatePrefs({
                                                listCols: Number(e.target.value) as 1 | 2 | 3,
                                            })
                                        }
                                    >
                                        <option value="1">1 column</option>
                                        <option value="2">2 columns</option>
                                        <option value="3">3 columns</option>
                                    </NativeSelect>
                                </div>
                            </div>

                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="flex flex-col gap-1.5">
                                    <Label htmlFor="cust_card_shade">Menu Box Color (Light to Dark)</Label>
                                    <ButtonGroup ariaLabel="Menu Box Color Shade" className="w-full bg-card">
                                        {(['light', 'medium', 'dark'] as ColorShade[]).map((sh) => (
                                            <ToggleButton
                                                key={sh}
                                                size="xs"
                                                className="h-7 flex-1 capitalize"
                                                pressed={prefs.cardShade === sh}
                                                onClick={() => updatePrefs({ cardShade: sh })}
                                            >
                                                {sh}
                                            </ToggleButton>
                                        ))}
                                    </ButtonGroup>
                                </div>
                                <div className="flex flex-col gap-1.5">
                                    <Label htmlFor="cust_header_shade">Section Header Color</Label>
                                    <ButtonGroup ariaLabel="Section Header Color Shade" className="w-full bg-card">
                                        {(['light', 'medium', 'dark'] as ColorShade[]).map((sh) => (
                                            <ToggleButton
                                                key={sh}
                                                size="xs"
                                                className="h-7 flex-1 capitalize"
                                                pressed={prefs.headerShade === sh}
                                                onClick={() => updatePrefs({ headerShade: sh })}
                                            >
                                                {sh}
                                            </ToggleButton>
                                        ))}
                                    </ButtonGroup>
                                </div>
                            </div>

                            <div className="flex flex-col gap-1">
                                <div className="flex items-center justify-between">
                                    <Label htmlFor="cust_box_size">Item Box Size</Label>
                                    <span className="font-mono text-xs">{prefs.boxSize} / 5</span>
                                </div>
                                <Input
                                    id="cust_box_size"
                                    type="range"
                                    min={1}
                                    max={5}
                                    step={1}
                                    className="h-5 w-full cursor-pointer border-0 bg-transparent px-0 py-0 accent-primary shadow-none"
                                    value={prefs.boxSize}
                                    onChange={(e) =>
                                        updatePrefs({
                                            boxSize: Number(e.target.value) as 1 | 2 | 3 | 4 | 5,
                                        })
                                    }
                                />
                            </div>

                            <div className="grid gap-2.5 pt-1 sm:grid-cols-3">
                                <div className="flex items-center gap-2">
                                    <Checkbox
                                        id="cust_show_code"
                                        checked={prefs.showItemCode}
                                        onCheckedChange={(v) => updatePrefs({ showItemCode: v === true })}
                                    />
                                    <Label htmlFor="cust_show_code">Show Item Code</Label>
                                </div>
                                <div className="flex items-center gap-2">
                                    <Checkbox
                                        id="cust_color_cards"
                                        checked={prefs.colorfulCards}
                                        onCheckedChange={(v) => updatePrefs({ colorfulCards: v === true })}
                                    />
                                    <Label htmlFor="cust_color_cards">Category Colors</Label>
                                </div>
                                <div className="flex items-center gap-2">
                                    <Checkbox
                                        id="cust_item_shadow"
                                        checked={prefs.shadowMenuItems}
                                        onCheckedChange={(v) => updatePrefs({ shadowMenuItems: v === true })}
                                    />
                                    <Label htmlFor="cust_item_shadow">Menu Box Shadows</Label>
                                </div>
                            </div>
                        </div>

                        {/* Order Cart Controls */}
                        <div className="space-y-3 rounded-lg border border-border/60 bg-muted/20 p-3.5">
                            <div className="font-semibold uppercase tracking-wide text-muted-foreground">
                                Order Cart Options
                            </div>
                            <div className="grid gap-2.5 sm:grid-cols-2">
                                <div className="flex items-center gap-2">
                                    <Checkbox
                                        id="cust_waiter"
                                        checked={prefs.showWaiterField}
                                        onCheckedChange={(v) => updatePrefs({ showWaiterField: v === true })}
                                    />
                                    <Label htmlFor="cust_waiter">Show Waiter Selector</Label>
                                </div>
                                <div className="flex items-center gap-2">
                                    <Checkbox
                                        id="cust_customer"
                                        checked={prefs.showCustomerField}
                                        onCheckedChange={(v) => updatePrefs({ showCustomerField: v === true })}
                                    />
                                    <Label htmlFor="cust_customer">Show Walk-in Customer</Label>
                                </div>
                                <div className="flex items-center gap-2">
                                    <Checkbox
                                        id="cust_table"
                                        checked={prefs.showTableField}
                                        onCheckedChange={(v) => updatePrefs({ showTableField: v === true })}
                                    />
                                    <Label htmlFor="cust_table">Show Table Selector</Label>
                                </div>
                                <div className="flex items-center gap-2">
                                    <Checkbox
                                        id="cust_cart_cols"
                                        checked={prefs.cartTwoColumns}
                                        onCheckedChange={(v) => updatePrefs({ cartTwoColumns: v === true })}
                                    />
                                    <Label htmlFor="cust_cart_cols">2-Column Cart List</Label>
                                </div>
                            </div>
                        </div>

                        {/* Layout Container Widths & Shadows */}
                        <div className="space-y-3 rounded-lg border border-border/60 bg-muted/20 p-3.5">
                            <div className="flex items-center justify-between">
                                <span className="font-semibold uppercase tracking-wide text-muted-foreground">
                                    Container Widths &amp; Shadows
                                </span>
                                <span className="font-mono text-[11px] text-muted-foreground">
                                    Catalog auto-fills {activeCatalogCols} cols
                                </span>
                            </div>

                            <div className="flex items-center gap-2">
                                <Checkbox
                                    id="cust_show_orders"
                                    checked={prefs.showRunningOrders}
                                    onCheckedChange={(v) => updatePrefs({ showRunningOrders: v === true })}
                                />
                                <Label htmlFor="cust_show_orders">Show Running Orders Panel</Label>
                            </div>

                            {prefs.showRunningOrders ? (
                                <div className="flex flex-col gap-1">
                                    <div className="flex items-center justify-between">
                                        <Label htmlFor="cust_orders_span">Running Orders Width</Label>
                                        <span className="font-mono text-xs">{prefs.ordersColSpan} / 12 cols</span>
                                    </div>
                                    <Input
                                        id="cust_orders_span"
                                        type="range"
                                        min={2}
                                        max={4}
                                        step={1}
                                        className="h-5 w-full cursor-pointer border-0 bg-transparent px-0 py-0 accent-primary shadow-none"
                                        value={prefs.ordersColSpan}
                                        onChange={(e) =>
                                            updatePrefs({
                                                ordersColSpan: Number(e.target.value) as 2 | 3 | 4,
                                            })
                                        }
                                    />
                                </div>
                            ) : null}

                            <div className="flex flex-col gap-1">
                                <div className="flex items-center justify-between">
                                    <Label htmlFor="cust_cart_span">Order Cart Width</Label>
                                    <span className="font-mono text-xs">{activeCartCols} / 12 cols</span>
                                </div>
                                <Input
                                    id="cust_cart_span"
                                    type="range"
                                    min={3}
                                    max={6}
                                    step={1}
                                    className="h-5 w-full cursor-pointer border-0 bg-transparent px-0 py-0 accent-primary shadow-none"
                                    value={prefs.cartColSpan}
                                    onChange={(e) =>
                                        updatePrefs({
                                            cartColSpan: Number(e.target.value) as 3 | 4 | 5 | 6,
                                        })
                                    }
                                />
                            </div>

                            <div className="grid gap-2.5 border-t border-border/60 pt-2.5 sm:grid-cols-2">
                                <div className="flex items-center gap-2">
                                    <Checkbox
                                        id="cust_shadow_orders"
                                        checked={prefs.shadowOrders}
                                        onCheckedChange={(v) => updatePrefs({ shadowOrders: v === true })}
                                    />
                                    <Label htmlFor="cust_shadow_orders">Running Orders Shadow</Label>
                                </div>
                                <div className="flex items-center gap-2">
                                    <Checkbox
                                        id="cust_shadow_cart"
                                        checked={prefs.shadowCart}
                                        onCheckedChange={(v) => updatePrefs({ shadowCart: v === true })}
                                    />
                                    <Label htmlFor="cust_shadow_cart">Order Cart Shadow</Label>
                                </div>
                                <div className="flex items-center gap-2">
                                    <Checkbox
                                        id="cust_shadow_catalog"
                                        checked={prefs.shadowCatalog}
                                        onCheckedChange={(v) => updatePrefs({ shadowCatalog: v === true })}
                                    />
                                    <Label htmlFor="cust_shadow_catalog">Catalog Shadow</Label>
                                </div>
                                <div className="flex items-center gap-2">
                                    <Checkbox
                                        id="cust_shadow_quick"
                                        checked={prefs.shadowQuickKeys}
                                        onCheckedChange={(v) => updatePrefs({ shadowQuickKeys: v === true })}
                                    />
                                    <Label htmlFor="cust_shadow_quick">Quick Keys Shadow</Label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <DialogFooter className="gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => {
                                setPrefs(DEFAULT_POS_PREFS);
                                if (typeof localStorage !== 'undefined') {
                                    localStorage.setItem(POS_PREFS_STORAGE_KEY, JSON.stringify(DEFAULT_POS_PREFS));
                                }
                            }}
                        >
                            Reset Defaults
                        </Button>
                        <ActionButton
                            type="button"
                            size="sm"
                            variant="confirm"
                            icon={<ZoloIcon name="check" />}
                            onClick={() => setCustomizeOpen(false)}
                        >
                            Done
                        </ActionButton>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
