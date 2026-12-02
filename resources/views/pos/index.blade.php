@props([
    'companyId' => 0,
    'outletId' => 0,
    'userId' => 0,
    'outletName' => 'Main Outlet',
    'counterName' => 'Counter 1',
    'canApplyDiscount' => false,
    'categories' => [],
])
<x-layouts.pos :outletName="$outletName" :counterName="$counterName">
    <x-slot:headerActions>
        <a href="{{ route('dashboard') }}" class="btn btn-sm btn-outline-light">Dashboard</a>
    </x-slot:headerActions>

    <div id="pos-app-root"
         class="row g-2"
         data-company-id="{{ $companyId }}"
         data-outlet-id="{{ $outletId }}"
         data-user-id="{{ $userId }}"
         data-can-apply-discount="{{ $canApplyDiscount ? '1' : '0' }}">
        <div class="col-lg-5">
            <div class="card shadow-sm h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span class="fw-semibold">Order Cart</span>
                    <button type="button" id="pos-clear-cart-btn" class="btn btn-sm btn-outline-danger">Clear</button>
                </div>
                <div class="card-body p-2" id="pos-cart-items">
                    <p class="text-muted small mb-0">Select items from the menu to begin.</p>
                </div>
                <div class="px-3 py-2 border-top bg-light d-flex justify-content-between align-items-center">
                    <span class="fw-semibold">Subtotal</span>
                    <span class="fw-bold fs-5" id="pos-cart-total">0.00</span>
                </div>
                <div id="pos-order-feedback" class="px-3 py-1 small"></div>
                <div class="card-footer pos-footer-bar d-flex justify-content-between gap-2">
                    @if ($canApplyDiscount)
                        <button type="button" id="pos-discount-btn" class="btn btn-sm btn-outline-secondary">Discount</button>
                    @endif
                    <button type="button" id="pos-hold-btn" class="btn btn-sm btn-warning">Hold</button>
                    <button type="button" id="pos-pay-btn" class="btn btn-sm btn-success">Pay &amp; Finalize</button>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card shadow-sm h-100">
                <div class="card-header d-flex gap-2 flex-wrap">
                    <input type="search" id="pos-menu-search" class="form-control form-control-sm" placeholder="Search item or scan barcode...">
                    <div class="d-flex gap-1 flex-wrap" id="pos-category-tabs">
                        <button type="button" class="btn btn-sm btn-primary pos-category-tab" data-category-id="all">All</button>
                        @foreach ($categories as $cat)
                            <button type="button" class="btn btn-sm btn-outline-primary pos-category-tab" data-category-id="{{ $cat['id'] ?? '' }}">{{ $cat['name'] ?? '' }}</button>
                        @endforeach
                    </div>
                </div>
                <div class="card-body row g-2" id="pos-menu-grid"></div>
            </div>
        </div>
    </div>
</x-layouts.pos>
