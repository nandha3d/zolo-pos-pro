@props(['activeRegister' => null, 'summary' => [], 'counters' => []])
<x-layout.app-shell title="Zolo-POS-Pro" header="Cash Register">
    <x-patterns.page-header title="Cash Register" subtitle="Open register shift, reconcile cash, and close drawer" />

    <div class="row g-3">
        <div class="col-12 col-lg-5">
            @if ($activeRegister)
                <x-ui.card title="Close Open Register #{{ $activeRegister->id }}">
                    <x-ui.alert variant="success">
                        Register #{{ $activeRegister->id }} is <strong>Open</strong> (Opening Balance: {{ number_format((float) $activeRegister->opening_balance, 2) }}).
                    </x-ui.alert>
                    <form method="POST" action="{{ route('register.close') }}">
                        @csrf
                        <x-ui.field for="closing_balance" label="Counted Closing Balance (Optional)">
                            <x-ui.input id="closing_balance" name="closing_balance" type="number" step="0.01" :value="$summary['expected_cash'] ?? $activeRegister->opening_balance" />
                        </x-ui.field>
                        <x-ui.danger-button mode="soft" type="submit" size="sm" icon="lock" label="Close Register" />
                    </form>
                </x-ui.card>
            @else
                <x-ui.card title="Open Register">
                    <x-ui.alert variant="warning">
                        No open register found for the current outlet.
                    </x-ui.alert>
                    <form method="POST" action="{{ route('register.open') }}">
                        @csrf
                        <x-ui.field for="counter_id" label="POS Counter" :required="true">
                            <x-ui.select id="counter_id" name="counter_id" :options="$counters ?: [1 => 'Counter 1']" :required="true" />
                        </x-ui.field>
                        <x-ui.field for="opening_balance" label="Opening Float" :required="true">
                            <x-ui.input id="opening_balance" name="opening_balance" type="number" step="0.01" value="0.00" :required="true" />
                        </x-ui.field>
                        <x-ui.action-button tone="primary" type="submit" size="sm" icon="wallet" label="Open Register" />
                    </form>
                </x-ui.card>
            @endif
        </div>

        <div class="col-12 col-lg-7">
            <x-ui.card title="Shift Summary">
                @if (! empty($summary['register']))
                    <x-patterns.metric-card label="Expected Drawer Cash" :value="number_format((float) ($summary['expected_cash'] ?? 0), 2)" />
                @else
                    <p class="text-muted mb-0">Open a register shift to track cash and payment method totals.</p>
                @endif
            </x-ui.card>
        </div>
    </div>
</x-layout.app-shell>
