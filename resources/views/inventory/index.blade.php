@props(['ingredients' => collect(), 'stockRows' => []])
<x-layout.app-shell title="Zolo-POS-Pro" header="Inventory & Stock Alerts">
    <x-patterns.page-header title="Inventory & Stock" subtitle="Outlet live balances, low-stock alerts, adjustments, wastes, transfers & production">
        <x-slot:actions>
            <x-ui.button-group ariaLabel="Inventory Operations">
                <x-ui.link-button :href="route('inventory.adjustments.index')" variant="outline" size="sm" label="Adjustments" />
                <x-ui.link-button :href="route('inventory.wastes.index')" variant="outline" size="sm" label="Waste" />
                <x-ui.link-button :href="route('inventory.transfers.index')" variant="outline" size="sm" label="Transfers" />
                <x-ui.link-button :href="route('inventory.productions.index')" variant="secondary" size="sm" label="Production" />
            </x-ui.button-group>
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
