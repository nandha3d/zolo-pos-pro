import './app';
import { apiRequest } from './lib/http';

export async function pollKitchenOrders(endpoint: string, signal?: AbortSignal): Promise<unknown> {
    return apiRequest(endpoint, { method: 'GET', signal });
}
