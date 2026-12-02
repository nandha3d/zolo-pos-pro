<x-layout.app-shell header="Reports">
    <x-patterns.page-header title="Report Explorer" />
    <x-ui.card>
        <form method="GET" action="{{ route('reports') }}">
            <x-ui.field for="report_key" label="Report" required>
                <x-ui.select name="report_key" :options="$reportOptions" required />
            </x-ui.field>
            <x-ui.action-button tone="primary" type="submit" size="sm" icon="chart" label="Open report" />
        </form>
    </x-ui.card>
</x-layout.app-shell>
