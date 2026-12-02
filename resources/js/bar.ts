import './app';
import { apiRequest } from './lib/http';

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
        grid.innerHTML = '<div class="col-12"><div class="alert alert-info mb-0">Loading bar orders...</div></div>';
        void pollBarOrders()
            .then((res) => {
                const orders = ((res as { data?: Array<{ sale_no?: string }> })?.data ?? []);
                grid.replaceChildren();
                if (orders.length === 0) {
                    grid.innerHTML = '<div class="col-12"><div class="alert alert-secondary mb-0">No active bar orders.</div></div>';
                    return;
                }
                for (const order of orders) {
                    const col = document.createElement('div');
                    col.className = 'col-md-4';
                    const card = document.createElement('div');
                    card.className = 'card shadow-sm p-3';
                    card.textContent = `Bar Order ${String(order.sale_no ?? '')}`;
                    col.appendChild(card);
                    grid.appendChild(col);
                }
            })
            .catch(() => {
                grid.innerHTML = '<div class="col-12"><div class="alert alert-danger mb-0">Unable to load bar orders.</div></div>';
            });
    });
}
