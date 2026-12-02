@props(['units' => collect(), 'canAdd' => false])
<x-layout.app-shell title="Zolo-POS-Pro" header="Units">
    <x-patterns.page-header title="Measurement Units" subtitle="Purchase & consumption units">
        <x-slot:actions>
            <x-ui.link-button :href="route('catalog')" variant="outline" size="sm" label="Food Menus" />
        </x-slot:actions>
    </x-patterns.page-header>

    <div class="row g-3">
        @if ($canAdd)
            <div class="col-12 col-lg-4">
                <x-ui.card title="Add Unit">
                    <form method="POST" action="{{ route('catalog.units.store') }}">
                        @csrf
                        <x-ui.field for="unit_name" label="Unit Short Name" :required="true">
                            <x-ui.input id="unit_name" name="unit_name" :required="true" />
                        </x-ui.field>
                        <x-ui.field for="description" label="Description">
                            <x-ui.input id="description" name="description" />
                        </x-ui.field>
                        <x-ui.action-button tone="primary" type="submit" size="sm" icon="add" label="Save Unit" />
                    </form>
                </x-ui.card>
            </div>
        @endif

        <div class="col-12 {{ $canAdd ? 'col-lg-8' : '' }}">
            <x-ui.card title="Units">
                <x-patterns.data-grid :columns="['Unit Name', 'Description']" emptyText="No units defined.">
                    @foreach ($units as $unit)
                        <tr>
                            <td class="fw-semibold">{{ $unit->unit_name }}</td>
                            <td>{{ $unit->description }}</td>
                        </tr>
                    @endforeach
                </x-patterns.data-grid>
            </x-ui.card>
        </div>
    </div>
</x-layout.app-shell>
