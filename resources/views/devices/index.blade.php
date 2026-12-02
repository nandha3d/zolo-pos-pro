<x-layouts.app title="POS Devices & Print Bridge" header="POS Devices & Offline Leases">
    <div id="saas-devices-page" class="vstack gap-4" data-testid="devices-page">
        <div class="card">
            <div class="card-header fw-semibold">Pair New Outlet Device</div>
            <div class="card-body">
                <form id="device-pair-form" class="row g-2 align-items-end">
                    <div class="col-md-4">
                        <label for="device_name" class="form-label small">Device Name</label>
                        <input id="device_name" name="device_name" type="text" class="form-control form-control-sm" placeholder="Front Counter 1" required>
                    </div>
                    <div class="col-md-3">
                        <label for="device_type" class="form-label small">Type</label>
                        <select id="device_type" name="device_type" class="form-select form-select-sm">
                            <option value="cashier">Cashier</option>
                            <option value="waiter">Waiter</option>
                            <option value="kds">KDS</option>
                            <option value="bar">Bar</option>
                            <option value="display">Customer Display</option>
                            <option value="bridge">Print Bridge</option>
                            <option value="kiosk">Kiosk</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <button type="submit" class="btn btn-primary btn-sm w-100" data-testid="generate-pairing-code">Generate Pairing Code</button>
                    </div>
                </form>
                <div id="pairing-result" class="alert alert-info d-none mt-3" role="status"></div>
            </div>
        </div>

        <div class="card">
            <div class="card-header fw-semibold">Registered Outlet Devices</div>
            <div class="card-body" id="devices-list">Loading devices...</div>
        </div>
    </div>

    @push('scripts')
        @vite(['resources/js/saas-ui.ts'])
    @endpush
</x-layouts.app>
