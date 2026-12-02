<x-layout.app-shell header="Supplier details">
    <x-patterns.page-header :title="$supplier->name">
        <x-slot:actions>
            <x-ui.link-button :href="route('suppliers.index')" variant="outline" size="sm" label="All suppliers" />
            @if ($canEdit)
                <x-ui.link-button :href="route('suppliers.edit', $supplier->id)" variant="secondary" size="sm" icon="pencil" label="Edit supplier" />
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
                <x-ui.danger-button mode="soft" type="submit" size="sm" icon="archive" label="Archive supplier" />
            </form>
        @endif
    </x-ui.card>
</x-layout.app-shell>
