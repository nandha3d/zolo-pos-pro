import './app';
import { apiRequest } from './lib/http';

export async function pollBarOrders(endpoint: string, signal?: AbortSignal): Promise<unknown> {
    return apiRequest(endpoint, { method: 'GET', signal });
}
