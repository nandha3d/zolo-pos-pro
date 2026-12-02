import './app';
import { apiRequest } from './lib/http';

export async function pollBarOrders(
    endpoint = '/api/v1/kitchen/orders?station=bar',
    signal?: AbortSignal,
): Promise<unknown> {
    return apiRequest(endpoint, { method: 'GET', signal });
}
