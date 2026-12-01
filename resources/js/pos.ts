import './app';
import { PosCart } from './pos/cart';
import {
    enqueueOfflineSale,
    exportPendingOperationsJson,
    getRemainingSyncPreview,
    replayPendingQueue,
} from './pos/sync-queue';
import type { ScopePartition } from './pos/offline-db';

export { PosCart, enqueueOfflineSale, exportPendingOperationsJson, getRemainingSyncPreview, replayPendingQueue };

export function initPosShell(scope: ScopePartition, syncEndpoint: string): void {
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

    void refreshBadge();
}
