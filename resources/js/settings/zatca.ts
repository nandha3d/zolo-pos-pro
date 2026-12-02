import { apiRequest } from '../lib/http';

export interface ZatcaStatusResponse {
    status: 'connected' | 'error';
    environment: 'sandbox' | 'simulation' | 'production';
    message?: string;
}

export async function checkZatcaConnection(endpoint: string): Promise<ZatcaStatusResponse> {
    return apiRequest<ZatcaStatusResponse>(endpoint, { method: 'GET' });
}

export function applyZatcaBadgeState(badge: HTMLElement, res: ZatcaStatusResponse): void {
    badge.classList.remove('bg-secondary', 'bg-success', 'bg-danger');
    badge.classList.add(res.status === 'connected' ? 'bg-success' : 'bg-danger');
    badge.setAttribute('data-environment', res.environment);
    const envLabel = res.environment.charAt(0).toUpperCase() + res.environment.slice(1);
    const statusLabel = res.status.charAt(0).toUpperCase() + res.status.slice(1);
    badge.textContent = `ZATCA Phase 2 (${envLabel}): ${statusLabel}`;
}
