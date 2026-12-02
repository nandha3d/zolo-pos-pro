<x-layout.app-shell header="Purchase details">
    <x-patterns.page-header :title="'Purchase ' . ($purchase->reference_no ?: $purchase->id)" />
    <x-ui.card>
        <dl>
            <dt>Supplier</dt><dd>{{ $purchase->supplier_name }}</dd>
            <dt>Date</dt><dd>{{ $purchase->date }}</dd>
            <dt>Subtotal</dt><dd>{{ number_format((float) $purchase->subtotal, 2) }}</dd>
            <dt>Other charges</dt><dd>{{ number_format((float) $purchase->other, 2) }}</dd>
            <dt>Total</dt><dd>{{ number_format((float) $purchase->grand_total, 2) }}</dd>
            <dt>Paid</dt><dd>{{ number_format((float) $purchase->paid, 2) }}</dd>
            <dt>Due</dt><dd>{{ number_format((float) $purchase->due, 2) }}</dd>
            <dt>Note</dt><dd>{{ $purchase->note }}</dd>
        </dl>
        <x-patterns.data-grid :columns="['Ingredient', 'Quantity', 'Unit price', 'Total']">
            @foreach ($items as $item)
                <tr>
                    <td>{{ $item->ingredient_name ?? $item->ingredient_id }}</td>
                    <td>{{ $item->quantity_amount }}</td>
                    <td>{{ $item->unit_price }}</td>
                    <td>{{ $item->total }}</td>
                </tr>
            @endforeach
        </x-patterns.data-grid>
    </x-ui.card>
</x-layout.app-shell>
