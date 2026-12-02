@props([
    'siteName' => 'Zolo POS Pro',
    'currency' => '$',
    'dailySummary' => [],
    'lowStockCount' => 0,
    'topMenus' => [],
])
<x-layouts.app :title="$siteName" header="Dashboard">
    <div class="row g-3 mb-3">
        <div class="col-12 col-md-4">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Today's Sales</div>
                    <div class="fs-4 fw-bold" id="dashboard-total-sales">{{ $currency }}{{ number_format((float) ($dailySummary['total_sales'] ?? 0), 2) }}</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Transactions Today</div>
                    <div class="fs-4 fw-bold" id="dashboard-sale-count">{{ (int) ($dailySummary['sale_count'] ?? 0) }}</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Low Stock Alerts</div>
                    <div class="fs-4 fw-bold" id="dashboard-low-stock">{{ $lowStockCount }}</div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-8">
            <div class="card shadow-sm h-100">
                <div class="card-header fw-semibold">Sales Overview (Authoritative DB Summary)</div>
                <div class="card-body">
                    <canvas id="dashboard-sales-chart" height="110"></canvas>
                </div>
            </div>
        </div>
        <div class="col-12 col-lg-4">
            <div class="card shadow-sm h-100">
                <div class="card-header fw-semibold">Top Selling Items</div>
                <div class="card-body">
                    @if (empty($topMenus))
                        <p class="text-muted mb-0">No sales recorded in current period.</p>
                    @else
                        <ul class="list-group list-group-flush">
                            @foreach ($topMenus as $item)
                                <li class="list-group-item d-flex justify-content-between align-items-center px-0">
                                    <span>{{ $item['menu_name'] ?? 'Item' }}</span>
                                    <span class="badge bg-primary">{{ $item['total_qty'] ?? 0 }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
        @vite(['resources/js/admin.ts'])
    @endpush
</x-layouts.app>
