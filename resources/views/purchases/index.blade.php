<x-layout.app-shell header="Purchases">
    <x-patterns.page-header title="Purchases">
        <x-slot:actions>
            @if ($canAdd)
                <x-ui.link-button :href="route('purchases.create')" variant="primary" size="sm" icon="add" label="Record purchase" />
            @endif
        </x-slot:actions>
    </x-patterns.page-header>

    <x-ui.card title="Purchase History">
        <x-patterns.data-grid :columns="['Reference', 'Date', 'Supplier', 'Total', 'Paid', 'Due']">
            @foreach ($purchases as $purchase)
                <tr>
                    <td>
                        @if ($canViewDetails)
                            <a href="{{ route('purchases.show', $purchase->id) }}">{{ $purchase->reference_no ?: $purchase->id }}</a>
                        @else
                            {{ $purchase->reference_no ?: $purchase->id }}
                        @endif
                    </td>
                    <td>{{ $purchase->date }}</td>
                    <td>{{ $purchase->supplier_name }}</td>
                    <td>{{ $purchase->grand_total }}</td>
                    <td>{{ $purchase->paid }}</td>
                    <td>{{ $purchase->due }}</td>
                </tr>
            @endforeach
        </x-patterns.data-grid>
    </x-ui.card>
    {{ $purchases->links('pagination::bootstrap-5') }}
</x-layout.app-shell>
