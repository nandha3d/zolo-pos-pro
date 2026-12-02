@props(['ingredients' => collect(), 'categoryOptions' => [], 'unitOptions' => [], 'canAdd' => false])
<x-layout.app-shell title="Zolo-POS-Pro" header="Ingredients">
    <x-patterns.page-header title="Ingredients" subtitle="Raw materials, unit conversion, and reorder alerts">
        <x-slot:actions>
            <x-ui.link-button :href="route('catalog')" variant="outline" size="sm" label="Food Menus" />
        </x-slot:actions>
    </x-patterns.page-header>

    <div class="row g-3">
        @if ($canAdd)
            <div class="col-12 col-lg-4">
                <x-ui.card title="Add Ingredient">
                    <form method="POST" action="{{ route('catalog.ingredients.store') }}">
                        @csrf
                        <x-ui.field for="code" label="Code" :required="true">
                            <x-ui.input id="code" name="code" :required="true" />
                        </x-ui.field>
                        <x-ui.field for="name" label="Ingredient Name" :required="true">
                            <x-ui.input id="name" name="name" :required="true" />
                        </x-ui.field>
                        @if (! empty($categoryOptions))
                            <x-ui.field for="category_id" label="Category">
                                <x-ui.select id="category_id" name="category_id" :options="$categoryOptions" />
                            </x-ui.field>
                        @endif
                        <x-ui.field for="unit_id" label="Unit" :required="true">
                            <x-ui.select id="unit_id" name="unit_id" :options="$unitOptions" :required="true" />
                        </x-ui.field>
                        <x-ui.field for="purchase_price" label="Purchase Price" :required="true">
                            <x-ui.input id="purchase_price" name="purchase_price" type="number" step="0.01" value="0.00" :required="true" />
                        </x-ui.field>
                        <x-ui.field for="alert_quantity" label="Alert Qty" :required="true">
                            <x-ui.input id="alert_quantity" name="alert_quantity" type="number" step="0.01" value="5" :required="true" />
                        </x-ui.field>
                        <x-ui.action-button tone="primary" type="submit" size="sm" icon="add" label="Save Ingredient" />
                    </form>
                </x-ui.card>
            </div>
        @endif

        <div class="col-12 {{ $canAdd ? 'col-lg-8' : '' }}">
            <x-ui.card title="Ingredients Master">
                <x-patterns.data-grid :columns="['Code', 'Name', 'Category', 'Unit', 'Purchase Price', 'Alert Qty']" emptyText="No ingredients found.">
                    @foreach ($ingredients as $ing)
                        <tr>
                            <td class="fw-semibold">{{ $ing->code }}</td>
                            <td>{{ $ing->name }}</td>
                            <td>{{ $ing->category_name ?? '—' }}</td>
                            <td>{{ $ing->unit_name ?? '—' }}</td>
                            <td>{{ number_format((float) $ing->purchase_price, 2) }}</td>
                            <td>{{ $ing->alert_quantity }}</td>
                        </tr>
                    @endforeach
                </x-patterns.data-grid>
            </x-ui.card>
        </div>
    </div>
</x-layout.app-shell>
