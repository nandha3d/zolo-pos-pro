@props([
    'siteName' => 'Zolo POS Pro',
    'secondaryLanguage' => 'none',
    'zatcaStatus' => 'unknown',
    'zatcaEnvironment' => 'sandbox',
    'saveAction' => '/api/v1/settings',
])
<x-layout.app-shell :title="$siteName" header="System & ZATCA Settings">
    <x-patterns.page-header title="System & ZATCA Settings" />

    <form method="POST" action="{{ $saveAction }}">
        @csrf
        <x-ui.card>
            <div class="row g-3">
                <div class="col-md-6">
                    <x-ui.field for="site_name" label="White-Label Site Name" :required="true">
                        <x-ui.input name="site_name" :value="$siteName" :required="true" />
                    </x-ui.field>
                </div>

                <div class="col-md-6">
                    <x-ui.field for="invoice_secondary_language" label="Secondary Invoice Language">
                        <x-ui.select
                            name="invoice_secondary_language"
                            :selected="$secondaryLanguage"
                            :options="['none' => 'None', 'arabic' => 'Arabic', 'french' => 'French', 'spanish' => 'Spanish']"
                        />
                    </x-ui.field>
                </div>

                <div class="col-12 d-flex align-items-center justify-content-between border rounded p-3">
                    <div>
                        <div class="fw-semibold">ZATCA Phase 2 E-Invoicing</div>
                        <x-zatca-status-badge :status="$zatcaStatus" :environment="$zatcaEnvironment" />
                    </div>
                    <x-ui.button id="zatca-check-status-btn" variant="quiet" size="sm" icon="sync" label="Check Real-Time Connection" />
                </div>
            </div>
            <x-slot:footer>
                <div class="text-end">
                    <x-ui.button type="submit" variant="primary" label="Save Settings" />
                </div>
            </x-slot:footer>
        </x-ui.card>
    </form>
</x-layout.app-shell>
