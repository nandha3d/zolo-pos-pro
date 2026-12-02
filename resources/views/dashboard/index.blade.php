@props([
    'todaySales' => '0.00',
    'todayOrders' => 0,
    'activeOutlets' => 1,
])
<x-layout.app-shell title="Zolo-POS- Pro" header="Dashboard">
    <x-patterns.page-header title="Dashboard" subtitle="Operational summary from authoritative reports" />

    <div class="row g-3 mb-3">
        <div class="col-12 col-md-4">
            <x-patterns.metric-card label="Today Sales" :value="$todaySales" dataTest="kpi-today-sales" />
        </div>
        <div class="col-12 col-md-4">
            <x-patterns.metric-card label="Orders" :value="$todayOrders" dataTest="kpi-today-orders" />
        </div>
        <div class="col-12 col-md-4">
            <x-patterns.metric-card label="Active Outlets" :value="$activeOutlets" dataTest="kpi-active-outlets" />
        </div>
    </div>

    <x-ui.card title="Sales Overview">
        <canvas id="dashboard-sales-chart" height="100"></canvas>
    </x-ui.card>

    @push('scripts')
        @vite(['resources/js/admin.ts'])
    @endpush
</x-layout.app-shell>
