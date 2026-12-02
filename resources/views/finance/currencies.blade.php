@props(['currencies' => collect(), 'paymentMethods' => collect(), 'canAdd' => false])
<x-layout.app-shell title="Zolo-POS-Pro" header="Currencies & Payment Methods">
    <x-patterns.page-header title="Multi-Currency & Payment Methods" subtitle="Exchange rates & tender types" />

    <div class="row g-3">
        @if ($canAdd)
            <div class="col-12 col-lg-4">
                <x-ui.card title="Add Currency">
                    <form method="POST" action="{{ route('finance.currencies.store') }}">
                        @csrf
                        <x-ui.field for="currency" label="Currency Code / Symbol" :required="true">
                            <x-ui.input id="currency" name="currency" :required="true" placeholder="EUR" />
                        </x-ui.field>
                        <x-ui.field for="conversion_rate" label="Conversion Rate" :required="true">
                            <x-ui.input id="conversion_rate" name="conversion_rate" type="number" step="0.0001" value="1.0000" :required="true" />
                        </x-ui.field>
                        <x-ui.action-button tone="primary" type="submit" size="sm" icon="add" label="Add Currency" />
                    </form>
                </x-ui.card>
            </div>
        @endif

        <div class="col-12 {{ $canAdd ? 'col-lg-8' : '' }}">
            <x-ui.card title="Configured Currencies" class="mb-3">
                <x-patterns.data-grid :columns="['Currency', 'Conversion Rate']" emptyText="No alternate currencies configured.">
                    @foreach ($currencies as $curr)
                        <tr>
                            <td class="fw-semibold">{{ $curr->currency }}</td>
                            <td>{{ $curr->conversion_rate }}</td>
                        </tr>
                    @endforeach
                </x-patterns.data-grid>
            </x-ui.card>

            <x-ui.card title="Payment Methods">
                <x-patterns.data-grid :columns="['Method Name', 'Description']" emptyText="No payment methods configured.">
                    @foreach ($paymentMethods as $pm)
                        <tr>
                            <td class="fw-semibold">{{ $pm->name }}</td>
                            <td>{{ $pm->description }}</td>
                        </tr>
                    @endforeach
                </x-patterns.data-grid>
            </x-ui.card>
        </div>
    </div>
</x-layout.app-shell>
