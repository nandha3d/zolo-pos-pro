@props(['ingredients' => collect(), 'alerts' => []])
<x-layout.app-shell title="Zolo POS Pro" header="Inventory & Stock Alerts">
    <div class="card shadow-sm">
        <div class="card-header fw-semibold">Ingredients</div>
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0">
                <thead>
                    <tr><th>Code</th><th>Name</th><th class="text-end">Purchase Price</th><th class="text-end">Alert Qty</th></tr>
                </thead>
                <tbody>
                    @forelse ($ingredients as $ing)
                        <tr>
                            <td>{{ $ing->code }}</td>
                            <td>{{ $ing->name }}</td>
                            <td class="text-end">{{ number_format((float) $ing->purchase_price, 2) }}</td>
                            <td class="text-end">{{ $ing->alert_quantity }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-3">No ingredients found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-layout.app-shell>
