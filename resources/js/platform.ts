function csrfHeader(): string {
    return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
}

async function platformJson<T = Record<string, unknown>>(url: string, init: RequestInit = {}): Promise<T> {
    const res = await fetch(url, {
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfHeader(),
            ...(init.headers as Record<string, string> | undefined),
        },
        ...init,
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
        const msg = typeof data.message === 'string' ? data.message : `Request failed (${res.status})`;
        throw new Error(msg);
    }
    return data as T;
}

function escapeHtml(value: unknown): string {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function initLogin(): void {
    const form = document.getElementById('platform-login-form') as HTMLFormElement | null;
    if (!form) return;
    const alertEl = document.getElementById('platform-auth-alert');

    form.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        alertEl?.classList.add('d-none');
        const fd = new FormData(form);
        try {
            await platformJson('/platform/api/v1/auth/login', {
                method: 'POST',
                body: JSON.stringify({
                    email: String(fd.get('email') ?? ''),
                    password: String(fd.get('password') ?? ''),
                }),
            });
            window.location.href = '/platform/mfa';
        } catch (err) {
            if (alertEl) {
                alertEl.textContent = err instanceof Error ? err.message : 'Sign-in failed.';
                alertEl.classList.remove('d-none');
            }
        }
    });
}

function initMfa(): void {
    const form = document.getElementById('platform-mfa-form') as HTMLFormElement | null;
    if (!form) return;
    const alertEl = document.getElementById('platform-mfa-alert');

    form.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        alertEl?.classList.add('d-none');
        const fd = new FormData(form);
        try {
            await platformJson('/platform/api/v1/auth/mfa/verify', {
                method: 'POST',
                body: JSON.stringify({ code: String(fd.get('code') ?? '') }),
            });
            window.location.href = '/platform';
        } catch (err) {
            if (alertEl) {
                alertEl.textContent = err instanceof Error ? err.message : 'MFA verification failed.';
                alertEl.classList.remove('d-none');
            }
        }
    });
}

function renderOverview(data: Record<string, any>): string {
    const statuses = data.subscriptions_by_status ?? {};
    const statusBadges = Object.entries(statuses)
        .map(([k, v]) => `<span class="badge text-bg-secondary me-1">${escapeHtml(k)}: ${escapeHtml(v)}</span>`)
        .join('') || '<span class="text-muted">No subscriptions yet</span>';

    return `
        <div class="row g-3">
            <div class="col-md-3"><div class="card"><div class="card-body"><div class="small text-muted">Total Tenants</div><div class="h3 mb-0">${escapeHtml(data.tenants_total)}</div></div></div></div>
            <div class="col-md-3"><div class="card"><div class="card-body"><div class="small text-muted">Outlets</div><div class="h3 mb-0">${escapeHtml(data.outlets_total)}</div></div></div></div>
            <div class="col-md-3"><div class="card"><div class="card-body"><div class="small text-muted">Active / Revoked Devices</div><div class="h3 mb-0">${escapeHtml(data.devices?.active ?? 0)} / ${escapeHtml(data.devices?.revoked ?? 0)}</div></div></div></div>
            <div class="col-md-3"><div class="card"><div class="card-body"><div class="small text-muted">Pending Approvals</div><div class="h3 mb-0">${escapeHtml(data.pending_approvals)}</div></div></div></div>
            <div class="col-12"><div class="card"><div class="card-body"><div class="fw-semibold mb-2">Subscription Breakdown &amp; Queue Health</div><div>${statusBadges}</div><div class="small text-muted mt-2">Failed SaaS Payments: ${escapeHtml(data.failed_saas_payments)} | Webhook Failures: ${escapeHtml(data.webhook_failures)} | Pending Jobs: ${escapeHtml(data.queue?.pending_jobs ?? 0)} | Failed Jobs: ${escapeHtml(data.queue?.failed_jobs ?? 0)}</div></div></div></div>
        </div>
    `;
}

function renderTable(headers: string[], rows: string[][], emptyMsg = 'No records found.'): string {
    if (rows.length === 0) {
        return `<div class="alert alert-light border">${escapeHtml(emptyMsg)}</div>`;
    }
    const ths = headers.map((h) => `<th>${escapeHtml(h)}</th>`).join('');
    const trs = rows.map((cols) => `<tr>${cols.map((c) => `<td>${c}</td>`).join('')}</tr>`).join('');
    return `<div class="table-responsive"><table class="table table-sm table-striped bg-white border"><thead><tr>${ths}</tr></thead><tbody>${trs}</tbody></table></div>`;
}

async function loadTab(tab: string): Promise<void> {
    const contentEl = document.getElementById('platform-tab-content');
    if (!contentEl) return;
    contentEl.innerHTML = '<div class="text-muted">Loading...</div>';

    try {
        if (tab === 'overview') {
            const data = await platformJson('/platform/api/v1/dashboard');
            contentEl.innerHTML = renderOverview(data);
        } else if (tab === 'tenants') {
            const res = await platformJson<{ data: any[] }>('/platform/api/v1/tenants');
            contentEl.innerHTML = renderTable(
                ['ID', 'Slug', 'Business Name', 'Subscription', 'Plan', 'Outlets', 'Devices'],
                (res.data ?? []).map((t) => [
                    escapeHtml(t.id),
                    `<code>${escapeHtml(t.slug)}</code>`,
                    escapeHtml(t.business_name),
                    `<span class="badge text-bg-info">${escapeHtml(t.subscription_status)}</span>`,
                    escapeHtml(t.plan_name ?? '-'),
                    escapeHtml(t.outlet_count),
                    escapeHtml(t.active_device_count),
                ]),
            );
        } else if (tab === 'plans') {
            const res = await platformJson<{ data: any[] }>('/platform/api/v1/plans');
            contentEl.innerHTML = renderTable(
                ['Code', 'Name', 'Status', 'Published Version Price'],
                (res.data ?? []).map((p) => {
                    const latest = (p.versions ?? [])[0];
                    return [
                        `<code>${escapeHtml(p.code)}</code>`,
                        escapeHtml(p.name),
                        escapeHtml(p.status),
                        latest ? `${escapeHtml(latest.currency_code)} ${(Number(latest.price_minor) / 100).toFixed(2)} (${escapeHtml(latest.billing_interval)})` : '-',
                    ];
                }),
            );
        } else if (tab === 'billing') {
            const res = await platformJson<{ invoices: any[]; subscriptions: any[] }>('/platform/api/v1/billing');
            contentEl.innerHTML = renderTable(
                ['Invoice #', 'Tenant', 'Total', 'Paid', 'Status', 'Due At'],
                (res.invoices ?? []).map((inv) => [
                    `<code>${escapeHtml(inv.invoice_number)}</code>`,
                    escapeHtml(inv.slug),
                    `${escapeHtml(inv.currency_code)} ${(Number(inv.total_minor) / 100).toFixed(2)}`,
                    `${escapeHtml(inv.currency_code)} ${(Number(inv.paid_minor) / 100).toFixed(2)}`,
                    escapeHtml(inv.status),
                    escapeHtml(inv.due_at ?? '-'),
                ]),
                'No SaaS invoices generated yet.',
            );
        } else if (tab === 'devices') {
            const res = await platformJson<{ data: any[] }>('/platform/api/v1/devices');
            contentEl.innerHTML = renderTable(
                ['Device UUID', 'Tenant', 'Outlet', 'Type', 'Name', 'Status'],
                (res.data ?? []).map((d) => [
                    `<code>${escapeHtml(d.device_uuid)}</code>`,
                    escapeHtml(d.company_slug),
                    escapeHtml(d.outlet_name),
                    escapeHtml(d.device_type),
                    escapeHtml(d.device_name),
                    escapeHtml(d.status),
                ]),
                'No POS devices registered yet.',
            );
        } else if (tab === 'integrations') {
            const res = await platformJson<{ partner_portal_enabled: boolean; apps: any[] }>('/platform/api/v1/integrations');
            contentEl.innerHTML = `<div class="mb-2 small">External Partner Portal Enabled: <strong>${res.partner_portal_enabled ? 'Yes' : 'Disabled by default'}</strong></div>`
                + renderTable(
                    ['Slug', 'Name', 'Owner', 'Environment', 'Status'],
                    (res.apps ?? []).map((a) => [escapeHtml(a.slug), escapeHtml(a.name), escapeHtml(a.owner_name), escapeHtml(a.environment), escapeHtml(a.status)]),
                    'No external integration apps registered.',
                );
        } else if (tab === 'support') {
            const res = await platformJson<{ data: any[] }>('/platform/api/v1/support-sessions');
            contentEl.innerHTML = renderTable(
                ['Session UUID', 'Tenant', 'Ticket', 'Consent', 'Expires At', 'Revoked At'],
                (res.data ?? []).map((s) => [
                    `<code>${escapeHtml(s.session_uuid)}</code>`,
                    escapeHtml(s.company_slug),
                    escapeHtml(s.ticket_reference),
                    s.tenant_consent_granted ? 'Granted' : 'Pending',
                    escapeHtml(s.expires_at ?? '-'),
                    escapeHtml(s.revoked_at ?? '-'),
                ]),
                'No support sessions recorded.',
            );
        } else if (tab === 'audit') {
            const res = await platformJson<{ data: any[] }>('/platform/api/v1/audit-events');
            contentEl.innerHTML = renderTable(
                ['Time', 'Action', 'Actor ID', 'Company ID', 'Target', 'Correlation'],
                (res.data ?? []).map((e) => [
                    escapeHtml(e.occurred_at),
                    `<code>${escapeHtml(e.action)}</code>`,
                    escapeHtml(e.actor_platform_user_id ?? '-'),
                    escapeHtml(e.company_id ?? '-'),
                    `${escapeHtml(e.target_type ?? '')}:${escapeHtml(e.target_id ?? '')}`,
                    `<code>${escapeHtml(e.correlation_id ?? '')}</code>`,
                ]),
            );
        } else if (tab === 'system') {
            const res = await platformJson<Record<string, any>>('/platform/api/v1/system/status');
            contentEl.innerHTML = `<div class="card"><div class="card-body"><div><strong>Environment:</strong> ${escapeHtml(res.environment)}</div><div><strong>Version:</strong> ${escapeHtml(res.version)}</div><div><strong>PHP:</strong> ${escapeHtml(res.php_version)}</div></div></div>`;
        } else if (tab === 'access') {
            const res = await platformJson<{ users: any[] }>('/platform/api/v1/access/users');
            contentEl.innerHTML = renderTable(
                ['ID', 'Email', 'Full Name', 'Role', 'Status', 'MFA Enforced'],
                (res.users ?? []).map((u) => [
                    escapeHtml(u.id),
                    escapeHtml(u.email),
                    escapeHtml(u.full_name),
                    `<code>${escapeHtml(u.role_slug ?? 'none')}</code>`,
                    escapeHtml(u.status),
                    u.mfa_enforced ? 'Yes' : 'No',
                ]),
            );
        }
    } catch (err) {
        contentEl.innerHTML = `<div class="alert alert-danger" role="alert">${escapeHtml(err instanceof Error ? err.message : 'Unable to load section.')}</div>`;
    }
}

function initShell(): void {
    const shell = document.getElementById('platform-shell');
    if (!shell) return;

    const opSummary = document.getElementById('platform-operator-summary');
    platformJson<{ user: { full_name: string; roles: string[] } }>('/platform/api/v1/auth/me')
        .then((me) => {
            if (opSummary) {
                opSummary.textContent = `${me.user.full_name} (${(me.user.roles ?? []).join(', ')})`;
            }
        })
        .catch(() => {
            window.location.href = '/platform/login';
        });

    const logoutBtn = document.getElementById('platform-logout-btn');
    logoutBtn?.addEventListener('click', async () => {
        await platformJson('/platform/api/v1/auth/logout', { method: 'POST' }).catch(() => null);
        window.location.href = '/platform/login';
    });

    const tabs = document.querySelectorAll<HTMLButtonElement>('#platform-nav-tabs button[data-tab]');
    tabs.forEach((btn) => {
        btn.addEventListener('click', () => {
            tabs.forEach((b) => {
                b.classList.remove('btn-primary');
                b.classList.add('btn-outline-secondary');
            });
            btn.classList.remove('btn-outline-secondary');
            btn.classList.add('btn-primary');
            loadTab(btn.dataset.tab ?? 'overview');
        });
    });

    loadTab('overview');
}

document.addEventListener('DOMContentLoaded', () => {
    initLogin();
    initMfa();
    initShell();
});
