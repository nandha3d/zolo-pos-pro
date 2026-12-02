<x-layout.app-shell :header="$report['title']">
    <x-patterns.page-header :title="$report['title']">
        <x-slot:actions>
            <x-ui.link-button :href="route('reports')" variant="outline" size="sm" label="All reports" />
        </x-slot:actions>
    </x-patterns.page-header>

    @if ($filterType !== 'none')
        <x-ui.card>
            <form method="GET" action="{{ route('reports.show', $reportKey) }}" class="d-flex flex-wrap gap-3 align-items-center">
                @if ($filterType === 'date')
                    <x-ui.field for="date" label="Date" :error="$errors->first('date')">
                        <x-ui.input type="date" name="date" :value="old('date', $filters['date'] ?? '')" />
                    </x-ui.field>
                @else
                    <x-ui.field for="start_date" label="Start date" :error="$errors->first('start_date')">
                        <x-ui.input type="date" name="start_date" :value="old('start_date', $filters['start_date'] ?? '')" />
                    </x-ui.field>
                    <x-ui.field for="end_date" label="End date" :error="$errors->first('end_date')">
                        <x-ui.input type="date" name="end_date" :value="old('end_date', $filters['end_date'] ?? '')" />
                    </x-ui.field>
                @endif
                @if ($filterType === 'supplier')
                    <x-ui.field for="supplier_id" label="Supplier ID" :error="$errors->first('supplier_id')">
                        <x-ui.input name="supplier_id" inputmode="numeric" :value="old('supplier_id', $filters['supplier_id'] ?? '')" />
                    </x-ui.field>
                @elseif ($filterType === 'customer')
                    <x-ui.field for="customer_id" label="Customer ID" :error="$errors->first('customer_id')">
                        <x-ui.input name="customer_id" inputmode="numeric" :value="old('customer_id', $filters['customer_id'] ?? '')" />
                    </x-ui.field>
                @endif
                <x-ui.action-button tone="primary" type="submit" size="sm" icon="sliders" label="Apply filters" />
            </form>
        </x-ui.card>
    @endif
    @if ($canExport)
        <div class="my-3">
            <x-ui.button-group ariaLabel="Export Report">
                @foreach (['csv' => 'CSV', 'xlsx' => 'Excel', 'pdf' => 'PDF'] as $format => $label)
                    <x-ui.link-button :href="route('reports.export', array_replace($filters, ['reportKey' => $reportKey, 'export' => $format]))" variant="outline" size="sm" icon="external-link" :label="'Export ' . $label" />
                @endforeach
            </x-ui.button-group>
        </div>
    @endif
    <x-ui.card>
        @if ($report['summary'])
            <dl>
                @foreach ($report['summary'] as $label => $value)
                    @if (is_scalar($value))
                        <dt>{{ ucfirst(str_replace('_', ' ', $label)) }}</dt><dd>{{ $value }}</dd>
                    @endif
                @endforeach
            </dl>
        @endif
        <x-patterns.data-grid :columns="$report['headers']">
            @foreach ($rows as $row)
                <tr>@foreach ($row as $value)<td>{{ $value }}</td>@endforeach</tr>
            @endforeach
        </x-patterns.data-grid>
    </x-ui.card>
    {{ $rows->links('pagination::bootstrap-5') }}
</x-layout.app-shell>
