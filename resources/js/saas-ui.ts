import { renderMutedText } from './design-system/dom';

function csrf(): string {
    return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
}

async function apiJson<T = Record<string, any>>(url: string, init: RequestInit = {}): Promise<T> {
    const res = await fetch(url, {
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrf(),
            ...(init.headers as Record<string, string> | undefined),
        },
        ...init,
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
        throw new Error(typeof data.message === 'string' ? data.message : `Request failed (${res.status})`);
    }
    return data as T;
}

function initSignup(): void {
    const signupForm = document.getElementById('merchant-signup-form') as HTMLFormElement | null;
    const verifyForm = document.getElementById('merchant-verify-form') as HTMLFormElement | null;
    const feedback = document.getElementById('signup-feedback');

    const showMsg = (msg: string, kind: 'success' | 'danger') => {
        if (!feedback) return;
        feedback.className = `alert alert-${kind}`;
        feedback.textContent = msg;
    };

    signupForm?.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const fd = new FormData(signupForm);
        try {
            const res = await apiJson<{ data: { slug: string; status: string } }>('/api/v1/saas/singup', {
                method: 'POST',
                body: JSON.stringify({
                    business_name: fd.get('business_name'),
                    full_name: fd.get('full_name'),
                    phone: fd.get('phone'),
                    email_address: fd.get('email_address'),
                    password: fd.get('password'),
                    saas_plan_id: Number(fd.get('saas_plan_id') || 0),
                }),
            });
            showMsg(`Workspace "${res.data.slug}" created (${res.data.status}). Confirm verification token below.`, 'success');
        } catch (err) {
            showMsg(err instanceof Error ? err.message : 'Signup failed.', 'danger');
        }
    });

    verifyForm?.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const fd = new FormData(verifyForm);
        try {
            const res = await apiJson<{ data: { slug: string; status: string } }>('/api/v1/saas/verify-email', {
                method: 'POST',
                body: JSON.stringify({ token: fd.get('token') }),
            });
            showMsg(`Workspace "${res.data.slug}" verified (${res.data.status}). You can now sign in.`, 'success');
        } catch (err) {
            showMsg(err instanceof Error ? err.message : 'Verification failed.', 'danger');
        }
    });
}

async function initSubscription(): Promise<void> {
    const page = document.getElementById('saas-subscription-page');
    if (!page) return;

    const load = async () => {
        try {
            const data = await apiJson<{ subscription: any; invoices: any[] }>('/api/v1/subscription');
            const sub = data.subscription ?? {};
            const nameEl = document.getElementById('sub-plan-name');
            const statusEl = document.getElementById('sub-status-badge');
            const periodEl = document.getElementById('sub-period-info');
            const restrictEl = document.getElementById('sub-restriction-alert');
            if (nameEl) nameEl.textContent = `${sub.plan_name ?? 'Plan'} (v${sub.plan_version ?? 1})`;
            if (statusEl) statusEl.textContent = String(sub.status ?? '-');
            if (periodEl) periodEl.textContent = `Period End: ${sub.current_period_end ?? 'N/A'} | Entitlement Rev: ${sub.entitlement_revision ?? 1}`;
            if (restrictEl && sub.restriction_reason) {
                restrictEl.textContent = String(sub.restriction_reason);
                restrictEl.classList.remove('d-none');
            }

            const entEl = document.getElementById('sub-entitlements-list');
            if (entEl) {
                const usage = sub.usage ?? {};
                const entries = Object.entries(sub.entitlements ?? {});
                if (entries.length === 0) {
                    renderMutedText(entEl, 'No entitlements defined.');
                } else {
                    const nodes = entries.map(([k, spec]: [string, any]) => {
                        const row = document.createElement('div');
                        row.className = 'd-flex justify-content-between border-bottom py-1';
                        const code = document.createElement('code');
                        code.textContent = k;
                        const strong = document.createElement('strong');
                        strong.textContent =
                            spec.type === 'boolean'
                                ? spec.bool
                                    ? 'Enabled'
                                    : 'Disabled'
                                : spec.type === 'unlimited'
                                    ? 'Unlimited'
                                    : `${usage[k] ?? 0} / ${spec.limit}`;
                        row.append(code, strong);
                        return row;
                    });
                    entEl.replaceChildren(...nodes);
                }
            }

            const invEl = document.getElementById('sub-invoices-list');
            if (invEl) {
                const invoices = data.invoices ?? [];
                if (invoices.length === 0) {
                    renderMutedText(invEl, 'No invoices issued yet.');
                } else {
                    const nodes = invoices.map((i) => {
                        const row = document.createElement('div');
                        row.className = 'd-flex justify-content-between border-bottom py-1';
                        const code = document.createElement('code');
                        code.textContent = String(i.invoice_number ?? '');
                        const span = document.createElement('span');
                        span.textContent = `${i.currency_code} ${(Number(i.total_minor) / 100).toFixed(2)} — ${i.status}`;
                        row.append(code, span);
                        return row;
                    });
                    invEl.replaceChildren(...nodes);
                }
            }
        } catch (err) {
            const nameEl = document.getElementById('sub-plan-name');
            if (nameEl) nameEl.textContent = err instanceof Error ? err.message : 'Unable to load subscription.';
        }
    };

    document.getElementById('btn-request-renewal')?.addEventListener('click', async () => {
        await apiJson('/api/v1/subscription/invoices/renewal', { method: 'POST' });
        await load();
    });

    await load();
}

async function initDevices(): Promise<void> {
    const page = document.getElementById('saas-devices-page');
    if (!page) return;

    const loadDevices = async () => {
        const listEl = document.getElementById('devices-list');
        if (!listEl) return;
        try {
            const res = await apiJson<{ data: any[] }>('/api/v1/devices');
            const items = res.data ?? [];
            if (items.length === 0) {
                renderMutedText(listEl, 'No devices paired for this outlet yet.');
                return;
            }
            const nodes = items.map((d) => {
                const row = document.createElement('div');
                row.className = 'd-flex justify-content-between align-items-center border-bottom py-2';
                const left = document.createElement('div');
                const title = document.createElement('strong');
                title.textContent = String(d.device_name ?? '');
                const badge = document.createElement('span');
                badge.className = 'badge z-badge--info ms-2';
                badge.textContent = String(d.device_type ?? '');
                const sub = document.createElement('div');
                sub.className = 'small text-muted';
                sub.textContent = `${String(d.device_uuid ?? '')} — ${String(d.status ?? '')}`;
                left.append(title, badge, sub);
                row.appendChild(left);

                if (d.status === 'active') {
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'btn z-btn z-btn--danger btn-sm';
                    btn.textContent = 'Revoke';
                    btn.addEventListener('click', async () => {
                        await apiJson(`/api/v1/devices/${encodeURIComponent(String(d.device_uuid))}/revoke`, {
                            method: 'POST',
                            body: '{}',
                        });
                        await loadDevices();
                    });
                    row.appendChild(btn);
                }
                return row;
            });
            listEl.replaceChildren(...nodes);
        } catch (err) {
            const errDiv = document.createElement('div');
            errDiv.className = 'text-danger';
            errDiv.textContent = err instanceof Error ? err.message : 'Failed to load devices.';
            listEl.replaceChildren(errDiv);
        }
    };

    const pairForm = document.getElementById('device-pair-form') as HTMLFormElement | null;
    pairForm?.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const fd = new FormData(pairForm);
        const resultEl = document.getElementById('pairing-result');
        try {
            const res = await apiJson<{ data: { pairing_code: string; expires_at: string } }>('/api/v1/devices/pair', {
                method: 'POST',
                body: JSON.stringify({
                    device_name: fd.get('device_name'),
                    device_type: fd.get('device_type'),
                }),
            });
            if (resultEl) {
                resultEl.className = 'alert alert-info mt-3';
                resultEl.textContent = `One-Time Pairing Code: ${res.data.pairing_code} (expires ${res.data.expires_at})`;
            }
            await loadDevices();
        } catch (err) {
            if (resultEl) {
                resultEl.className = 'alert alert-danger mt-3';
                resultEl.textContent = err instanceof Error ? err.message : 'Pairing failed.';
            }
        }
    });

    await loadDevices();
}

document.addEventListener('DOMContentLoaded', () => {
    initSignup();
    void initSubscription();
    void initDevices();
});
