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
                const rows = ((res as { data?: Array<{ id?: number; notification?: string }> })?.data ?? []);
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
                    item.className = 'list-group-item';
                    item.textContent = String(row.notification ?? 'Order Ready');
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
