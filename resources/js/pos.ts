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

export async function loadPosCatalog(): Promise<unknown> {
    return apiRequest(POS_API.catalog, { method: 'GET' });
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

if (typeof document !== 'undefined') {
    document.addEventListener('DOMContentLoaded', () => {
        const root = document.getElementById('pos-app-root');
        if (!root) return;
        const scope: ScopePartition = {
            tenantId: root.dataset.companyId ?? '0',
            outletId: root.dataset.outletId ?? '0',
            deviceId: root.dataset.userId ?? 'pos-1',
        };
        initPosShell(scope);
    });
}
