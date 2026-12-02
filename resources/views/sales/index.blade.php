@props([
    'sales' => [],
])
<x-layout.app-shell title="Zolo-POS- Pro" header="Sale List">
    <x-patterns.page-header title="Sale List" />
    <x-ui.card>
        <x-patterns.data-grid id="sales-list-table" :columns="['Sale No', 'Date', 'Customer', 'Payment Method', 'Total Payable', 'Actions']" emptyText="No sales found.">
            @foreach ($sales as $sale)
                <tr>
                    <td>{{ $sale['sale_no'] ?? '' }}</td>
                    <td>{{ $sale['sale_date'] ?? '' }}</td>
                    <td>{{ $sale['customer_name'] ?? '' }}</td>
                    <td class="payment-method-cell">{{ $sale['payment_method_display'] ?? '' }}</td>
                    <td>{{ $sale['total_payable'] ?? '0.00' }}</td>
                    <td class="text-end">
                        <a href="{{ $sale['refund_url'] ?? '#' }}" class="btn z-btn z-btn--danger btn-sm">Refund</a>
                    </td>
                </tr>
            @endforeach
        </x-patterns.data-grid>
    </x-ui.card>
</x-layout.app-shell>
