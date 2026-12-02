@props(['payments' => collect(), 'supplierOptions' => [], 'paymentOptions' => [], 'canAdd' => false])
<x-layout.app-shell title="Zolo-POS-Pro" header="Supplier Payments">
    <x-patterns.page-header title="Supplier Due Payments" subtitle="Settle vendor payable balances" />

    <div class="row g-3">
        @if ($canAdd)
            <div class="col-12 col-lg-4">
                <x-ui.card title="Record Supplier Payment">
                    <form method="POST" action="{{ route('finance.supplier-payments.store') }}">
                        @csrf
                        <x-ui.field for="supplier_id" label="Supplier" :required="true">
                            <x-ui.select id="supplier_id" name="supplier_id" :options="$supplierOptions" :required="true" />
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
                        <x-ui.action-button tone="primary" type="submit" size="sm" icon="check" label="Save Payment" />
                    </form>
                </x-ui.card>
            </div>
        @endif

        <div class="col-12 {{ $canAdd ? 'col-lg-8' : '' }}">
            <x-ui.card title="Supplier Payments Ledger">
                <x-patterns.data-grid :columns="['Date', 'Supplier', 'Amount', 'Note']" emptyText="No supplier payments recorded.">
                    @foreach ($payments as $pay)
                        <tr>
                            <td>{{ $pay->date }}</td>
                            <td class="fw-semibold">{{ $pay->supplier_name ?? '—' }}</td>
                            <td>{{ number_format((float) $pay->amount, 2) }}</td>
                            <td>{{ $pay->note }}</td>
                        </tr>
                    @endforeach
                </x-patterns.data-grid>
            </x-ui.card>
        </div>
    </div>
</x-layout.app-shell>
