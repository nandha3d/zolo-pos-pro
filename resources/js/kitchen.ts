import './app';
import { apiRequest } from './lib/http';
import { renderAlertNode } from './design-system/dom';

interface KitchenOrderItem {
    id: number;
    menu_name?: string;
    qty?: number;
    cooking_status?: string;
    menu_note?: string;
}

interface KitchenOrderEntry {
    order?: {
        id: number;
        sale_no?: string;
        order_type?: number;
    };
    sale_no?: string;
    items?: KitchenOrderItem[];
}

export async function pollKitchenOrders(
    endpoint = '/api/v1/kitchen/orders',
    signal?: AbortSignal,
): Promise<unknown> {
    return apiRequest(endpoint, { method: 'GET', signal });
}

export async function updateKitchenItemStatus(
    detailId: number,
    cookingStatus: 'New' | 'In Progress' | 'Done' | string,
): Promise<unknown> {
    return apiRequest(`/api/v1/kitchen/items/${detailId}/status`, {
        method: 'POST',
        body: JSON.stringify({ cooking_status: cookingStatus }),
    });
}

if (typeof document !== 'undefined') {
    document.addEventListener('DOMContentLoaded', () => {
        const grid = document.getElementById('kitchen-orders-grid');
        if (!grid) {
            return;
        }
        const renderOrders = (): void => {
            renderAlertNode(grid, 'info', 'Loading kitchen orders...', true);
            void pollKitchenOrders()
                .then((res) => {
                    const orders = ((res as { data?: KitchenOrderEntry[] })?.data ?? []);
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
                    for (const entry of orders) {
                        const saleNo = entry.order?.sale_no ?? entry.sale_no ?? '';
                        const col = document.createElement('div');
                        col.className = 'col-md-4';
                        const card = document.createElement('div');
                        card.className = 'card shadow-sm h-100';
                        const body = document.createElement('div');
                        body.className = 'card-body d-flex flex-column gap-2';

                        const header = document.createElement('div');
                        header.className = 'fw-bold';
                        header.textContent = `Order #${saleNo}`;
                        body.appendChild(header);

                        for (const item of entry.items ?? []) {
                            const row = document.createElement('div');
                            row.className = 'd-flex justify-content-between align-items-center border-top pt-2 gap-2';
                            const label = document.createElement('span');
                            label.className = 'small';
                            label.textContent = `${item.qty ?? 1}x ${item.menu_name ?? 'Item'} (${item.cooking_status ?? 'New'})`;

                            const actions = document.createElement('div');
                            actions.className = 'd-flex gap-1';

                            const startBtn = document.createElement('button');
                            startBtn.type = 'button';
                            startBtn.className = 'btn z-btn z-btn--secondary btn-sm';
                            startBtn.textContent = 'Start';
                            startBtn.addEventListener('click', () => {
                                void updateKitchenItemStatus(item.id, 'In Progress').then(renderOrders);
                            });

                            const doneBtn = document.createElement('button');
                            doneBtn.type = 'button';
                            doneBtn.className = 'btn z-btn z-btn--primary btn-sm';
                            doneBtn.textContent = 'Done';
                            doneBtn.addEventListener('click', () => {
                                void updateKitchenItemStatus(item.id, 'Done').then(renderOrders);
                            });

                            actions.append(startBtn, doneBtn);
                            row.append(label, actions);
                            body.appendChild(row);
                        }

                        card.appendChild(body);
                        col.appendChild(card);
                        grid.appendChild(col);
                    }
                })
                .catch(() => {
                    renderAlertNode(grid, 'danger', 'Unable to load kitchen orders.', true);
                });
        };

        renderOrders();
    });
}
