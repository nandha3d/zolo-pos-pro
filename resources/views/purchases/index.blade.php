@props([
    'purchases' => collect(),
    'suppliers' => [],
    'ingredients' => [],
])
<x-layout.app-shell title="Zolo-POS-Pro" header="Purchases">
    <x-patterns.page-header title="Purchases" subtitle="Outlet purchase ledger & atomic stock intake" />

    <div class="row g-3">
        <div class="col-12 col-lg-4">
            <x-ui.card title="Record Purchase">
                <form method="POST" action="{{ route('purchases.store') }}">
                    @csrf
                    <x-ui.field for="supplier_id" label="Supplier" :required="true">
                        <x-ui.select id="supplier_id" name="supplier_id" :options="$suppliers" :required="true" />
                    </x-ui.field>
                    <x-ui.field for="ingredient_id" label="Ingredient" :required="true">
                        <x-ui.select id="ingredient_id" name="ingredient_id" :options="$ingredients" :required="true" />
                    </x-ui.field>
                    <x-ui.field for="quantity_amount" label="Quantity" :required="true">
                        <x-ui.input id="quantity_amount" name="quantity_amount" type="number" step="0.001" :required="true" :value="old('quantity_amount', '1')" />
                    </x-ui.field>
                    <x-ui.field for="unit_price" label="Unit Price" :required="true">
                        <x-ui.input id="unit_price" name="unit_price" type="number" step="0.01" :required="true" :value="old('unit_price', '0.00')" />
                    </x-ui.field>
                    <x-ui.field for="paid" label="Paid Amount">
                        <x-ui.input id="paid" name="paid" type="number" step="0.01" :value="old('paid', '0.00')" />
                    </x-ui.field>
                    <x-ui.field for="note" label="Note">
                        <x-ui.input id="note" name="note" :value="old('note')" />
                    </x-ui.field>
                    <x-ui.button type="submit" variant="primary" size="sm" icon="add" label="Save Purchase" />
                </form>
            </x-ui.card>
        </div>

        <div class="col-12 col-lg-8">
            <x-ui.card title="Purchase History">
                <x-patterns.data-grid :columns="['Ref #', 'Date', 'Supplier', 'Grand Total', 'Paid', 'Due']" emptyText="No purchases recorded yet.">
                    @foreach ($purchases as $purchase)
                        <tr>
                            <td class="fw-semibold">{{ $purchase->reference_no }}</td>
                            <td>{{ $purchase->date }}</td>
                            <td>{{ $purchase->supplier_name ?? '—' }}</td>
                            <td>{{ number_format((float) $purchase->grand_total, 2) }}</td>
                            <td>{{ number_format((float) $purchase->paid, 2) }}</td>
                            <td>{{ number_format((float) $purchase->due, 2) }}</td>
                        </tr>
                    @endforeach
                </x-patterns.data-grid>
            </x-ui.card>
        </div>
    </div>
</x-layout.app-shell>
