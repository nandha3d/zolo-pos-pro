<x-layout.app-shell title="Subscription & Billing" header="Subscription & Billing">
    <div id="saas-subscription-page" class="vstack gap-4" data-testid="subscription-page">
        <x-ui.card>
            <div class="d-flex justify-content-between align-items-center mb-2">
                <div>
                    <h2 class="h5 mb-0" id="sub-plan-name">Loading subscription...</h2>
                    <div class="small text-muted" id="sub-period-info"></div>
                </div>
                <x-ui.badge variant="info" id="sub-status-badge">-</x-ui.badge>
            </div>
            <div id="sub-restriction-alert" class="alert alert-warning d-none mt-2" role="alert"></div>
            <x-ui.button id="btn-request-renewal" variant="outline" size="sm" icon="sales" label="Generate Renewal Invoice" />
        </x-ui.card>

        <x-ui.card title="Entitlement Quotas & Usage">
            <div id="sub-entitlements-list">Loading...</div>
        </x-ui.card>

        <x-ui.card title="SaaS Invoices">
            <div id="sub-invoices-list">Loading...</div>
        </x-ui.card>
    </div>

    @push('scripts')
        @vite(['resources/js/saas-ui.ts'])
    @endpush
</x-layout.app-shell>
