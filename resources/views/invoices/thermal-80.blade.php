@props([
    'outletName' => 'Zolo-POS- Pro',
    'invoiceNo' => '',
    'tokenNo' => null,
    'items' => [],
    'totalPayable' => '0.00',
    'secondaryLabelInvoice' => null,
])
<div class="invoice-thermal-80 p-2 bg-white text-dark">
    <div class="text-center fw-bold">{{ $outletName }}</div>
    <div>
        Invoice{{ $secondaryLabelInvoice ? ' / ' . $secondaryLabelInvoice : '' }}: {{ $invoiceNo }}
    </div>
    @if (!empty($tokenNo))
        <div class="fw-bold" data-testid="invoice-token-no">Token No: {{ $tokenNo }}</div>
    @endif
    <hr class="my-1">
    @foreach ($items as $item)
        <div class="d-flex justify-content-between">
            <span>
                {{ $item['name'] ?? '' }}
                @if (!empty($item['secondary_name']))
                    / {{ $item['secondary_name'] }}
                @endif
                x{{ $item['qty'] ?? 1 }}
            </span>
            <span>{{ $item['total'] ?? '0.00' }}</span>
        </div>
    @endforeach
    <hr class="my-1">
    <div class="d-flex justify-content-between fw-bold">
        <span>Total</span>
        <span>{{ $totalPayable }}</span>
    </div>
</div>
