<x-layout.app-shell :header="$supplier ? 'Edit supplier' : 'Add supplier'">
    <x-patterns.page-header :title="$supplier ? 'Edit supplier' : 'Add supplier'" />
    <x-ui.card>
        <form method="POST" action="{{ $supplier ? route('suppliers.update', $supplier->id) : route('suppliers.store') }}">
            @csrf
            @if ($supplier)
                @method('PUT')
            @endif
            @foreach ([
                'name' => ['Name', 'text', 50, true],
                'contact_person' => ['Contact person', 'text', 50, true],
                'phone' => ['Phone', 'tel', 50, true],
                'email' => ['Email', 'email', 100, false],
                'address' => ['Address', 'text', 300, false],
                'description' => ['Description', 'text', 500, false],
            ] as $key => [$label, $type, $length, $required])
                <x-ui.field :for="$key" :label="$label" :required="$required" :error="$errors->first($key)">
                    <x-ui.input :name="$key" :type="$type" :maxlength="$length" :required="$required"
                        :value="old($key, $supplier->{$key} ?? '')" />
                </x-ui.field>
            @endforeach
            <x-ui.action-button tone="primary" type="submit" size="sm" icon="check" label="Save supplier" />
        </form>
    </x-ui.card>
</x-layout.app-shell>
