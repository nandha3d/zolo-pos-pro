@props([
    'expenses' => collect(),
    'categories' => [],
    'paymentMethods' => [],
    'canAdd' => true,
])
<x-layout.app-shell title="Zolo-POS-Pro" header="Expenses">
    <x-patterns.page-header title="Expenses" subtitle="Outlet operating expenses & categories" />

    <div class="row g-3">
        @if ($canAdd)
            <div class="col-12 col-lg-4">
                <x-ui.card title="Record Expense" class="mb-3">
                    <form method="POST" action="{{ route('expenses.store') }}">
                        @csrf
                        <x-ui.field for="category_id" label="Expense Category" :required="true">
                            <x-ui.select id="category_id" name="category_id" :options="$categories" :required="true" />
                        </x-ui.field>
                        <x-ui.field for="payment_id" label="Payment Method" :required="true">
                            <x-ui.select id="payment_id" name="payment_id" :options="$paymentMethods" :required="true" />
                        </x-ui.field>
                        <x-ui.field for="amount" label="Amount" :required="true">
                            <x-ui.input id="amount" name="amount" type="number" step="0.01" :required="true" :value="old('amount')" />
                        </x-ui.field>
                        <x-ui.field for="note" label="Note">
                            <x-ui.input id="note" name="note" :value="old('note')" />
                        </x-ui.field>
                        <x-ui.action-button tone="primary" type="submit" size="sm" icon="wallet" label="Save Expense" />
                    </form>
                </x-ui.card>

                <x-ui.card title="Add Expense Category">
                    <form method="POST" action="{{ route('expenses.categories.store') }}">
                        @csrf
                        <x-ui.field for="name" label="Category Name" :required="true">
                            <x-ui.input id="name" name="name" :required="true" />
                        </x-ui.field>
                        <x-ui.field for="description" label="Description">
                            <x-ui.input id="description" name="description" />
                        </x-ui.field>
                        <x-ui.action-button tone="secondary" type="submit" size="sm" icon="add" label="Save Category" />
                    </form>
                </x-ui.card>
            </div>
        @endif

        <div class="col-12 {{ $canAdd ? 'col-lg-8' : '' }}">
            <x-ui.card title="Expense Ledger">
                <x-patterns.data-grid :columns="['Date', 'Category', 'Amount', 'Note']" emptyText="No expenses recorded yet.">
                    @foreach ($expenses as $exp)
                        <tr>
                            <td>{{ $exp->date }}</td>
                            <td class="fw-semibold">{{ $exp->category_name ?? '—' }}</td>
                            <td>{{ number_format((float) $exp->amount, 2) }}</td>
                            <td>{{ $exp->note }}</td>
                        </tr>
                    @endforeach
                </x-patterns.data-grid>
            </x-ui.card>
        </div>
    </div>
</x-layout.app-shell>
