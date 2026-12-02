import './app';
import { apiRequest } from './lib/http';
import { PosCart } from './pos/cart';
import {
    applyMenuSize,
    applyPosLayout,
    initMenuSizeFromStorage,
    initPosLayoutFromStorage,
    isValidMenuSize,
    isValidPosLayout,
    setActiveMobilePane,
    type MenuSize,
    type MobilePane,
} from './pos/layout-switcher';
import {
    enqueueOfflineSale,
    exportPendingOperationsJson,
    getRemainingSyncPreview,
    replayPendingQueue,
} from './pos/sync-queue';
import type { ScopePartition } from './pos/offline-db';

export const POS_API = {
    catalog: '/api/v1/pos/catalog',
    sales: '/api/v1/pos/sales',
    runningOrders: '/api/v1/pos/sync/running-orders',
    syncRunningOrders: '/api/v1/pos/sync/running-orders',
    holds: '/api/v1/pos/holds',
    kitchenCancel: '/api/v1/kitchen/orders',
    offlineSync: '/api/v1/pos/sync/offline-batch',
    registerStatus: '/api/v1/register/status',
    registerOpen: '/api/v1/register/open',
    registerClose: '/api/v1/register/close',
} as const;

export {
    PosCart,
    applyMenuSize,
    applyPosLayout,
    enqueueOfflineSale,
    exportPendingOperationsJson,
    getRemainingSyncPreview,
    initMenuSizeFromStorage,
    initPosLayoutFromStorage,
    replayPendingQueue,
    setActiveMobilePane,
};

interface CatalogMenu {
    id: number;
    code?: string;
    name: string;
    category_id: number;
    sale_price: number | string;
    product_type?: number | string;
    veg_item?: string;
    beverage_item?: string;
    is_combo?: number | string;
    alternative_name?: string;
}

function isBeverageMenu(menu: CatalogMenu): boolean {
    return menu.beverage_item === 'Beverage Yes' || menu.beverage_item === 'Bev Yes';
}

function isComboMenu(menu: CatalogMenu): boolean {
    return Number(menu.product_type ?? 1) === 2 || Number(menu.is_combo ?? 0) === 1;
}

interface CatalogCustomer {
    id: number;
    name: string;
}

interface CatalogTable {
    id: number;
    name: string;
}

interface RunningOrder {
    id: number;
    sale_no?: string;
    waiter_name?: string;
    table_name?: string;
    order_type?: number;
    total_payable?: number | string;
}

interface CatalogPayload {
    categories?: Array<{ id: number; category_name: string }>;
    food_menus?: CatalogMenu[];
    customers?: CatalogCustomer[];
    tables?: CatalogTable[];
}

export async function loadPosCatalog(): Promise<CatalogPayload> {
    const res = await apiRequest<{ data?: CatalogPayload } & CatalogPayload>(POS_API.catalog, { method: 'GET' });
    return res.data ?? res;
}

export function initPosShell(
    scope: ScopePartition,
    syncEndpoint: string = POS_API.offlineSync,
): void {
    const activeLayout = initPosLayoutFromStorage();
    initMenuSizeFromStorage();

    const layoutSelect = document.getElementById('pos-layout-select') as HTMLSelectElement | null;
    if (layoutSelect) {
        layoutSelect.value = activeLayout;
        layoutSelect.addEventListener('change', () => {
            if (isValidPosLayout(layoutSelect.value)) {
                applyPosLayout(layoutSelect.value);
            }
        });
    }

    document.querySelectorAll<HTMLButtonElement>('#pos-menu-size-bar button[data-menu-size-opt]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const next = btn.dataset.menuSizeOpt ?? '';
            if (isValidMenuSize(next)) {
                applyMenuSize(next as MenuSize);
            }
        });
    });

    document.getElementById('pos-fullscreen-btn')?.addEventListener('click', () => {
        if (!document.fullscreenElement) {
            void document.documentElement.requestFullscreen?.().catch(() => {});
        } else {
            void document.exitFullscreen?.().catch(() => {});
        }
    });

    document.querySelectorAll<HTMLButtonElement>('#pos-mobile-tabs button[data-pane]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const pane = btn.dataset.pane as MobilePane | undefined;
            if (pane) {
                setActiveMobilePane(pane);
            }
        });
    });

    const badge = document.getElementById('pos-sync-badge');
    const modalBody = document.getElementById('remaining-sync-table-body');
    if (!badge || !modalBody) {
        return;
    }

    const refreshBadge = async (): Promise<void> => {
        const rows = await getRemainingSyncPreview(scope);
        badge.textContent = String(rows.length);
        badge.setAttribute('data-pending-count', String(rows.length));
    };

    badge.addEventListener('click', async () => {
        const rows = await getRemainingSyncPreview(scope);
        modalBody.replaceChildren();
        for (const row of rows) {
            const tr = document.createElement('tr');
            const cells = [
                row.local_order_id,
                row.customer_name,
                row.order_type,
                row.total_payable.toFixed(2),
                row.status,
                row.last_error ?? '',
            ];
            for (const text of cells) {
                const td = document.createElement('td');
                td.textContent = text;
                tr.appendChild(td);
            }
            modalBody.appendChild(tr);
        }
    });

    const syncNowBtn = document.getElementById('pos-sync-now-btn');
    syncNowBtn?.addEventListener('click', async () => {
        await replayPendingQueue(scope, syncEndpoint);
        await refreshBadge();
    });

    const exportBtn = document.getElementById('pos-export-sync-btn');
    exportBtn?.addEventListener('click', async () => {
        const rows = await getRemainingSyncPreview(scope);
        const blob = new Blob([exportPendingOperationsJson(rows)], { type: 'application/json' });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = `zolo-pending-sync-${scope.deviceId}.json`;
        link.click();
        URL.revokeObjectURL(url);
    });

    void refreshBadge();
}

function mountPosWorkspace(): void {
    const root = document.getElementById('pos-app-root');
    if (!root) return;

    const scope: ScopePartition = {
        tenantId: root.dataset.companyId ?? '0',
        outletId: root.dataset.outletId ?? '0',
        deviceId: localStorage.getItem('zolo_device_id') ?? 'web-pos-1',
        userId: root.dataset.userId ?? 'anon',
    };
    initPosShell(scope);

    const canApplyDiscount = root.dataset.canApplyDiscount === '1';
    const cart = new PosCart({ allowDuplicateLines: false, permissions: { canApplyDiscount } });
    const menuGrid = document.getElementById('pos-menu-grid');
    const cartItemsEl = document.getElementById('pos-cart-items');
    const cartTotalEl = document.getElementById('pos-cart-total');
    const feedbackEl = document.getElementById('pos-order-feedback');
    const searchInput = document.getElementById('pos-menu-search') as HTMLInputElement | null;
    const runningSearchInput = document.getElementById('pos-running-search') as HTMLInputElement | null;
    const runningListEl = document.getElementById('pos-running-orders-list');
    const waiterSelect = document.getElementById('pos-waiter-select') as HTMLSelectElement | null;
    const customerSelect = document.getElementById('pos-customer-select') as HTMLSelectElement | null;
    const tableSelect = document.getElementById('pos-table-select') as HTMLSelectElement | null;

    let allMenus: CatalogMenu[] = [];
    let runningOrders: RunningOrder[] = [];
    let selectedRunningId: number | null = null;
    let selectedCategory = 'all';
    let activeQuickFilter: string | null = null;
    let selectedOrderType = 1;

    const renderRunningOrders = (): void => {
        if (!runningListEl) return;
        const term = (runningSearchInput?.value ?? '').trim().toLowerCase();
        const filtered = runningOrders.filter((ord) => {
            if (!term) return true;
            return (
                (ord.sale_no ?? '').toLowerCase().includes(term) ||
                (ord.waiter_name ?? '').toLowerCase().includes(term) ||
                (ord.table_name ?? '').toLowerCase().includes(term)
            );
        });

        runningListEl.replaceChildren();
        if (filtered.length === 0) {
            const p = document.createElement('p');
            p.className = 'text-muted small mb-0';
            p.textContent = 'No active running orders.';
            runningListEl.appendChild(p);
            return;
        }

        for (const ord of filtered) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'pos-running-item';
            btn.dataset.selected = selectedRunningId === ord.id ? 'true' : 'false';

            const top = document.createElement('div');
            top.className = 'd-flex justify-content-between fw-semibold small';
            const title = document.createElement('span');
            title.textContent = ord.table_name || `Order #${ord.sale_no ?? ord.id}`;
            const num = document.createElement('span');
            num.className = 'pos-mono-value';
            num.textContent = Number(ord.total_payable ?? 0).toFixed(2);
            top.append(title, num);

            const sub = document.createElement('div');
            sub.className = 'small text-muted';
            sub.textContent = ord.waiter_name ? `Waiter: ${ord.waiter_name}` : `#${ord.sale_no ?? ord.id}`;

            btn.append(top, sub);
            btn.addEventListener('click', () => {
                selectedRunningId = ord.id;
                renderRunningOrders();
            });
            runningListEl.appendChild(btn);
        }
    };

    const renderCart = (): void => {
        if (!cartItemsEl || !cartTotalEl) return;
        const items = cart.getItems();
        cartItemsEl.replaceChildren();
        let subtotal = 0;

        if (items.length === 0) {
            const p = document.createElement('p');
            p.className = 'text-muted small mb-0';
            p.textContent = 'Select items from the menu to begin.';
            cartItemsEl.appendChild(p);
            cartTotalEl.textContent = '0.00';
            return;
        }

        for (const item of items) {
            const grossTotal = item.unit_price * item.qty;
            const disc =
                item.discount_type === 'percent'
                    ? (grossTotal * item.discount_value) / 100
                    : item.discount_value;
            const lineTotal = Math.max(0, grossTotal - disc);
            subtotal += lineTotal;
            const row = document.createElement('div');
            row.className = 'pos-cart-row border-bottom py-2';
            row.dataset.rowUid = item.row_uid;

            const label = document.createElement('span');
            label.className = 'text-truncate fw-medium';
            label.textContent = item.name;

            const unit = document.createElement('span');
            unit.className = 'text-end small pos-mono-value';
            unit.textContent = item.unit_price.toFixed(2);

            const qtyGroup = document.createElement('div');
            qtyGroup.className = 'pos-cart-qty-group';

            const minusBtn = document.createElement('button');
            minusBtn.type = 'button';
            minusBtn.className = 'btn z-btn z-btn--quiet btn-sm px-2 py-0';
            minusBtn.textContent = '-';
            minusBtn.setAttribute('aria-label', `Decrease ${item.name}`);
            minusBtn.addEventListener('click', () => {
                if (item.qty <= 1) {
                    cart.removeItem(item.row_uid);
                } else {
                    cart.addItem({ menu_id: item.menu_id, name: item.name, unit_price: item.unit_price, qty: -1 });
                }
                renderCart();
            });

            const qtyVal = document.createElement('span');
            qtyVal.className = 'small fw-semibold px-1';
            qtyVal.textContent = String(item.qty);

            const plusBtn = document.createElement('button');
            plusBtn.type = 'button';
            plusBtn.className = 'btn z-btn z-btn--quiet btn-sm px-2 py-0';
            plusBtn.textContent = '+';
            plusBtn.setAttribute('aria-label', `Increase ${item.name}`);
            plusBtn.addEventListener('click', () => {
                cart.addItem({ menu_id: item.menu_id, name: item.name, unit_price: item.unit_price, qty: 1 });
                renderCart();
            });

            qtyGroup.append(minusBtn, qtyVal, plusBtn);

            const price = document.createElement('span');
            price.className = 'text-end fw-semibold pos-mono-value';
            price.textContent = lineTotal.toFixed(2);

            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'btn z-btn z-btn--danger btn-sm py-0 px-2';
            removeBtn.textContent = '×';
            removeBtn.setAttribute('aria-label', `Remove ${item.name}`);
            removeBtn.addEventListener('click', () => {
                cart.removeItem(item.row_uid);
                renderCart();
            });

            row.append(label, unit, qtyGroup, price, removeBtn);
            cartItemsEl.appendChild(row);
        }
        cartTotalEl.textContent = subtotal.toFixed(2);
    };

    const renderMenus = (): void => {
        if (!menuGrid) return;
        const term = (searchInput?.value ?? '').trim().toLowerCase();
        const filtered = allMenus.filter((m) => {
            const catOk = selectedCategory === 'all' || String(m.category_id) === selectedCategory;
            const termOk = !term || m.name.toLowerCase().includes(term) || (m.code ?? '').toLowerCase().includes(term);
            let quickOk = true;
            if (activeQuickFilter === 'veg') quickOk = m.veg_item === 'Veg Yes';
            else if (activeQuickFilter === 'bev') quickOk = isBeverageMenu(m);
            else if (activeQuickFilter === 'combo') quickOk = isComboMenu(m);
            return catOk && termOk && quickOk;
        });

        menuGrid.replaceChildren();
        if (filtered.length === 0) {
            const empty = document.createElement('p');
            empty.className = 'text-muted small mb-0';
            empty.textContent = allMenus.length === 0 ? 'No menu items configured for this outlet yet.' : 'No matching items.';
            menuGrid.appendChild(empty);
            return;
        }

        for (const menu of filtered) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'btn z-btn z-btn--quiet pos-menu-item-btn';
            btn.dataset.menuId = String(menu.id);

            const meta = document.createElement('div');
            meta.className = 'pos-menu-meta';

            const codeSpan = document.createElement('span');
            codeSpan.textContent = menu.code ? `#${menu.code}` : `#M${menu.id}`;

            const badge = document.createElement('span');
            badge.className = 'badge z-badge--info';
            badge.textContent =
                isComboMenu(menu)
                    ? 'COMBO'
                    : isBeverageMenu(menu)
                      ? 'BEV'
                      : menu.veg_item === 'Veg Yes'
                        ? 'VEG'
                        : 'ITEM';

            meta.append(codeSpan, badge);

            const title = document.createElement('div');
            title.className = 'fw-semibold text-truncate';
            title.textContent = menu.name;

            const price = document.createElement('div');
            price.className = 'pos-menu-price';
            price.textContent = Number(menu.sale_price).toFixed(2);

            btn.append(meta, title, price);
            btn.addEventListener('click', () => {
                cart.addItem({
                    menu_id: menu.id,
                    name: menu.name,
                    unit_price: Number(menu.sale_price),
                });
                renderCart();
            });
            menuGrid.appendChild(btn);
        }
    };

    const fetchRunningOrders = (): void => {
        void apiRequest<{ data?: RunningOrder[] }>(POS_API.syncRunningOrders, { method: 'GET' })
            .then((res) => {
                runningOrders = Array.isArray(res.data) ? res.data : [];
                renderRunningOrders();
            })
            .catch(() => {
                runningOrders = [];
                renderRunningOrders();
            });
    };

    document.getElementById('pos-refresh-orders-btn')?.addEventListener('click', fetchRunningOrders);
    runningSearchInput?.addEventListener('input', renderRunningOrders);

    document.getElementById('pos-clear-cart-btn')?.addEventListener('click', () => {
        cart.clear();
        renderCart();
    });

    searchInput?.addEventListener('input', renderMenus);

    document.querySelectorAll<HTMLButtonElement>('#pos-category-tabs button[data-category-id]').forEach((tab) => {
        tab.addEventListener('click', () => {
            selectedCategory = tab.dataset.categoryId ?? 'all';
            document.querySelectorAll<HTMLButtonElement>('#pos-category-tabs button[data-category-id]').forEach((b) => {
                const active = b === tab;
                b.classList.toggle('z-btn--primary', active);
                b.classList.toggle('z-btn--quiet', !active);
            });
            renderMenus();
        });
    });

    document.querySelectorAll<HTMLButtonElement>('#pos-quick-filters button[data-quick-filter]').forEach((chip) => {
        chip.addEventListener('click', () => {
            const key = chip.dataset.quickFilter ?? null;
            activeQuickFilter = activeQuickFilter === key ? null : key;
            document.querySelectorAll<HTMLButtonElement>('#pos-quick-filters button[data-quick-filter]').forEach((b) => {
                const active = b.dataset.quickFilter === activeQuickFilter;
                b.classList.toggle('z-btn--secondary', active);
                b.classList.toggle('z-btn--quiet', !active);
                b.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
            renderMenus();
        });
    });

    document.querySelectorAll<HTMLButtonElement>('button[data-order-type]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const rawType = Number(btn.dataset.orderType ?? '1') || 1;
            selectedOrderType = rawType === 4 ? 1 : rawType;
            document.querySelectorAll<HTMLButtonElement>('button[data-order-type]').forEach((b) => {
                const active = b === btn;
                b.classList.toggle('z-btn--primary', active);
                b.classList.toggle('z-btn--quiet', !active);
                b.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
        });
    });

    const setFeedback = (tone: 'success' | 'danger' | 'info' | 'warning', text: string): void => {
        if (!feedbackEl) return;
        feedbackEl.className = `px-2 py-1 small text-${tone}`;
        feedbackEl.textContent = text;
    };

    const selectedRunningOrder = (): RunningOrder | undefined =>
        runningOrders.find((o) => o.id === selectedRunningId) ?? runningOrders[0];

    const payBtn = document.querySelector<HTMLButtonElement>('#pos-pay-btn');
    document.getElementById('pos-quick-cash-btn')?.addEventListener('click', () => payBtn?.click());
    document.getElementById('pos-quick-card-btn')?.addEventListener('click', () => payBtn?.click());
    document.getElementById('pos-quick-invoice-btn')?.addEventListener('click', () => payBtn?.click());
    document.getElementById('pos-quick-drawer-btn')?.addEventListener('click', () => {
        setFeedback('info', 'Print Bridge drawer kick requires paired hardware device on /devices.');
    });
    document.getElementById('pos-quick-split-btn')?.addEventListener('click', () => {
        const ord = selectedRunningOrder();
        setFeedback(
            ord ? 'info' : 'warning',
            ord ? `Split Bill ready for order #${ord.sale_no ?? ord.id}.` : 'Select a running order to split.',
        );
    });
    document.getElementById('pos-discount-btn')?.addEventListener('click', () => {
        const first = cart.getItems()[0];
        if (!first) {
            setFeedback('warning', 'Add items to cart before applying a discount.');
            return;
        }
        try {
            cart.applyItemDiscount(first.row_uid, 'percent', 10);
            renderCart();
            setFeedback('success', `Applied 10% item discount on ${first.name}.`);
        } catch (error) {
            setFeedback('danger', error instanceof Error ? error.message : 'Unable to apply discount.');
        }
    });

    document.getElementById('pos-hold-btn')?.addEventListener('click', async () => {
        const items = cart.getItems();
        if (items.length === 0) {
            setFeedback('warning', 'Add items before saving a draft hold.');
            return;
        }
        try {
            await apiRequest(POS_API.holds, {
                method: 'POST',
                idempotencyKey: crypto.randomUUID(),
                deviceId: scope.deviceId,
                body: JSON.stringify({
                    order_type: selectedOrderType,
                    customer_id: customerSelect?.value ? Number(customerSelect.value) : null,
                    table_id: tableSelect?.value ? Number(tableSelect.value) : null,
                    items: items.map((i) => ({ food_menu_id: i.menu_id, qty: i.qty })),
                }),
            });
            cart.clear();
            renderCart();
            setFeedback('success', 'Draft order placed on hold.');
            fetchRunningOrders();
        } catch (error) {
            setFeedback('danger', error instanceof Error ? error.message : 'Unable to save draft hold.');
        }
    });

    document.getElementById('pos-order-details-btn')?.addEventListener('click', () => {
        const ord = selectedRunningOrder();
        if (!ord) {
            setFeedback('warning', 'Select a running order first.');
            return;
        }
        selectedRunningId = ord.id;
        setFeedback('info', `Order #${ord.sale_no ?? ord.id} — Total ${Number(ord.total_payable ?? 0).toFixed(2)}`);
    });

    document.getElementById('pos-modify-order-btn')?.addEventListener('click', () => {
        const ord = selectedRunningOrder();
        if (!ord) {
            setFeedback('warning', 'Select a running order to modify.');
            return;
        }
        selectedRunningId = ord.id;
        setFeedback('info', `Modifying running order #${ord.sale_no ?? ord.id}. Add items and place update.`);
    });

    document.getElementById('pos-reprint-kot-btn')?.addEventListener('click', async () => {
        const ord = selectedRunningOrder();
        if (!ord) {
            setFeedback('warning', 'Select a running order to re-print.');
            return;
        }
        try {
            await apiRequest(`/api/v1/pos/sales/${ord.id}/reprint`, {
                method: 'POST',
                body: JSON.stringify({ reason: 'POS operator reprint request' }),
            });
            setFeedback('success', `Reprint queued for #${ord.sale_no ?? ord.id}.`);
        } catch (error) {
            setFeedback('danger', error instanceof Error ? error.message : 'Unable to queue reprint.');
        }
    });

    const handleInvoicePreview = async (triggerPrint: boolean): Promise<void> => {
        const ord = selectedRunningOrder();
        if (!ord) {
            setFeedback('warning', 'Select a running order first.');
            return;
        }
        try {
            const res = await apiRequest<{ data?: { sale_no?: string; total_payable?: string } }>(`/api/v1/pos/sales/${ord.id}/invoice`, {
                method: 'GET',
            });
            setFeedback('success', `Invoice ready: #${res.data?.sale_no ?? ord.sale_no ?? ord.id}`);
            if (triggerPrint && typeof window !== 'undefined' && typeof window.print === 'function') {
                window.print();
            }
        } catch (error) {
            setFeedback('danger', error instanceof Error ? error.message : 'Invoice unavailable for running order.');
        }
    };

    document.getElementById('pos-invoice-order-btn')?.addEventListener('click', () => void handleInvoicePreview(false));
    document.getElementById('pos-bill-order-btn')?.addEventListener('click', () => void handleInvoicePreview(true));

    document.getElementById('pos-cancel-order-btn')?.addEventListener('click', async () => {
        const ord = selectedRunningOrder();
        if (!ord) {
            setFeedback('warning', 'Select a running order to cancel.');
            return;
        }
        try {
            await apiRequest(`${POS_API.kitchenCancel}/${ord.id}/cancel`, {
                method: 'POST',
                body: JSON.stringify({ reason: 'Cancelled from POS terminal' }),
            });
            selectedRunningId = null;
            fetchRunningOrders();
            setFeedback('success', `Order #${ord.sale_no ?? ord.id} cancelled.`);
        } catch (error) {
            setFeedback('danger', error instanceof Error ? error.message : 'Unable to cancel order.');
        }
    });

    let onlineAttempt: { id: string; body: string } | undefined;
    payBtn?.addEventListener('click', async () => {
        const items = cart.getItems();
        if (items.length === 0 || !feedbackEl || payBtn.disabled) return;
        const payload = {
            order_type: selectedOrderType,
            waiter_id: waiterSelect?.value ? Number(waiterSelect.value) : null,
            customer_id: customerSelect?.value ? Number(customerSelect.value) : null,
            table_id: tableSelect?.value ? Number(tableSelect.value) : null,
            counter_id: Number(root.dataset.counterId) || undefined,
            items: items.map((item) => ({
                food_menu_id: item.menu_id,
                qty: item.qty,
                menu_discount_value: item.discount_value > 0 ? String(item.discount_value) : undefined,
                discount_type: item.discount_value > 0 ? (item.discount_type === 'percent' ? 'percentage' : 'fixed') : undefined,
                menu_note: item.note,
                modifiers: item.modifiers.map((modifier) => modifier.id),
            })),
        };
        const body = JSON.stringify(payload);
        payBtn.disabled = true;
        try {
            if (navigator.onLine) {
                const attempt = onlineAttempt?.body === body ? onlineAttempt : { id: crypto.randomUUID(), body };
                onlineAttempt = attempt;
                const response = await apiRequest<{ data: { sale_no: string } }>(POS_API.sales, {
                    method: 'POST',
                    idempotencyKey: attempt.id,
                    deviceId: scope.deviceId,
                    body: JSON.stringify({ ...payload, client_operation_id: attempt.id }),
                });
                feedbackEl.className = 'px-2 py-1 small text-success';
                feedbackEl.textContent = 'Sale finalized: ' + response.data.sale_no;
                onlineAttempt = undefined;
                fetchRunningOrders();
            } else {
                if (onlineAttempt?.body === body) {
                    feedbackEl.textContent = 'Reconnect to verify the outcome of this sale.';
                    return;
                }
                const pending = await enqueueOfflineSale(scope, 'OFF-' + Date.now(), payload);
                const badge = document.getElementById('pos-sync-badge');
                const rows = await getRemainingSyncPreview(scope);
                badge?.setAttribute('data-pending-count', String(rows.length));
                if (badge) badge.textContent = String(rows.length);
                feedbackEl.className = 'px-2 py-1 small text-warning';
                feedbackEl.textContent = 'Queued offline for sync. ' + pending.local_order_id;
            }
            cart.clear();
            renderCart();
        } catch (error) {
            feedbackEl.className = 'px-2 py-1 small text-danger';
            feedbackEl.textContent = error instanceof Error ? error.message : 'Unable to record sale.';
        } finally {
            payBtn.disabled = false;
        }
    });

    fetchRunningOrders();

    void loadPosCatalog()
        .then((catalog) => {
            allMenus = catalog.food_menus ?? [];
            if (customerSelect && Array.isArray(catalog.customers) && customerSelect.options.length <= 1) {
                for (const cust of catalog.customers) {
                    const opt = document.createElement('option');
                    opt.value = String(cust.id);
                    opt.textContent = cust.name;
                    customerSelect.appendChild(opt);
                }
            }
            if (tableSelect && Array.isArray(catalog.tables) && tableSelect.options.length <= 1) {
                for (const tbl of catalog.tables) {
                    const opt = document.createElement('option');
                    opt.value = String(tbl.id);
                    opt.textContent = tbl.name;
                    tableSelect.appendChild(opt);
                }
            }
            renderMenus();
        })
        .catch(() => {
            if (feedbackEl) {
                feedbackEl.className = 'px-2 py-1 small text-danger';
                feedbackEl.textContent = 'Unable to load POS catalog.';
            }
        });
}

if (typeof document !== 'undefined') {
    document.addEventListener('DOMContentLoaded', mountPosWorkspace);
}
