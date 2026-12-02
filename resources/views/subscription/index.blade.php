<x-layouts.app title="Subscription & Billing" header="Subscription & Billing">
    <div id="saas-subscription-page" class="vstack gap-4" data-testid="subscription-page">
        <div class="card">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <div>
                        <h2 class="h5 mb-0" id="sub-plan-name">Loading subscription...</h2>
                        <div class="small text-muted" id="sub-period-info"></div>
                    </div>
                    <span class="badge text-bg-primary" id="sub-status-badge">-</span>
                </div>
                <div id="sub-restriction-alert" class="alert alert-warning d-none mt-2" role="alert"></div>
                <button type="button" id="btn-request-renewal" class="btn btn-outline-primary btn-sm mt-2">Generate Renewal Invoice</button>
            </div>
        </div>

        <div class="card">
            <div class="card-header fw-semibold">Entitlement Quotas &amp; Usage</div>
            <div class="card-body" id="sub-entitlements-list">Loading...</div>
        </div>

        <div class="card">
            <div class="card-header fw-semibold">SaaS Invoices</div>
            <div class="card-body" id="sub-invoices-list">Loading...</div>
        </div>
    </div>

    @push('scripts')
        @vite(['resources/js/saas-ui.ts'])
    @endpush
</x-layouts.app>
