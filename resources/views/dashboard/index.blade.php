@props([
    'siteName' => 'Zolo POS Pro',
    'currency' => '$',
    'dailySummary' => [],
    'lowStockCount' => 0,
    'topMenus' => [],
    'recentSales' => collect(),
])
@php
    $authUser = auth()->user();
    $displayName = (string) ($authUser?->full_name ?? $authUser?->email_address ?? 'User');
    $handle = (string) ($authUser?->email_address ?? 'user');
    $roleLabel = (string) ($authUser?->designation ?? $authUser?->role ?? 'Staff');
    $parts = preg_split('/\s+/', trim($displayName)) ?: [];
    $initials = strtoupper(substr($parts[0] ?? 'Z', 0, 1) . substr($parts[1] ?? ($parts[0] ?? 'P'), 0, 1));
@endphp
<x-layout.app-shell :title="$siteName" header="Dashboard">
    <div class="d-flex flex-wrap gap-2 mb-3" role="navigation" aria-label="Operational Quick Screens">
        <a href="{{ route('dashboard') }}" class="btn z-btn z-btn--primary btn-sm">
            <x-ui.icon name="dashboard" /> <span>Dashboard</span>
        </a>
        <a href="{{ route('pos') }}" class="btn z-btn z-btn--quiet btn-sm">
            <x-ui.icon name="cart" /> <span>POS Screen</span>
        </a>
        <a href="{{ route('waiter') }}" class="btn z-btn z-btn--quiet btn-sm">
            <x-ui.icon name="user" /> <span>Waiter Screen</span>
        </a>
        <a href="{{ route('kitchen') }}" class="btn z-btn z-btn--quiet btn-sm">
            <x-ui.icon name="kitchen" /> <span>Kitchen Panel</span>
        </a>
    </div>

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

    <div class="row g-3 mb-3">
        <div class="col-12 col-lg-4">
            <x-ui.card title="Operator Profile">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <span class="z-user-avatar" aria-hidden="true">{{ $initials }}</span>
                    <div class="min-w-0">
                        <div class="fw-bold text-truncate">{{ $displayName }}</div>
                        <div class="small text-muted text-truncate">{{ $handle }} · {{ $roleLabel }}</div>
                    </div>
                </div>
                <div class="d-grid gap-2">
                    <a href="{{ route('settings') }}" class="btn z-btn z-btn--quiet btn-sm text-start">
                        <x-ui.icon name="sliders" /> <span>Store &amp; Tax Settings</span>
                    </a>
                    <a href="{{ route('reports') }}" class="btn z-btn z-btn--quiet btn-sm text-start">
                        <x-ui.icon name="chart" /> <span>Reports Explorer</span>
                    </a>
                    <a href="{{ route('register') }}" class="btn z-btn z-btn--quiet btn-sm text-start">
                        <x-ui.icon name="wallet" /> <span>Cash Register Status</span>
                    </a>
                    <form method="POST" action="{{ route('logout') }}" class="d-grid">
                        @csrf
                        <x-ui.button type="submit" variant="danger" size="sm" icon="logout" label="Logout" />
                    </form>
                </div>
            </x-ui.card>
        </div>

        <div class="col-12 col-lg-8">
            <x-ui.card title="Recent Sales">
                <x-patterns.data-grid :columns="['SN', 'Sale No', 'Customer', 'Items', 'Total Payable', 'Paid Amount', 'Sale Date']" emptyText="No sales recorded yet.">
                    @foreach ($recentSales as $idx => $sale)
                        <tr>
                            <td>{{ $idx + 1 }}</td>
                            <td class="fw-semibold">{{ $sale->sale_no }}</td>
                            <td>{{ $sale->customer_name ?? 'Walk-in Customer' }}</td>
                            <td>{{ (int) ($sale->total_items ?? 0) }}</td>
                            <td>{{ $currency }}{{ number_format((float) $sale->total_payable, 2) }}</td>
                            <td>{{ $currency }}{{ number_format((float) $sale->paid_amount, 2) }}</td>
                            <td>{{ $sale->sale_date }}</td>
                        </tr>
                    @endforeach
                </x-patterns.data-grid>
            </x-ui.card>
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
