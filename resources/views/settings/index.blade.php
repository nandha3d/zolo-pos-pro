@props([
    'siteName' => 'Zolo POS Pro',
    'currency' => '₹',
    'collectTax' => 'Yes',
    'taxIsGst' => 'Yes',
    'secondaryLanguage' => 'none',
    'zatcaStatus' => 'unknown',
    'zatcaEnvironment' => 'sandbox',
    'saveAction' => '/settings',
    'deliveryPartners' => collect(),
    'plugins' => collect(),
])
<x-layout.app-shell :title="$siteName" header="System & ZATCA Settings">
    <x-patterns.page-header title="System & ZATCA Settings" subtitle="Store branding, tax defaults, delivery partners, and plugin status" />

    <form method="POST" action="{{ $saveAction }}" class="mb-3">
        @csrf
        <x-ui.card title="General, Tax & Branding">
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

                <div class="col-md-4">
                    <x-ui.field for="currency" label="Currency Symbol">
                        <x-ui.input name="currency" :value="$currency" />
                    </x-ui.field>
                </div>

                <div class="col-md-4">
                    <x-ui.field for="collect_tax" label="Collect Tax">
                        <x-ui.select name="collect_tax" :selected="$collectTax" :options="['Yes' => 'Yes', 'No' => 'No']" />
                    </x-ui.field>
                </div>

                <div class="col-md-4">
                    <x-ui.field for="tax_is_gst" label="GST Tax Mode">
                        <x-ui.select name="tax_is_gst" :selected="$taxIsGst" :options="['No' => 'No', 'Yes' => 'Yes']" />
                    </x-ui.field>
                </div>

                <div class="col-12 d-flex align-items-center justify-content-between border rounded p-3">
                    <div>
                        <div class="fw-semibold">ZATCA Phase 2 E-Invoicing</div>
                        <x-zatca-status-badge :status="$zatcaStatus" :environment="$zatcaEnvironment" />
                    </div>
                    <x-ui.button id="zatca-check-status-btn" variant="outline" size="sm" icon="sync" label="Check Real-Time Connection" />
                </div>
            </div>
            <x-slot:footer>
                <div class="text-end">
                    <x-ui.action-button tone="primary" type="submit" size="sm" icon="check" label="Save Settings" />
                </div>
            </x-slot:footer>
        </x-ui.card>
    </form>

    <div class="row g-3">
        <div class="col-12 col-lg-6">
            <x-ui.card title="Delivery Partners">
                <x-patterns.data-grid :columns="['Partner', 'Description']" emptyText="No delivery partners configured.">
                    @foreach ($deliveryPartners as $dp)
                        <tr>
                            <td class="fw-semibold">{{ $dp->name }}</td>
                            <td>{{ $dp->description }}</td>
                        </tr>
                    @endforeach
                </x-patterns.data-grid>
            </x-ui.card>
        </div>

        <div class="col-12 col-lg-6">
            <x-ui.card title="Installed Plugins">
                <x-patterns.data-grid :columns="['Plugin', 'Status']" emptyText="No active plugins.">
                    @foreach ($plugins as $pl)
                        <tr>
                            <td class="fw-semibold">{{ $pl->name }}</td>
                            <td><x-ui.badge variant="info">{{ $pl->active_status }}</x-ui.badge></td>
                        </tr>
                    @endforeach
                </x-patterns.data-grid>
            </x-ui.card>
        </div>
    </div>
</x-layout.app-shell>
