<x-layout.app-shell header="Suppliers">
    <x-patterns.page-header title="Suppliers">
        <x-slot:actions>
            @if ($canAdd)
                <a href="{{ route('suppliers.create') }}">Add supplier</a>
            @endif
        </x-slot:actions>
    </x-patterns.page-header>

    <x-ui.card title="Supplier List">
        <x-patterns.data-grid :columns="['Supplier', 'Contact', 'Phone', '']">
            @foreach ($suppliers as $supplier)
                <tr>
                    <td><a href="{{ route('suppliers.show', $supplier->id) }}">{{ $supplier->name }}</a></td>
                    <td>{{ $supplier->contact_person }}</td>
                    <td>{{ $supplier->phone }}</td>
                    <td>@if ($canEdit)<a href="{{ route('suppliers.edit', $supplier->id) }}">Edit {{ $supplier->name }}</a>@endif</td>
                </tr>
            @endforeach
        </x-patterns.data-grid>
    </x-ui.card>
    {{ $suppliers->links('pagination::bootstrap-5') }}
</x-layout.app-shell>
