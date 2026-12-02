import './app';
import { apiRequest } from './lib/http';
import { renderAlertNode } from './design-system/dom';

export async function pollKitchenOrders(
    endpoint = '/api/v1/kitchen/orders',
    signal?: AbortSignal,
): Promise<unknown> {
    return apiRequest(endpoint, { method: 'GET', signal });
}

export async function updateKitchenItemStatus(
    detailId: number,
    status: string,
): Promise<unknown> {
    return apiRequest(`/api/v1/kitchen/items/${detailId}/status`, {
        method: 'POST',
        body: JSON.stringify({ status }),
    });
}

if (typeof document !== 'undefined') {
    document.addEventListener('DOMContentLoaded', () => {
        const grid = document.getElementById('kitchen-orders-grid');
        if (!grid) {
            return;
        }
        renderAlertNode(grid, 'info', 'Loading kitchen orders...', true);
        void pollKitchenOrders()
            .then((res) => {
                const orders = ((res as { data?: Array<{ sale_no?: string; order_status?: unknown }> })?.data ?? []);
                grid.replaceChildren();
                if (orders.length === 0) {
                    const col = document.createElement('div');
                    col.className = 'col-12';
                    const alert = document.createElement('div');
                    alert.className = 'alert alert-secondary mb-0';
                    alert.textContent = 'No active kitchen orders.';
                    col.appendChild(alert);
                    grid.appendChild(col);
                    return;
                }
                for (const order of orders) {
                    const col = document.createElement('div');
                    col.className = 'col-md-4';
                    const card = document.createElement('div');
                    card.className = 'card shadow-sm';
                    const body = document.createElement('div');
                    body.className = 'card-body';
                    body.textContent = `Order ${String(order.sale_no ?? '')}`;
                    card.appendChild(body);
                    col.appendChild(card);
                    grid.appendChild(col);
                }
            })
            .catch(() => {
                renderAlertNode(grid, 'danger', 'Unable to load kitchen orders.', true);
            });
    });
}
