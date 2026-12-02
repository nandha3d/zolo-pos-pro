@props([
    'date' => '',
    'startDate' => '',
    'endDate' => '',
    'daily' => [],
    'reportKey' => 'daily-summary',
    'reportOptions' => [],
    'activeReport' => ['title' => 'Daily Summary', 'headers' => [], 'rows' => [], 'summary' => []],
])
<x-layout.app-shell title="Zolo-POS-Pro" header="Reports">
    <x-patterns.page-header title="Reports" subtitle="All 36 authoritative SQL reports under strict tenant & outlet isolation" />

    <div class="row g-3 mb-3">
        <div class="col-12 col-md-4">
            <x-patterns.metric-card label="Daily Summary — Total Sales ({{ $date }})" :value="number_format((float) ($daily['total_sales'] ?? 0), 2)" />
        </div>
        <div class="col-12 col-md-4">
            <x-patterns.metric-card label="Transactions" :value="(int) ($daily['sale_count'] ?? 0)" />
        </div>
        <div class="col-12 col-md-4">
            <x-patterns.metric-card label="Total VAT / Tax" :value="number_format((float) ($daily['total_vat'] ?? 0), 2)" />
        </div>
    </div>

    <x-ui.card title="Report Filter" class="mb-3">
        <form method="GET" action="{{ route('reports') }}" class="row g-2 align-items-end">
            <div class="col-12 col-md-5">
                <x-ui.field for="report_key" label="Select Report (36 Verified Reports)">
                    <x-ui.select id="report_key" name="report_key" :options="$reportOptions" :selected="$reportKey" />
                </x-ui.field>
            </div>
            <div class="col-6 col-md-3">
                <x-ui.field for="start_date" label="From Date">
                    <x-ui.input id="start_date" name="start_date" type="date" :value="$startDate" />
                </x-ui.field>
            </div>
            <div class="col-6 col-md-3">
                <x-ui.field for="end_date" label="To Date">
                    <x-ui.input id="end_date" name="end_date" type="date" :value="$endDate" />
                </x-ui.field>
            </div>
            <div class="col-12 col-md-1 d-grid mb-3">
                <x-ui.button type="submit" variant="primary" size="sm" label="Run" />
            </div>
        </form>
    </x-ui.card>

    <x-ui.card :title="$activeReport['title'] ?? 'Report Output'">
        @if (! empty($activeReport['summary']))
            <div class="d-flex flex-wrap gap-2 mb-3">
                @foreach ($activeReport['summary'] as $k => $v)
                    <x-ui.badge variant="info">{{ ucwords(str_replace('_', ' ', (string) $k)) }}: {{ is_scalar($v) ? $v : json_encode($v) }}</x-ui.badge>
                @endforeach
            </div>
        @endif

        @php
            $headers = $activeReport['headers'] ?? [];
            $rows = $activeReport['rows'] ?? [];
        @endphp

        @if (! empty($headers))
            <x-patterns.data-grid :columns="$headers" emptyText="No records found for the selected filter.">
                @foreach ($rows as $row)
                    <tr>
                        @foreach ($row as $cell)
                            <td>{{ is_scalar($cell) ? $cell : json_encode($cell) }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </x-patterns.data-grid>
        @else
            <p class="text-muted mb-0">Summary metrics displayed above for {{ $activeReport['title'] ?? $reportKey }}.</p>
        @endif
    </x-ui.card>
</x-layout.app-shell>
