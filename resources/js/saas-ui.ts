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

function esc(v: unknown): string {
    return String(v ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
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
            const res = await apiJson<{ data: { slug: string; status: string; verification_token?: string } }>('/api/v1/saas/singup', {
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
                const rows = Object.entries(sub.entitlements ?? {}).map(([k, spec]: [string, any]) => {
                    const val = spec.type === 'boolean' ? (spec.bool ? 'Enabled' : 'Disabled') : spec.type === 'unlimited' ? 'Unlimited' : `${usage[k] ?? 0} / ${spec.limit}`;
                    return `<div class="d-flex justify-content-between border-bottom py-1"><code>${esc(k)}</code><strong>${esc(val)}</strong></div>`;
                });
                entEl.innerHTML = rows.join('') || '<div class="text-muted">No entitlements defined.</div>';
            }

            const invEl = document.getElementById('sub-invoices-list');
            if (invEl) {
                invEl.innerHTML = (data.invoices ?? []).length === 0
                    ? '<div class="text-muted">No invoices issued yet.</div>'
                    : (data.invoices ?? [])
                        .map((i) => `<div class="d-flex justify-content-between border-bottom py-1"><code>${esc(i.invoice_number)}</code><span>${esc(i.currency_code)} ${(Number(i.total_minor) / 100).toFixed(2)} — <strong>${esc(i.status)}</strong></span></div>`)
                        .join('');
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
            if ((res.data ?? []).length === 0) {
                listEl.innerHTML = '<div class="text-muted">No devices paired for this outlet yet.</div>';
                return;
            }
            listEl.innerHTML = res.data
                .map((d) => `<div class="d-flex justify-content-between align-items-center border-bottom py-2">
                    <div><strong>${esc(d.device_name)}</strong> <span class="badge text-bg-secondary">${esc(d.device_type)}</span><div class="small text-muted"><code>${esc(d.device_uuid)}</code> — ${esc(d.status)}</div></div>
                    ${d.status === 'active' ? `<button type="button" class="btn btn-outline-danger btn-sm btn-revoke-device" data-uuid="${esc(d.device_uuid)}">Revoke</button>` : ''}
                </div>`)
                .join('');

            listEl.querySelectorAll<HTMLButtonElement>('.btn-revoke-device').forEach((btn) => {
                btn.addEventListener('click', async () => {
                    const uuid = btn.dataset.uuid;
                    if (!uuid) return;
                    await apiJson(`/api/v1/devices/${encodeURIComponent(uuid)}/revoke`, { method: 'POST', body: '{}' });
                    await loadDevices();
                });
            });
        } catch (err) {
            listEl.innerHTML = `<div class="text-danger">${esc(err instanceof Error ? err.message : 'Failed to load devices.')}</div>`;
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
                resultEl.innerHTML = `One-Time Pairing Code: <code>${esc(res.data.pairing_code)}</code> (expires ${esc(res.data.expires_at)})`;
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
