import './app';
import { apiRequest } from './lib/http';
import { PosCart } from './pos/cart';
import {
    applyPosLayout,
    initPosLayoutFromStorage,
    isValidPosLayout,
    setActiveMobilePane,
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
    runningOrders: '/api/v1/pos/running-orders',
    holds: '/api/v1/pos/holds',
    offlineSync: '/api/v1/pos/sync/offline-batch',
    registerStatus: '/api/v1/register/status',
    registerOpen: '/api/v1/register/open',
    registerClose: '/api/v1/register/close',
} as const;

export {
    PosCart,
    applyPosLayout,
    enqueueOfflineSale,
    exportPendingOperationsJson,
    getRemainingSyncPreview,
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
}

interface CatalogPayload {
    categories?: Array<{ id: number; category_name: string }>;
    food_menus?: CatalogMenu[];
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
    const layoutSelect = document.getElementById('pos-layout-select') as HTMLSelectElement | null;
    if (layoutSelect) {
        layoutSelect.value = activeLayout;
        layoutSelect.addEventListener('change', () => {
            if (isValidPosLayout(layoutSelect.value)) {
                applyPosLayout(layoutSelect.value);
            }
        });
    }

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

    let allMenus: CatalogMenu[] = [];
    let selectedCategory = 'all';
    let selectedOrderType = 1;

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
            const lineTotal = item.unit_price * item.qty;
            subtotal += lineTotal;
            const row = document.createElement('div');
            row.className = 'pos-cart-row border-bottom py-1';
            row.dataset.rowUid = item.row_uid;

            const label = document.createElement('span');
            label.className = 'text-truncate';
            label.textContent = `${item.name} × ${item.qty}`;

            const price = document.createElement('span');
            price.className = 'fw-semibold';
            price.textContent = lineTotal.toFixed(2);

            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'btn z-btn z-btn--danger btn-sm py-0 px-2';
            removeBtn.textContent = '×';
            removeBtn.addEventListener('click', () => {
                cart.removeItem(item.row_uid);
                renderCart();
            });

            row.append(label, price, removeBtn);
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
            return catOk && termOk;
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
            btn.className = 'btn z-btn z-btn--quiet text-start p-2 pos-menu-item-btn';
            btn.dataset.menuId = String(menu.id);

            const title = document.createElement('div');
            title.className = 'fw-semibold text-truncate';
            title.textContent = menu.name;

            const price = document.createElement('div');
            price.className = 'small text-muted';
            price.textContent = Number(menu.sale_price).toFixed(2);

            btn.append(title, price);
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

    document.getElementById('pos-clear-cart-btn')?.addEventListener('click', () => {
        cart.clear();
        renderCart();
    });

    searchInput?.addEventListener('input', renderMenus);

    document.querySelectorAll<HTMLButtonElement>('#pos-category-tabs button[data-category-id]').forEach((tab) => {
        tab.addEventListener('click', () => {
            selectedCategory = tab.dataset.categoryId ?? 'all';
            renderMenus();
        });
    });

    document.querySelectorAll<HTMLButtonElement>('button[data-order-type]').forEach((btn) => {
        btn.addEventListener('click', () => {
            selectedOrderType = Number(btn.dataset.orderType ?? '1') || 1;
            document.querySelectorAll<HTMLButtonElement>('button[data-order-type]').forEach((b) => {
                b.classList.toggle('z-btn--primary', b === btn);
                b.classList.toggle('z-btn--quiet', b !== btn);
            });
        });
    });

    const payBtn = document.getElementById('pos-pay-btn');
    document.getElementById('pos-quick-cash-btn')?.addEventListener('click', () => payBtn?.click());

    payBtn?.addEventListener('click', async () => {
        const items = cart.getItems();
        if (items.length === 0 || !feedbackEl) return;
        const opId = crypto.randomUUID();
        const payload = {
            client_operation_id: opId,
            order_type: selectedOrderType,
            payment_method_id: 1,
            paid_amount: items.reduce((sum, i) => sum + i.unit_price * i.qty, 0),
            items: items.map((i) => ({
                food_menu_id: i.menu_id,
                qty: i.qty,
                menu_note: i.note,
                modifiers: i.modifiers.map((m) => m.id),
            })),
        };

        try {
            const res = await apiRequest<{ data?: { sale_no?: string } }>(POS_API.sales, {
                method: 'POST',
                idempotencyKey: opId,
                deviceId: scope.deviceId,
                body: JSON.stringify(payload),
            });
            feedbackEl.className = 'px-2 py-1 small text-success';
            feedbackEl.textContent = `Sale finalized: ${res.data?.sale_no ?? 'OK'}`;
            cart.clear();
            renderCart();
        } catch {
            await enqueueOfflineSale(scope, `OFF-${Date.now()}`, {
                ...payload,
                total_payable: payload.paid_amount,
            });
            const badge = document.getElementById('pos-sync-badge');
            const rows = await getRemainingSyncPreview(scope);
            if (badge) {
                badge.textContent = String(rows.length);
                badge.setAttribute('data-pending-count', String(rows.length));
            }
            feedbackEl.className = 'px-2 py-1 small text-warning';
            feedbackEl.textContent = 'Queued offline for sync.';
            cart.clear();
            renderCart();
        }
    });

    void loadPosCatalog()
        .then((catalog) => {
            allMenus = catalog.food_menus ?? [];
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
