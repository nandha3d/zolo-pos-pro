@props([
    'expectedSales' => '$0.00',
    'expectedCustomers' => 0,
    'peakHour' => '—',
    'recommendations' => [],
])
<x-layouts.app title="Zolo-POS- Pro" header="Dashboard">
    <div class="row g-3 mb-3">
        <div class="col-12 col-xl-6">
            <x-ai-forecast-card :expectedSales="$expectedSales" :expectedCustomers="$expectedCustomers" :peakHour="$peakHour" />
        </div>
        <div class="col-12 col-xl-6">
            <x-ai-purchase-card :recommendations="$recommendations" />
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header fw-semibold">Sales Overview</div>
        <div class="card-body">
            <canvas id="dashboard-sales-chart" height="100"></canvas>
        </div>
    </div>

    @push('scripts')
        @vite(['resources/js/admin.ts'])
    @endpush
</x-layouts.app>
