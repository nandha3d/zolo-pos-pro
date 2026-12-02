@props(['dues' => collect(), 'customerOptions' => [], 'paymentOptions' => [], 'canAdd' => false])
<x-layout.app-shell title="Zolo-POS-Pro" header="Customer Due Receives">
    <x-patterns.page-header title="Customer Due Receives" subtitle="Collect outstanding customer balances" />

    <div class="row g-3">
        @if ($canAdd)
            <div class="col-12 col-lg-4">
                <x-ui.card title="Collect Customer Due">
                    <form method="POST" action="{{ route('finance.customer-dues.store') }}">
                        @csrf
                        <x-ui.field for="customer_id" label="Customer" :required="true">
                            <x-ui.select id="customer_id" name="customer_id" :options="$customerOptions" :required="true" />
                        </x-ui.field>
                        <x-ui.field for="payment_id" label="Payment Method" :required="true">
                            <x-ui.select id="payment_id" name="payment_id" :options="$paymentOptions" :required="true" />
                        </x-ui.field>
                        <x-ui.field for="amount" label="Amount" :required="true">
                            <x-ui.input id="amount" name="amount" type="number" step="0.01" :required="true" />
                        </x-ui.field>
                        <x-ui.field for="note" label="Note">
                            <x-ui.input id="note" name="note" />
                        </x-ui.field>
                        <x-ui.action-button tone="primary" type="submit" size="sm" icon="check" label="Save Receipt" />
                    </form>
                </x-ui.card>
            </div>
        @endif

        <div class="col-12 {{ $canAdd ? 'col-lg-8' : '' }}">
            <x-ui.card title="Due Receipts">
                <x-patterns.data-grid :columns="['Ref #', 'Date', 'Customer', 'Amount', 'Note']" emptyText="No customer due receipts recorded.">
                    @foreach ($dues as $due)
                        <tr>
                            <td class="fw-semibold">{{ $due->reference_no }}</td>
                            <td>{{ $due->only_date }}</td>
                            <td>{{ $due->customer_name ?? '—' }}</td>
                            <td>{{ number_format((float) $due->amount, 2) }}</td>
                            <td>{{ $due->note }}</td>
                        </tr>
                    @endforeach
                </x-patterns.data-grid>
            </x-ui.card>
        </div>
    </div>
</x-layout.app-shell>
