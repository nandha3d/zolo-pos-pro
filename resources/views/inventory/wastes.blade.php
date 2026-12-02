@props(['wastes' => collect(), 'ingredientOptions' => [], 'canAdd' => false])
<x-layout.app-shell title="Zolo-POS-Pro" header="Stock Waste">
    <x-patterns.page-header title="Stock Waste & Spoilage" subtitle="Outlet wastage tracking & cost loss">
        <x-slot:actions>
            <x-ui.link-button :href="route('inventory')" variant="outline" size="sm" label="Back to Stock" />
        </x-slot:actions>
    </x-patterns.page-header>

    <div class="row g-3">
        @if ($canAdd)
            <div class="col-12 col-lg-4">
                <x-ui.card title="Record Waste">
                    <form method="POST" action="{{ route('inventory.wastes.store') }}">
                        @csrf
                        <x-ui.field for="ingredient_id" label="Ingredient" :required="true">
                            <x-ui.select id="ingredient_id" name="ingredient_id" :options="$ingredientOptions" :required="true" />
                        </x-ui.field>
                        <x-ui.field for="waste_amount" label="Waste Quantity" :required="true">
                            <x-ui.input id="waste_amount" name="waste_amount" type="number" step="0.001" value="1" :required="true" />
                        </x-ui.field>
                        <x-ui.field for="note" label="Reason / Note">
                            <x-ui.input id="note" name="note" />
                        </x-ui.field>
                        <x-ui.danger-button mode="soft" type="submit" size="sm" icon="trash" label="Record Waste" />
                    </form>
                </x-ui.card>
            </div>
        @endif

        <div class="col-12 {{ $canAdd ? 'col-lg-8' : '' }}">
            <x-ui.card title="Waste Ledger">
                <x-patterns.data-grid :columns="['Ref #', 'Date', 'Total Loss', 'Note']" emptyText="No waste entries recorded.">
                    @foreach ($wastes as $waste)
                        <tr>
                            <td class="fw-semibold">{{ $waste->reference_no }}</td>
                            <td>{{ $waste->date }}</td>
                            <td>{{ number_format((float) $waste->total_loss, 2) }}</td>
                            <td>{{ $waste->note }}</td>
                        </tr>
                    @endforeach
                </x-patterns.data-grid>
            </x-ui.card>
        </div>
    </div>
</x-layout.app-shell>
