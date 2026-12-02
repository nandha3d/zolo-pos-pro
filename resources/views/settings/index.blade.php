@props([
    'siteName' => 'Zolo POS Pro',
    'secondaryLanguage' => 'none',
    'zatcaStatus' => 'unknown',
    'zatcaEnvironment' => 'sandbox',
    'saveAction' => '/settings',
])
<x-layouts.app :title="$siteName" header="System & ZATCA Settings">
    <form method="POST" action="{{ $saveAction }}" class="card shadow-sm">
        @csrf
        <div class="card-body row g-3">
            <div class="col-md-6">
                <label for="site_name" class="form-label">White-Label Site Name</label>
                <input id="site_name" name="site_name" type="text" class="form-control" value="{{ $siteName }}" required>
            </div>

            <div class="col-md-6">
                <label for="invoice_secondary_language" class="form-label">Secondary Invoice Language</label>
                <select id="invoice_secondary_language" name="invoice_secondary_language" class="form-select">
                    <option value="none" @selected($secondaryLanguage === 'none')>None</option>
                    <option value="arabic" @selected($secondaryLanguage === 'arabic')>Arabic</option>
                    <option value="french" @selected($secondaryLanguage === 'french')>French</option>
                    <option value="spanish" @selected($secondaryLanguage === 'spanish')>Spanish</option>
                </select>
            </div>

            <div class="col-12 d-flex align-items-center justify-content-between border rounded p-3 bg-light">
                <div>
                    <div class="fw-semibold">ZATCA Phase 2 E-Invoicing</div>
                    <x-zatca-status-badge :status="$zatcaStatus" :environment="$zatcaEnvironment" />
                </div>
                <button type="button" id="zatca-check-status-btn" class="btn btn-outline-primary btn-sm">
                    Check Real-Time Connection
                </button>
            </div>
        </div>
        <div class="card-footer text-end">
            <button type="submit" class="btn btn-primary">Save Settings</button>
        </div>
    </form>
</x-layouts.app>
