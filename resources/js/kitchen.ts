import './app';
import { apiRequest } from './lib/http';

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
