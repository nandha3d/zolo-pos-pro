<x-layout.app-shell header="Suppliers">
    <x-patterns.page-header title="Suppliers">
        <x-slot:actions>
            @if ($canAdd)
                <x-ui.link-button :href="route('suppliers.create')" variant="primary" size="sm" icon="add" label="Add supplier" />
            @endif
        </x-slot:actions>
    </x-patterns.page-header>

    <x-ui.card title="Supplier List">
        <x-patterns.data-grid :columns="['Supplier', 'Contact', 'Phone', '']">
            @foreach ($suppliers as $supplier)
                <tr>
                    <td><x-ui.link-button :href="route('suppliers.show', $supplier->id)" variant="link" size="xs" :label="$supplier->name" /></td>
                    <td>{{ $supplier->contact_person }}</td>
                    <td>{{ $supplier->phone }}</td>
                    <td>@if ($canEdit)<x-ui.link-button :href="route('suppliers.edit', $supplier->id)" variant="ghost" size="xs" icon="pencil" :label="'Edit ' . $supplier->name" />@endif</td>
                </tr>
            @endforeach
        </x-patterns.data-grid>
    </x-ui.card>
    {{ $suppliers->links('pagination::bootstrap-5') }}
</x-layout.app-shell>
