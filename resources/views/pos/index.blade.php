@props([
    'outletName' => 'Main Outlet',
    'counterName' => 'Counter 1',
    'canApplyDiscount' => false,
    'categories' => [],
])
<x-layouts.pos :outletName="$outletName" :counterName="$counterName">
    <div class="row g-2" data-can-apply-discount="{{ $canApplyDiscount ? '1' : '0' }}">
        <div class="col-lg-5">
            <div class="card shadow-sm h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span class="fw-semibold">Cart</span>
                    <button type="button" id="pos-clear-cart-btn" class="btn btn-sm btn-outline-danger">Clear</button>
                </div>
                <div class="card-body p-2" id="pos-cart-items"></div>
                <div class="card-footer pos-footer-bar justify-content-between">
                    @if ($canApplyDiscount)
                        <button type="button" id="pos-discount-btn" class="btn btn-sm btn-outline-secondary">Discount</button>
                    @endif
                    <button type="button" id="pos-hold-btn" class="btn btn-sm btn-warning">Hold</button>
                    <button type="button" id="pos-pay-btn" class="btn btn-sm btn-success">Pay &amp; Print</button>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card shadow-sm h-100">
                <div class="card-header d-flex gap-2 flex-wrap">
                    <input type="search" id="pos-menu-search" class="form-control form-control-sm" placeholder="Search item or scan barcode...">
                    <div class="d-flex gap-1 flex-wrap">
                        @foreach ($categories as $cat)
                            <button type="button" class="btn btn-sm btn-outline-primary pos-category-tab">{{ $cat['name'] ?? '' }}</button>
                        @endforeach
                    </div>
                </div>
                <div class="card-body row g-2" id="pos-menu-grid"></div>
            </div>
        </div>
    </div>
</x-layouts.pos>
