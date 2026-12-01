import './app';
import { apiRequest } from './lib/http';

export async function fetchWaiterNotifications(endpoint: string): Promise<unknown> {
    return apiRequest(endpoint, { method: 'GET' });
}
