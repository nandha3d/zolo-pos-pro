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
