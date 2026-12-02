@props(['transfers' => collect(), 'outletId' => 0, 'outletOptions' => [], 'ingredientOptions' => [], 'canAdd' => false])
<x-layout.app-shell title="Zolo-POS-Pro" header="Stock Transfers">
    <x-patterns.page-header title="Inter-Outlet Transfers" subtitle="Dispatch, accept, or reject stock transfers between outlets">
        <x-slot:actions>
            <x-ui.link-button :href="route('inventory')" variant="outline" size="sm" label="Back to Stock" />
        </x-slot:actions>
    </x-patterns.page-header>

    <div class="row g-3">
        @if ($canAdd)
            <div class="col-12 col-lg-4">
                <x-ui.card title="Dispatch Transfer">
                    <form method="POST" action="{{ route('inventory.transfers.store') }}">
                        @csrf
                        <x-ui.field for="to_outlet_id" label="Destination Outlet" :required="true">
                            <x-ui.select id="to_outlet_id" name="to_outlet_id" :options="$outletOptions" :required="true" />
                        </x-ui.field>
                        <x-ui.field for="ingredient_id" label="Ingredient" :required="true">
                            <x-ui.select id="ingredient_id" name="ingredient_id" :options="$ingredientOptions" :required="true" />
                        </x-ui.field>
                        <x-ui.field for="quantity_amount" label="Quantity" :required="true">
                            <x-ui.input id="quantity_amount" name="quantity_amount" type="number" step="0.001" value="1" :required="true" />
                        </x-ui.field>
                        <x-ui.field for="note" label="Transfer Note">
                            <x-ui.input id="note" name="note" />
                        </x-ui.field>
                        <x-ui.action-button tone="primary" type="submit" size="sm" icon="truck" label="Dispatch Transfer" />
                    </form>
                </x-ui.card>
            </div>
        @endif

        <div class="col-12 {{ $canAdd ? 'col-lg-8' : '' }}">
            <x-ui.card title="Transfers">
                <x-patterns.data-grid :columns="['Ref #', 'Date', 'From', 'To', 'Status', 'Action']" emptyText="No stock transfers found.">
                    @foreach ($transfers as $tr)
                        <tr>
                            <td class="fw-semibold">{{ $tr->reference_no }}</td>
                            <td>{{ $tr->date }}</td>
                            <td>{{ $tr->from_outlet ?? '—' }}</td>
                            <td>{{ $tr->to_outlet ?? '—' }}</td>
                            <td>
                                @if ((int) $tr->status === 1)
                                    <x-ui.badge variant="success">Received</x-ui.badge>
                                @elseif ((int) $tr->status === 3)
                                    <x-ui.badge variant="danger">Rejected</x-ui.badge>
                                @else
                                    <x-ui.badge variant="warning">In Transit</x-ui.badge>
                                @endif
                            </td>
                            <td>
                                @if ((int) $tr->status === 2 && (int) $tr->to_outlet_id === (int) $outletId)
                                    <div class="d-flex gap-1">
                                        <form method="POST" action="{{ route('inventory.transfers.receive', $tr->id) }}">
                                            @csrf
                                            <x-ui.input name="decision" type="hidden" value="accept" />
                                            <x-ui.action-button tone="secondary" type="submit" size="xs" icon="check" label="Accept" />
                                        </form>
                                        <form method="POST" action="{{ route('inventory.transfers.receive', $tr->id) }}">
                                            @csrf
                                            <x-ui.input name="decision" type="hidden" value="reject" />
                                            <x-ui.danger-button mode="soft" type="submit" size="xs" icon="trash" label="Reject" />
                                        </form>
                                    </div>
                                @else
                                    <span class="text-muted small">—</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </x-patterns.data-grid>
            </x-ui.card>
        </div>
    </div>
</x-layout.app-shell>
