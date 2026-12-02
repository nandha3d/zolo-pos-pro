<x-layout.app-shell header="Supplier details">
    <x-patterns.page-header :title="$supplier->name">
        <x-slot:actions>
            <a href="{{ route('suppliers.index') }}">All suppliers</a>
            @if ($canEdit)
                <a href="{{ route('suppliers.edit', $supplier->id) }}">Edit supplier</a>
            @endif
        </x-slot:actions>
    </x-patterns.page-header>

    <x-ui.card>
        <dl>
            <dt>Contact person</dt><dd>{{ $supplier->contact_person }}</dd>
            <dt>Phone</dt><dd>{{ $supplier->phone }}</dd>
            <dt>Email</dt><dd>{{ $supplier->email }}</dd>
            <dt>Address</dt><dd>{{ $supplier->address }}</dd>
            <dt>Description</dt><dd>{{ $supplier->description }}</dd>
        </dl>
        @if ($canArchive)
            @error('supplier')<x-ui.alert variant="danger">{{ $message }}</x-ui.alert>@enderror
            <form method="POST" action="{{ route('suppliers.archive', $supplier->id) }}">
                @csrf
                @method('DELETE')
                <x-ui.button type="submit" variant="danger" label="Archive supplier" />
            </form>
        @endif
    </x-ui.card>
</x-layout.app-shell>
