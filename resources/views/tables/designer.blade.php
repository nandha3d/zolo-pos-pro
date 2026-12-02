@props(['tables' => collect(), 'areas' => [], 'issuedQr' => null])
<x-layout.app-shell title="Zolo-POS-Pro" header="Tables & Floor Layout">
    <x-patterns.page-header title="Table Floor Plan & QR Self-Order" subtitle="Manage dining tables and issue signed customer self-order QR URLs">
        <x-slot:actions>
            <x-ui.action-button id="save-table-layout-btn" tone="primary" type="button" size="sm" icon="check" label="Save Layout" />
        </x-slot:actions>
    </x-patterns.page-header>

    @if ($issuedQr)
        <x-ui.alert variant="success">
            Issued QR Self-Order Endpoint: <code>{{ $issuedQr }}</code>
        </x-ui.alert>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-12 col-lg-4">
            <x-ui.card title="Add Dining Table">
                <form method="POST" action="{{ route('tables.store') }}">
                    @csrf
                    <x-ui.field for="name" label="Table Name" :required="true">
                        <x-ui.input id="name" name="name" :required="true" placeholder="Table 01" />
                    </x-ui.field>
                    <x-ui.field for="sit_capacity" label="Seat Capacity" :required="true">
                        <x-ui.input id="sit_capacity" name="sit_capacity" type="number" value="4" :required="true" />
                    </x-ui.field>
                    @if (! empty($areas))
                        <x-ui.field for="area" label="Area">
                            <x-ui.select id="area" name="area" :options="$areas" />
                        </x-ui.field>
                    @endif
                    <x-ui.action-button tone="primary" type="submit" size="sm" icon="add" label="Add Table" />
                </form>
            </x-ui.card>
        </div>

        <div class="col-12 col-lg-8">
            <x-ui.card title="Floor Tables">
                <x-patterns.data-grid :columns="['Table', 'Seats', 'Area', 'Self-Order QR']" emptyText="No dining tables configured.">
                    @foreach ($tables as $tbl)
                        <tr>
                            <td class="fw-semibold">{{ $tbl->name }}</td>
                            <td>{{ $tbl->sit_capacity }}</td>
                            <td>{{ $areas[$tbl->area ?? 0] ?? 'Main' }}</td>
                            <td>
                                <form method="POST" action="{{ route('tables.qr.issue', $tbl->id) }}">
                                    @csrf
                                    <x-ui.button type="submit" variant="secondary" size="xs" icon="external-link" label="Issue QR Token" />
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </x-patterns.data-grid>
            </x-ui.card>
        </div>
    </div>

    <x-ui.card title="Floor Layout">
        <div class="z-designer-canvas" id="table-designer-canvas"></div>
    </x-ui.card>
    @push('scripts')
        @vite(['resources/js/table-designer.ts'])
    @endpush
</x-layout.app-shell>
