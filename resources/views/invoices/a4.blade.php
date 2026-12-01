@props([
    'outletName' => 'Zolo-POS- Pro',
    'invoiceNo' => '',
    'tokenNo' => null,
    'items' => [],
    'totalPayable' => '0.00',
    'secondaryLabelInvoice' => null,
])
<div class="container bg-white text-dark p-4 border">
    <div class="d-flex justify-content-between align-items-start mb-3">
        <div>
            <h4 class="fw-bold mb-1">{{ $outletName }}</h4>
            <div>Invoice{{ $secondaryLabelInvoice ? ' / ' . $secondaryLabelInvoice : '' }}: {{ $invoiceNo }}</div>
            @if (!empty($tokenNo))
                <div class="fw-bold" data-testid="invoice-token-no">Token No: {{ $tokenNo }}</div>
            @endif
        </div>
    </div>

    <table class="table table-bordered table-sm">
        <thead>
            <tr>
                <th>Item</th>
                <th class="text-end">Qty</th>
                <th class="text-end">Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($items as $item)
                <tr>
                    <td>
                        {{ $item['name'] ?? '' }}
                        @if (!empty($item['secondary_name']))
                            <small class="text-muted">/ {{ $item['secondary_name'] }}</small>
                        @endif
                    </td>
                    <td class="text-end">{{ $item['qty'] ?? 1 }}</td>
                    <td class="text-end">{{ $item['total'] ?? '0.00' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="text-end fw-bold fs-5">Total: {{ $totalPayable }}</div>
</div>
