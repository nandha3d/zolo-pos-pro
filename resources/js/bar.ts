import './app';
import { apiRequest } from './lib/http';
import { renderAlertNode } from './design-system/dom';

export async function pollBarOrders(
    endpoint = '/api/v1/kitchen/orders?station=bar',
    signal?: AbortSignal,
): Promise<unknown> {
    return apiRequest(endpoint, { method: 'GET', signal });
}

if (typeof document !== 'undefined') {
    document.addEventListener('DOMContentLoaded', () => {
        const grid = document.getElementById('bar-orders-grid');
        if (!grid) {
            return;
        }
        renderAlertNode(grid, 'info', 'Loading bar orders...', true);
        void pollBarOrders()
            .then((res) => {
                const orders = ((res as { data?: Array<{ sale_no?: string }> })?.data ?? []);
                grid.replaceChildren();
                if (orders.length === 0) {
                    renderAlertNode(grid, 'secondary', 'No active bar orders.', true);
                    return;
                }
                for (const order of orders) {
                    const col = document.createElement('div');
                    col.className = 'col-md-4';
                    const card = document.createElement('div');
                    card.className = 'card z-card p-3';
                    card.textContent = `Bar Order ${String(order.sale_no ?? '')}`;
                    col.appendChild(card);
                    grid.appendChild(col);
                }
            })
            .catch(() => {
                renderAlertNode(grid, 'danger', 'Unable to load bar orders.', true);
            });
    });
}
