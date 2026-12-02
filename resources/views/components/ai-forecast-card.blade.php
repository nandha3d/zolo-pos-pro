@props([
    'expectedSales' => '$0.00',
    'expectedCustomers' => 0,
    'peakHour' => '—',
])
<div class="card shadow-sm h-100" data-testid="ai-sales-forecast-card">
    <div class="card-header d-flex align-items-center justify-content-between">
        <span class="fw-semibold"><i class="bi bi-graph-up-arrow me-1"></i> AI Sales Forecast</span>
        <select class="form-select form-select-sm w-auto" id="ai-forecast-period" aria-label="Forecast Period">
            <option value="tomorrow">Tomorrow</option>
            <option value="next_week">Next week</option>
            <option value="next_month">Next month</option>
        </select>
    </div>
    <div class="card-body">
        <div class="row g-3 text-center">
            <div class="col-4">
                <div class="text-muted small">Expected Sales</div>
                <div class="fs-5 fw-bold" id="ai-forecast-sales">{{ $expectedSales }}</div>
            </div>
            <div class="col-4">
                <div class="text-muted small">Expected Customers</div>
                <div class="fs-5 fw-bold" id="ai-forecast-customers">{{ $expectedCustomers }}</div>
            </div>
            <div class="col-4">
                <div class="text-muted small">Peak Hour</div>
                <div class="fs-6 fw-bold" id="ai-forecast-peak">{{ $peakHour }}</div>
            </div>
        </div>
    </div>
</div>
