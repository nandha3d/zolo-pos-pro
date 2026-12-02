@props(['date' => '', 'daily' => []])
<x-layout.app-shell title="Zolo POS Pro" header="Reports">
    <div class="card shadow-sm">
        <div class="card-header fw-semibold">Daily Summary ({{ $date }})</div>
        <div class="card-body">
            <dl class="row mb-0">
                <dt class="col-sm-4">Total Sales</dt>
                <dd class="col-sm-8">{{ number_format((float) ($daily['total_sales'] ?? 0), 2) }}</dd>
                <dt class="col-sm-4">Transactions</dt>
                <dd class="col-sm-8">{{ (int) ($daily['sale_count'] ?? 0) }}</dd>
                <dt class="col-sm-4">Total VAT / Tax</dt>
                <dd class="col-sm-8">{{ number_format((float) ($daily['total_vat'] ?? 0), 2) }}</dd>
            </dl>
        </div>
    </div>
</x-layout.app-shell>
