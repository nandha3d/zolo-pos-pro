@props([
    'categories' => collect(),
    'categoryOptions' => [],
    'menus' => collect(),
    'canAdd' => false,
    'canDelete' => false,
])
<x-layout.app-shell title="Zolo-POS-Pro" header="Menu & Catalog">
    <x-patterns.page-header title="Food Menus & Catalog" subtitle="Categories, menu items, pricing, modifiers, and promotions">
        <x-slot:actions>
            <x-ui.button-group ariaLabel="Catalog Sections">
                <x-ui.link-button :href="route('catalog.categories.index')" variant="outline" size="sm" label="Categories" />
                <x-ui.link-button :href="route('catalog.ingredients.index')" variant="outline" size="sm" label="Ingredients" />
                <x-ui.link-button :href="route('catalog.units.index')" variant="outline" size="sm" label="Units" />
                <x-ui.link-button :href="route('catalog.modifiers.index')" variant="outline" size="sm" label="Modifiers" />
                <x-ui.link-button :href="route('promotions.index')" variant="secondary" size="sm" label="Promotions" />
            </x-ui.button-group>
        </x-slot:actions>
    </x-patterns.page-header>

    <div class="row g-3">
        @if ($canAdd)
            <div class="col-12 col-lg-4">
                <x-ui.card title="Add Food Menu">
                    <form method="POST" action="{{ route('catalog.menus.store') }}">
                        @csrf
                        <x-ui.field for="code" label="Item Code" :required="true">
                            <x-ui.input id="code" name="code" :required="true" :value="old('code')" />
                        </x-ui.field>
                        <x-ui.field for="name" label="Item Name" :required="true">
                            <x-ui.input id="name" name="name" :required="true" :value="old('name')" />
                        </x-ui.field>
                        <x-ui.field for="category_id" label="Category" :required="true">
                            <x-ui.select id="category_id" name="category_id" :options="$categoryOptions" :required="true" />
                        </x-ui.field>
                        <x-ui.field for="sale_price" label="Sale Price" :required="true">
                            <x-ui.input id="sale_price" name="sale_price" type="number" step="0.01" :required="true" :value="old('sale_price', '0.00')" />
                        </x-ui.field>
                        <x-ui.field for="product_type" label="Product Type">
                            <x-ui.select id="product_type" name="product_type" :options="[1 => 'Regular', 2 => 'Combo', 3 => 'Pre-Made']" selected="1" />
                        </x-ui.field>
                        <x-ui.field for="veg_item" label="Vegetarian">
                            <x-ui.select id="veg_item" name="veg_item" :options="['Veg No' => 'No', 'Veg Yes' => 'Yes']" selected="Veg No" />
                        </x-ui.field>
                        <x-ui.field for="beverage_item" label="Beverage">
                            <x-ui.select id="beverage_item" name="beverage_item" :options="['Beverage No' => 'No', 'Beverage Yes' => 'Yes']" selected="Beverage No" />
                        </x-ui.field>
                        <x-ui.action-button tone="primary" type="submit" size="sm" icon="add" label="Save Menu Item" />
                    </form>
                </x-ui.card>
            </div>
        @endif

        <div class="col-12 {{ $canAdd ? 'col-lg-8' : '' }}">
            <x-ui.card title="Food Menus">
                <x-patterns.data-grid :columns="['Code', 'Name', 'Category', 'Tags', 'Price', 'Actions']" emptyText="No menus found.">
                    @foreach ($menus as $menu)
                        <tr>
                            <td class="fw-semibold">{{ $menu->code }}</td>
                            <td>{{ $menu->name }}</td>
                            <td>{{ $menu->category_name ?? '—' }}</td>
                            <td>
                                @if ((int) ($menu->product_type ?? 1) === 2)
                                    <x-ui.badge variant="warning">COMBO</x-ui.badge>
                                @elseif (($menu->beverage_item ?? '') === 'Beverage Yes')
                                    <x-ui.badge variant="info">BEV</x-ui.badge>
                                @elseif (($menu->veg_item ?? '') === 'Veg Yes')
                                    <x-ui.badge variant="success">VEG</x-ui.badge>
                                @else
                                    <x-ui.badge variant="info">ITEM</x-ui.badge>
                                @endif
                            </td>
                            <td class="fw-semibold">{{ number_format((float) $menu->sale_price, 2) }}</td>
                            <td>
                                @if ($canDelete)
                                    <form method="POST" action="{{ route('catalog.menus.archive', $menu->id) }}">
                                        @csrf
                                        @method('DELETE')
                                        <x-ui.danger-button mode="soft" type="submit" size="xs" icon="archive" label="Archive" />
                                    </form>
                                @else
                                    <span class="text-muted small">View Only</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </x-patterns.data-grid>
            </x-ui.card>
        </div>
    </div>
</x-layout.app-shell>
