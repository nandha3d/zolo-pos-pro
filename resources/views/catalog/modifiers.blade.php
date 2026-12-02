@props(['modifiers' => collect(), 'canAdd' => false])
<x-layout.app-shell title="Zolo-POS-Pro" header="Modifiers">
    <x-patterns.page-header title="Menu Modifiers" subtitle="Add-ons, toppings, and extra charges">
        <x-slot:actions>
            <a href="{{ route('catalog') }}" class="btn z-btn z-btn--quiet btn-sm">Food Menus</a>
        </x-slot:actions>
    </x-patterns.page-header>

    <div class="row g-3">
        @if ($canAdd)
            <div class="col-12 col-lg-4">
                <x-ui.card title="Add Modifier">
                    <form method="POST" action="{{ route('catalog.modifiers.store') }}">
                        @csrf
                        <x-ui.field for="name" label="Modifier Name" :required="true">
                            <x-ui.input id="name" name="name" :required="true" />
                        </x-ui.field>
                        <x-ui.field for="price" label="Price" :required="true">
                            <x-ui.input id="price" name="price" type="number" step="0.01" value="0.00" :required="true" />
                        </x-ui.field>
                        <x-ui.field for="description" label="Description">
                            <x-ui.input id="description" name="description" />
                        </x-ui.field>
                        <x-ui.button type="submit" variant="primary" size="sm" icon="add" label="Save Modifier" />
                    </form>
                </x-ui.card>
            </div>
        @endif

        <div class="col-12 {{ $canAdd ? 'col-lg-8' : '' }}">
            <x-ui.card title="Modifiers List">
                <x-patterns.data-grid :columns="['Name', 'Price', 'Description']" emptyText="No modifiers found.">
                    @foreach ($modifiers as $mod)
                        <tr>
                            <td class="fw-semibold">{{ $mod->name }}</td>
                            <td>{{ number_format((float) $mod->price, 2) }}</td>
                            <td>{{ $mod->description }}</td>
                        </tr>
                    @endforeach
                </x-patterns.data-grid>
            </x-ui.card>
        </div>
    </div>
</x-layout.app-shell>
