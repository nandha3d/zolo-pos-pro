@props([
    'siteName' => 'Zolo POS Pro',
    'currency' => '$',
    'dailySummary' => [],
    'lowStockCount' => 0,
    'topMenus' => [],
])
<x-layout.app-shell :title="$siteName" header="Dashboard">
    <x-patterns.page-header title="Dashboard" subtitle="Operational summary from authoritative reports" />

    <div class="row g-3 mb-3">
        <div class="col-12 col-md-4">
            <x-patterns.metric-card
                label="Today's Sales"
                :value="$currency . number_format((float) ($dailySummary['total_sales'] ?? 0), 2)"
                dataTest="dashboard-total-sales"
            />
        </div>
        <div class="col-12 col-md-4">
            <x-patterns.metric-card
                label="Transactions Today"
                :value="(int) ($dailySummary['sale_count'] ?? 0)"
                dataTest="dashboard-sale-count"
            />
        </div>
        <div class="col-12 col-md-4">
            <x-patterns.metric-card
                label="Low Stock Alerts"
                :value="$lowStockCount"
                dataTest="dashboard-low-stock"
            />
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-8">
            <x-ui.card title="Sales Overview (Authoritative DB Summary)">
                <canvas id="dashboard-sales-chart" height="110"></canvas>
            </x-ui.card>
        </div>
        <div class="col-12 col-lg-4">
            <x-ui.card title="Top Selling Items">
                @if (empty($topMenus))
                    <p class="text-muted mb-0">No sales recorded in current period.</p>
                @else
                    <ul class="list-group list-group-flush">
                        @foreach ($topMenus as $item)
                            <li class="list-group-item d-flex justify-content-between align-items-center px-0">
                                <span>{{ $item['menu_name'] ?? 'Item' }}</span>
                                <x-ui.badge variant="info">{{ $item['total_qty'] ?? 0 }}</x-ui.badge>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>
        </div>
    </div>

    @push('scripts')
        @vite(['resources/js/admin.ts'])
    @endpush
</x-layout.app-shell>
