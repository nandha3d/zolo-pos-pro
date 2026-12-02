@props(['adjustments' => collect(), 'ingredientOptions' => [], 'canAdd' => false])
<x-layout.app-shell title="Zolo-POS-Pro" header="Inventory Adjustments">
    <x-patterns.page-header title="Inventory Adjustments" subtitle="Plus / Minus stock reconciliation">
        <x-slot:actions>
            <x-ui.link-button :href="route('inventory')" variant="outline" size="sm" label="Back to Stock" />
        </x-slot:actions>
    </x-patterns.page-header>

    <div class="row g-3">
        @if ($canAdd)
            <div class="col-12 col-lg-4">
                <x-ui.card title="Record Adjustment">
                    <form method="POST" action="{{ route('inventory.adjustments.store') }}">
                        @csrf
                        <x-ui.field for="ingredient_id" label="Ingredient" :required="true">
                            <x-ui.select id="ingredient_id" name="ingredient_id" :options="$ingredientOptions" :required="true" />
                        </x-ui.field>
                        <x-ui.field for="consumption_status" label="Adjustment Type" :required="true">
                            <x-ui.select id="consumption_status" name="consumption_status" :options="['Plus' => 'Plus (+)', 'Minus' => 'Minus (-)']" selected="Plus" :required="true" />
                        </x-ui.field>
                        <x-ui.field for="consumption_amount" label="Quantity" :required="true">
                            <x-ui.input id="consumption_amount" name="consumption_amount" type="number" step="0.001" value="1" :required="true" />
                        </x-ui.field>
                        <x-ui.field for="note" label="Reason / Note">
                            <x-ui.input id="note" name="note" />
                        </x-ui.field>
                        <x-ui.action-button tone="primary" type="submit" size="sm" icon="check" label="Save Adjustment" />
                    </form>
                </x-ui.card>
            </div>
        @endif

        <div class="col-12 {{ $canAdd ? 'col-lg-8' : '' }}">
            <x-ui.card title="Adjustment History">
                <x-patterns.data-grid :columns="['Ref #', 'Date', 'Note']" emptyText="No stock adjustments recorded.">
                    @foreach ($adjustments as $adj)
                        <tr>
                            <td class="fw-semibold">{{ $adj->reference_no }}</td>
                            <td>{{ $adj->date }}</td>
                            <td>{{ $adj->note }}</td>
                        </tr>
                    @endforeach
                </x-patterns.data-grid>
            </x-ui.card>
        </div>
    </div>
</x-layout.app-shell>
