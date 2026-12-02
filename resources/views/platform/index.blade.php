<x-layout.platform-shell title="Zolo Platform Control Plane" header="Zolo Platform Control">
    <div id="platform-shell" data-testid="platform-portal-shell">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <div class="d-flex align-items-center gap-2">
                <x-ui.badge variant="warning" id="platform-env-badge">{{ config('app.env') }}</x-ui.badge>
                <x-ui.badge variant="success" id="platform-mfa-badge">MFA Verified</x-ui.badge>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="small text-muted" id="platform-operator-summary">Loading operator...</span>
                <x-ui.button id="platform-logout-btn" variant="quiet" size="sm" label="Sign Out" dataTest="platform-logout-btn" />
            </div>
        </div>

        <nav class="mb-3 overflow-auto" aria-label="Platform Navigation">
            <div class="d-flex gap-2 flex-nowrap" role="tablist" id="platform-nav-tabs">
                <x-ui.button variant="primary" size="sm" label="Overview" data-tab="overview" />
                <x-ui.button variant="quiet" size="sm" label="Tenants" data-tab="tenants" />
                <x-ui.button variant="quiet" size="sm" label="Plans & Subscriptions" data-tab="plans" />
                <x-ui.button variant="quiet" size="sm" label="Invoices & Payments" data-tab="billing" />
                <x-ui.button variant="quiet" size="sm" label="Devices" data-tab="devices" />
                <x-ui.button variant="quiet" size="sm" label="Integrations" data-tab="integrations" />
                <x-ui.button variant="quiet" size="sm" label="Support" data-tab="support" />
                <x-ui.button variant="quiet" size="sm" label="Audit" data-tab="audit" />
                <x-ui.button variant="quiet" size="sm" label="System Health" data-tab="system" />
                <x-ui.button variant="quiet" size="sm" label="Access Management" data-tab="access" />
            </div>
        </nav>

        <div id="platform-status-banner" class="alert d-none mb-3" role="status"></div>
        <div id="platform-tab-content" aria-live="polite">
            <div class="text-muted">Loading platform control-plane metrics...</div>
        </div>
    </div>

    @push('scripts')
        @vite(['resources/js/platform.ts'])
    @endpush
</x-layout.platform-shell>
