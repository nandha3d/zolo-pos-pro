@props(['productions' => collect(), 'ingredientOptions' => [], 'canAdd' => false])
<x-layout.app-shell title="Zolo-POS-Pro" header="Pre-Made Production">
    <x-patterns.page-header title="Pre-Made Food Production" subtitle="Batch preparation & ingredient stock posting">
        <x-slot:actions>
            <x-ui.link-button :href="route('inventory')" variant="outline" size="sm" label="Back to Stock" />
        </x-slot:actions>
    </x-patterns.page-header>

    <div class="row g-3">
        @if ($canAdd)
            <div class="col-12 col-lg-4">
                <x-ui.card title="Record Production">
                    <form method="POST" action="{{ route('inventory.productions.store') }}">
                        @csrf
                        <x-ui.field for="ingredient_id" label="Pre-Made / Ingredient" :required="true">
                            <x-ui.select id="ingredient_id" name="ingredient_id" :options="$ingredientOptions" :required="true" />
                        </x-ui.field>
                        <x-ui.field for="quantity_amount" label="Produced Quantity" :required="true">
                            <x-ui.input id="quantity_amount" name="quantity_amount" type="number" step="0.001" value="1" :required="true" />
                        </x-ui.field>
                        <x-ui.action-button tone="primary" type="submit" size="sm" icon="box" label="Save Production" />
                    </form>
                </x-ui.card>
            </div>
        @endif

        <div class="col-12 {{ $canAdd ? 'col-lg-8' : '' }}">
            <x-ui.card title="Production Batches">
                <x-patterns.data-grid :columns="['Ref #', 'Date', 'Status']" emptyText="No productions recorded.">
                    @foreach ($productions as $prod)
                        <tr>
                            <td class="fw-semibold">{{ $prod->reference_no }}</td>
                            <td>{{ $prod->date }}</td>
                            <td><x-ui.badge variant="success">Completed</x-ui.badge></td>
                        </tr>
                    @endforeach
                </x-patterns.data-grid>
            </x-ui.card>
        </div>
    </div>
</x-layout.app-shell>
