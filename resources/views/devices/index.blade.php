<x-layout.app-shell title="POS Devices & Print Bridge" header="POS Devices & Offline Leases">
    <div id="saas-devices-page" class="vstack gap-4" data-testid="devices-page">
        <x-ui.card title="Pair New Outlet Device">
            <form id="device-pair-form" class="row g-2 align-items-end">
                <div class="col-md-4">
                    <x-ui.field for="device_name" label="Device Name" :required="true">
                        <x-ui.input name="device_name" placeholder="Front Counter 1" :required="true" />
                    </x-ui.field>
                </div>
                <div class="col-md-3">
                    <x-ui.field for="device_type" label="Type">
                        <x-ui.select
                            name="device_type"
                            :options="['cashier' => 'Cashier', 'waiter' => 'Waiter', 'kds' => 'KDS', 'bar' => 'Bar', 'display' => 'Customer Display', 'bridge' => 'Print Bridge', 'kiosk' => 'Kiosk']"
                        />
                    </x-ui.field>
                </div>
                <div class="col-md-3 mb-3">
                    <x-ui.action-button tone="primary" type="submit" size="sm" icon="key" label="Generate Pairing Code" dataTest="generate-pairing-code" />
                </div>
            </form>
            <div id="pairing-result" class="alert alert-info d-none mt-3" role="status"></div>
        </x-ui.card>

        <x-ui.card title="Registered Outlet Devices">
            <div id="devices-list">Loading devices...</div>
        </x-ui.card>
    </div>

    @push('scripts')
        @vite(['resources/js/saas-ui.ts'])
    @endpush
</x-layout.app-shell>
