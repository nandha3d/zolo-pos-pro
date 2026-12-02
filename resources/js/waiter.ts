import './app';
import { apiRequest } from './lib/http';

export async function fetchWaiterNotifications(
    endpoint = '/api/v1/ir-api/get_notifications',
): Promise<unknown> {
    return apiRequest(endpoint, { method: 'POST', body: JSON.stringify({}) });
}

export async function collectWaiterNotification(notificationId: number): Promise<unknown> {
    return apiRequest('/api/v1/ir-api/collect_notification', {
        method: 'POST',
        body: JSON.stringify({ notification_id: notificationId }),
    });
}

if (typeof document !== 'undefined') {
    document.addEventListener('DOMContentLoaded', () => {
        const list = document.getElementById('waiter-notifications-list');
        if (!list) {
            return;
        }
        void fetchWaiterNotifications()
            .then((res) => {
                const rows = Array.isArray(res)
                    ? (res as Array<{ id?: number; notification?: string }>)
                    : ((res as { data?: Array<{ id?: number; notification?: string }> })?.data ?? []);
                list.replaceChildren();
                if (rows.length === 0) {
                    const item = document.createElement('div');
                    item.className = 'list-group-item text-muted';
                    item.textContent = 'No pending waiter notifications.';
                    list.appendChild(item);
                    return;
                }
                for (const row of rows) {
                    const item = document.createElement('div');
                    item.className = 'list-group-item d-flex justify-content-between align-items-center gap-2';
                    const text = document.createElement('span');
                    text.textContent = String(row.notification ?? 'Order Ready');
                    item.appendChild(text);

                    if (typeof row.id === 'number') {
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'btn z-btn z-btn--primary btn-sm';
                        btn.textContent = 'Collect';
                        btn.addEventListener('click', () => {
                            void collectWaiterNotification(row.id as number).then(() => item.remove());
                        });
                        item.appendChild(btn);
                    }
                    list.appendChild(item);
                }
            })
            .catch(() => {
                const item = document.createElement('div');
                item.className = 'list-group-item text-danger';
                item.textContent = 'Unable to load waiter notifications.';
                list.appendChild(item);
            });
    });
}
