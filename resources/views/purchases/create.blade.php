<x-layout.app-shell header="Record purchase">
    <x-patterns.page-header title="Record purchase" />

    @if ($errors->any())
        <x-ui.alert variant="danger">
            <ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </x-ui.alert>
    @endif
    <x-ui.card>
        <form method="POST" action="{{ route('purchases.store') }}" id="purchase-form">
            @csrf
            <x-ui.input type="hidden" name="client_operation_id" :value="$operationId" />
            <x-ui.field for="supplier_id" label="Supplier" required>
                <x-ui.select name="supplier_id" :options="['' => 'Select supplier'] + $suppliers" :selected="old('supplier_id')" required />
            </x-ui.field>
            <x-ui.field for="date" label="Date">
                <x-ui.input name="date" type="date" :value="old('date')" />
            </x-ui.field>

            <h2 class="h6">Ingredients</h2>
            <div id="purchase-items">
                @foreach ($items as $index => $item)
                    @include('purchases.item', ['index' => $index, 'item' => $item])
                @endforeach
            </div>
            <template id="purchase-item-template">
                @include('purchases.item', ['index' => '__index__', 'item' => []])
            </template>
            <x-ui.button id="purchase-add-item" variant="outline" size="sm" icon="add" label="Add ingredient" />

            <div class="mt-3">
                <x-ui.field for="other" label="Other charges">
                    <x-ui.input name="other" :value="old('other')" inputmode="decimal" />
                </x-ui.field>
                <x-ui.field for="paid" label="Amount paid">
                    <x-ui.input name="paid" :value="old('paid')" inputmode="decimal" />
                </x-ui.field>
                <x-ui.field for="payment_id" label="Payment method">
                    <x-ui.select name="payment_id" :options="['' => 'Default'] + $paymentMethods" :selected="old('payment_id')" />
                </x-ui.field>
                <x-ui.field for="note" label="Note">
                    <x-ui.input name="note" :value="old('note')" maxlength="200" />
                </x-ui.field>
            </div>
            <x-ui.action-button tone="primary" type="submit" size="sm" icon="check" label="Save purchase" />
        </form>
    </x-ui.card>
</x-layout.app-shell>
