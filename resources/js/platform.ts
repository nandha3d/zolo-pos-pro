import { renderAlertNode, renderMutedText, renderSafeTable } from './design-system/dom';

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

function renderOverviewNodes(container: HTMLElement, data: Record<string, any>): void {
    const row = document.createElement('div');
    row.className = 'row g-3';

    const metrics: Array<[string, string]> = [
        ['Total Tenants', String(data.tenants_total ?? 0)],
        ['Outlets', String(data.outlets_total ?? 0)],
        ['Active / Revoked Devices', `${data.devices?.active ?? 0} / ${data.devices?.revoked ?? 0}`],
        ['Pending Approvals', String(data.pending_approvals ?? 0)],
    ];

    for (const [label, value] of metrics) {
        const col = document.createElement('div');
        col.className = 'col-md-3';
        const card = document.createElement('div');
        card.className = 'z-metric-card';
        const lbl = document.createElement('div');
        lbl.className = 'z-metric-card__label';
        lbl.textContent = label;
        const val = document.createElement('div');
        val.className = 'z-metric-card__value';
        val.textContent = value;
        card.append(lbl, val);
        col.appendChild(card);
        row.appendChild(col);
    }

    const summaryCol = document.createElement('div');
    summaryCol.className = 'col-12';
    const summaryCard = document.createElement('div');
    summaryCard.className = 'card z-card p-3';
    const title = document.createElement('div');
    title.className = 'fw-semibold mb-2';
    title.textContent = 'Subscription Breakdown & Queue Health';
    const badgesWrap = document.createElement('div');
    const statuses = Object.entries(data.subscriptions_by_status ?? {});
    if (statuses.length === 0) {
        const empty = document.createElement('span');
        empty.className = 'text-muted';
        empty.textContent = 'No subscriptions yet';
        badgesWrap.appendChild(empty);
    } else {
        for (const [k, v] of statuses) {
            const b = document.createElement('span');
            b.className = 'badge z-badge--info me-1';
            b.textContent = `${k}: ${String(v)}`;
            badgesWrap.appendChild(b);
        }
    }
    const meta = document.createElement('div');
    meta.className = 'small text-muted mt-2';
    meta.textContent = `Failed SaaS Payments: ${data.failed_saas_payments ?? 0} | Webhook Failures: ${data.webhook_failures ?? 0} | Pending Jobs: ${data.queue?.pending_jobs ?? 0} | Failed Jobs: ${data.queue?.failed_jobs ?? 0}`;
    summaryCard.append(title, badgesWrap, meta);
    summaryCol.appendChild(summaryCard);
    row.appendChild(summaryCol);

    container.replaceChildren(row);
}

async function loadTab(tab: string): Promise<void> {
    const contentEl = document.getElementById('platform-tab-content');
    if (!contentEl) return;
    renderMutedText(contentEl, 'Loading...');

    try {
        if (tab === 'overview') {
            const data = await platformJson('/platform/api/v1/dashboard');
            renderOverviewNodes(contentEl, data);
        } else if (tab === 'tenants') {
            const res = await platformJson<{ data: any[] }>('/platform/api/v1/tenants');
            renderSafeTable(
                contentEl,
                ['ID', 'Slug', 'Business Name', 'Subscription', 'Plan', 'Outlets', 'Devices'],
                (res.data ?? []).map((t) => [
                    t.id ?? '',
                    t.slug ?? '',
                    t.business_name ?? '',
                    t.subscription_status ?? '',
                    t.plan_name ?? '-',
                    t.outlet_count ?? 0,
                    t.active_device_count ?? 0,
                ]),
            );
        } else if (tab === 'plans') {
            const res = await platformJson<{ data: any[] }>('/platform/api/v1/plans');
            renderSafeTable(
                contentEl,
                ['Code', 'Name', 'Status', 'Published Version Price'],
                (res.data ?? []).map((p) => {
                    const latest = (p.versions ?? [])[0];
                    return [
                        p.code ?? '',
                        p.name ?? '',
                        p.status ?? '',
                        latest ? `${latest.currency_code} ${(Number(latest.price_minor) / 100).toFixed(2)} (${latest.billing_interval})` : '-',
                    ];
                }),
            );
        } else if (tab === 'billing') {
            const res = await platformJson<{ invoices: any[] }>('/platform/api/v1/billing');
            renderSafeTable(
                contentEl,
                ['Invoice #', 'Tenant', 'Total', 'Paid', 'Status', 'Due At'],
                (res.invoices ?? []).map((inv) => [
                    inv.invoice_number ?? '',
                    inv.slug ?? '',
                    `${inv.currency_code} ${(Number(inv.total_minor) / 100).toFixed(2)}`,
                    `${inv.currency_code} ${(Number(inv.paid_minor) / 100).toFixed(2)}`,
                    inv.status ?? '',
                    inv.due_at ?? '-',
                ]),
                'No SaaS invoices generated yet.',
            );
        } else if (tab === 'devices') {
            const res = await platformJson<{ data: any[] }>('/platform/api/v1/devices');
            renderSafeTable(
                contentEl,
                ['Device UUID', 'Tenant', 'Outlet', 'Type', 'Name', 'Status'],
                (res.data ?? []).map((d) => [
                    d.device_uuid ?? '',
                    d.company_slug ?? '',
                    d.outlet_name ?? '',
                    d.device_type ?? '',
                    d.device_name ?? '',
                    d.status ?? '',
                ]),
                'No POS devices registered yet.',
            );
        } else if (tab === 'integrations') {
            const res = await platformJson<{ partner_portal_enabled: boolean; apps: any[] }>('/platform/api/v1/integrations');
            const wrap = document.createElement('div');
            const note = document.createElement('div');
            note.className = 'mb-2 small';
            note.textContent = `External Partner Portal Enabled: ${res.partner_portal_enabled ? 'Yes' : 'Disabled by default'}`;
            const tableBox = document.createElement('div');
            renderSafeTable(
                tableBox,
                ['Slug', 'Name', 'Owner', 'Environment', 'Status'],
                (res.apps ?? []).map((a) => [a.slug ?? '', a.name ?? '', a.owner_name ?? '', a.environment ?? '', a.status ?? '']),
                'No external integration apps registered.',
            );
            wrap.append(note, tableBox);
            contentEl.replaceChildren(wrap);
        } else if (tab === 'support') {
            const res = await platformJson<{ data: any[] }>('/platform/api/v1/support-sessions');
            renderSafeTable(
                contentEl,
                ['Session UUID', 'Tenant', 'Ticket', 'Consent', 'Expires At', 'Revoked At'],
                (res.data ?? []).map((s) => [
                    s.session_uuid ?? '',
                    s.company_slug ?? '',
                    s.ticket_reference ?? '',
                    s.tenant_consent_granted ? 'Granted' : 'Pending',
                    s.expires_at ?? '-',
                    s.revoked_at ?? '-',
                ]),
                'No support sessions recorded.',
            );
        } else if (tab === 'audit') {
            const res = await platformJson<{ data: any[] }>('/platform/api/v1/audit-events');
            renderSafeTable(
                contentEl,
                ['Time', 'Action', 'Actor ID', 'Company ID', 'Target', 'Correlation'],
                (res.data ?? []).map((e) => [
                    e.occurred_at ?? '',
                    e.action ?? '',
                    e.actor_platform_user_id ?? '-',
                    e.company_id ?? '-',
                    `${e.target_type ?? ''}:${e.target_id ?? ''}`,
                    e.correlation_id ?? '',
                ]),
            );
        } else if (tab === 'system') {
            const res = await platformJson<Record<string, any>>('/platform/api/v1/system/status');
            renderSafeTable(
                contentEl,
                ['Environment', 'Version', 'PHP'],
                [[String(res.environment ?? ''), String(res.version ?? ''), String(res.php_version ?? '')]],
            );
        } else if (tab === 'access') {
            const res = await platformJson<{ users: any[] }>('/platform/api/v1/access/users');
            renderSafeTable(
                contentEl,
                ['ID', 'Email', 'Full Name', 'Role', 'Status', 'MFA Enforced'],
                (res.users ?? []).map((u) => [
                    u.id ?? '',
                    u.email ?? '',
                    u.full_name ?? '',
                    u.role_slug ?? 'none',
                    u.status ?? '',
                    u.mfa_enforced ? 'Yes' : 'No',
                ]),
            );
        }
    } catch (err) {
        renderAlertNode(contentEl, 'danger', err instanceof Error ? err.message : 'Unable to load section.');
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
                b.classList.remove('z-btn--primary');
                b.classList.add('z-btn--quiet');
            });
            btn.classList.remove('z-btn--quiet');
            btn.classList.add('z-btn--primary');
            void loadTab(btn.dataset.tab ?? 'overview');
        });
    });

    void loadTab('overview');
}

document.addEventListener('DOMContentLoaded', () => {
    initLogin();
    initMfa();
    initShell();
});
