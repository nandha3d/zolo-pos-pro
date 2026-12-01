@props([
    'recommendations' => [],
])
<div class="card shadow-sm h-100" data-testid="ai-purchase-recommendation-card">
    <div class="card-header fw-semibold">
        <i class="bi bi-cart-check me-1"></i> AI Purchase Recommendation (Last 30 Days)
    </div>
    <div class="card-body">
        @if (empty($recommendations))
            <p class="text-muted mb-0">No reorder recommendations at this time.</p>
        @else
            <ul class="list-group list-group-flush">
                @foreach ($recommendations as $item)
                    <li class="list-group-item d-flex justify-content-between align-items-center px-0">
                        <span>{{ $item['name'] ?? '' }}</span>
                        <span class="badge bg-warning text-dark">{{ $item['qty'] ?? '' }} {{ $item['unit'] ?? '' }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</div>
