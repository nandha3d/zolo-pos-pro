import './app';
import { apiRequest } from './lib/http';
import { renderAlertNode } from './design-system/dom';

interface BarOrderEntry {
    order?: {
        id: number;
        sale_no?: string;
    };
    sale_no?: string;
    items?: Array<{
        id: number;
        menu_name?: string;
        qty?: number;
        cooking_status?: string;
    }>;
}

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
        const renderBar = (): void => {
            renderAlertNode(grid, 'info', 'Loading bar orders...', true);
            void pollBarOrders()
                .then((res) => {
                    const orders = ((res as { data?: BarOrderEntry[] })?.data ?? []);
                    grid.replaceChildren();
                    if (orders.length === 0) {
                        renderAlertNode(grid, 'secondary', 'No active bar orders.', true);
                        return;
                    }
                    for (const entry of orders) {
                        const saleNo = entry.order?.sale_no ?? entry.sale_no ?? '';
                        const col = document.createElement('div');
                        col.className = 'col-md-4';
                        const card = document.createElement('div');
                        card.className = 'card z-card p-3 d-flex flex-column gap-2';

                        const heading = document.createElement('div');
                        heading.className = 'fw-bold';
                        heading.textContent = `Bar Order #${saleNo}`;
                        card.appendChild(heading);

                        for (const item of entry.items ?? []) {
                            const row = document.createElement('div');
                            row.className = 'd-flex justify-content-between align-items-center border-top pt-2 gap-2';
                            const label = document.createElement('span');
                            label.className = 'small';
                            label.textContent = `${item.qty ?? 1}x ${item.menu_name ?? 'Drink'} (${item.cooking_status ?? 'New'})`;

                            const doneBtn = document.createElement('button');
                            doneBtn.type = 'button';
                            doneBtn.className = 'btn z-btn z-btn--primary btn-sm';
                            doneBtn.textContent = 'Ready';
                            doneBtn.addEventListener('click', () => {
                                void apiRequest(`/api/v1/kitchen/items/${item.id}/status`, {
                                    method: 'POST',
                                    body: JSON.stringify({ cooking_status: 'Done' }),
                                }).then(renderBar);
                            });

                            row.append(label, doneBtn);
                            card.appendChild(row);
                        }

                        col.appendChild(card);
                        grid.appendChild(col);
                    }
                })
                .catch(() => {
                    renderAlertNode(grid, 'danger', 'Unable to load bar orders.', true);
                });
        };

        renderBar();
    });
}
