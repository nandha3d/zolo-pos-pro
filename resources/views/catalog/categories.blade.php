@props(['categories' => collect(), 'canAdd' => false])
<x-layout.app-shell title="Zolo-POS-Pro" header="Food Menu Categories">
    <x-patterns.page-header title="Food Menu Categories" subtitle="Catalog category grouping & POS display ordering">
        <x-slot:actions>
            <x-ui.link-button :href="route('catalog')" variant="outline" size="sm" label="Back to Catalog" />
        </x-slot:actions>
    </x-patterns.page-header>

    <div class="row g-3">
        @if ($canAdd)
            <div class="col-12 col-lg-4">
                <x-ui.card title="Add Category">
                    <form method="POST" action="{{ route('catalog.categories.store') }}">
                        @csrf
                        <x-ui.field for="category_name" label="Category Name" :required="true">
                            <x-ui.input id="category_name" name="category_name" :required="true" />
                        </x-ui.field>
                        <x-ui.field for="description" label="Description">
                            <x-ui.input id="description" name="description" />
                        </x-ui.field>
                        <x-ui.field for="order_by" label="Sort Order">
                            <x-ui.input id="order_by" name="order_by" type="number" value="0" />
                        </x-ui.field>
                        <x-ui.action-button tone="primary" type="submit" size="sm" icon="add" label="Save Category" />
                    </form>
                </x-ui.card>
            </div>
        @endif

        <div class="col-12 {{ $canAdd ? 'col-lg-8' : '' }}">
            <x-ui.card title="Categories List">
                <x-patterns.data-grid :columns="['Name', 'Description', 'Order']" emptyText="No categories found.">
                    @foreach ($categories as $cat)
                        <tr>
                            <td class="fw-semibold">{{ $cat->category_name }}</td>
                            <td>{{ $cat->description }}</td>
                            <td>{{ (int) $cat->order_by }}</td>
                        </tr>
                    @endforeach
                </x-patterns.data-grid>
            </x-ui.card>
        </div>
    </div>
</x-layout.app-shell>
