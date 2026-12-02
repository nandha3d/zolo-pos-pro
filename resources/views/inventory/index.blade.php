@props(['ingredients' => collect(), 'stockRows' => []])
<x-layout.app-shell title="Zolo-POS-Pro" header="Inventory & Stock Alerts">
    <x-patterns.page-header title="Inventory & Stock" subtitle="Outlet live balances, low-stock alerts, adjustments, wastes, transfers & production">
        <x-slot:actions>
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('inventory.adjustments.index') }}" class="btn z-btn z-btn--quiet btn-sm">Adjustments</a>
                <a href="{{ route('inventory.wastes.index') }}" class="btn z-btn z-btn--quiet btn-sm">Waste</a>
                <a href="{{ route('inventory.transfers.index') }}" class="btn z-btn z-btn--quiet btn-sm">Transfers</a>
                <a href="{{ route('inventory.productions.index') }}" class="btn z-btn z-btn--secondary btn-sm">Production</a>
            </div>
        </x-slot:actions>
    </x-patterns.page-header>

    <x-ui.card title="Ingredients Stock & Alerts">
        <x-patterns.data-grid :columns="['Code', 'Ingredient', 'Category', 'Current Stock', 'Alert Qty', 'Status']" emptyText="No ingredients found.">
            @foreach ($stockRows as $row)
                <tr>
                    <td class="fw-semibold">{{ $row['code'] ?? '' }}</td>
                    <td>{{ $row['name'] ?? '' }}</td>
                    <td>{{ $row['category_name'] ?? '—' }}</td>
                    <td class="fw-semibold">{{ number_format((float) ($row['consumption_unit_stock'] ?? 0), 3) }} {{ $row['consumption_unit'] ?? '' }}</td>
                    <td>{{ $row['alert_quantity'] ?? 0 }}</td>
                    <td>
                        @if (! empty($row['low_stock_alert']))
                            <x-ui.badge variant="danger">Low Stock</x-ui.badge>
                        @else
                            <x-ui.badge variant="success">Healthy</x-ui.badge>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-patterns.data-grid>
    </x-ui.card>
</x-layout.app-shell>
