@props([
    'companyId' => 0,
    'outletId' => 0,
    'userId' => 0,
    'outletName' => 'Main Outlet',
    'counterName' => 'Counter 1',
    'canApplyDiscount' => false,
    'categories' => [],
])
<x-layout.pos-shell :outletName="$outletName" :counterName="$counterName">
    <x-slot:headerActions>
        @if (\Illuminate\Support\Facades\Route::has('dashboard'))
            <a href="{{ route('dashboard') }}" class="btn z-btn z-btn--quiet btn-sm">Dashboard</a>
        @endif
    </x-slot:headerActions>

    <div id="pos-app-root"
         class="row g-2"
         data-company-id="{{ $companyId }}"
         data-outlet-id="{{ $outletId }}"
         data-user-id="{{ $userId }}"
         data-can-apply-discount="{{ $canApplyDiscount ? '1' : '0' }}">
        <div class="col-lg-5">
            <x-ui.card title="Order Cart" dataTest="pos-cart-card">
                <div id="pos-cart-items">
                    <p class="text-muted small mb-0">Select items from the menu to begin.</p>
                </div>
                <div class="px-2 py-2 border-top d-flex justify-content-between align-items-center mt-2">
                    <span class="fw-semibold">Subtotal</span>
                    <span class="fw-bold fs-5" id="pos-cart-total">0.00</span>
                </div>
                <div id="pos-order-feedback" class="px-2 py-1 small"></div>
                <x-slot:footer>
                    <div class="pos-footer-bar justify-content-between">
                        <x-ui.button id="pos-clear-cart-btn" variant="danger" size="sm" icon="trash" label="Clear" />
                        @if ($canApplyDiscount)
                            <x-ui.button id="pos-discount-btn" variant="quiet" size="sm" label="Discount" />
                        @endif
                        <x-ui.button id="pos-hold-btn" variant="secondary" size="sm" label="Hold" />
                        <x-ui.button id="pos-pay-btn" variant="primary" size="sm" icon="print" label="Pay & Finalize" />
                    </div>
                </x-slot:footer>
            </x-ui.card>
        </div>

        <div class="col-lg-7">
            <x-ui.card title="Catalog" dataTest="pos-catalog-card">
                <x-ui.field for="pos-menu-search" label="Search">
                    <x-ui.input name="pos_menu_search" id="pos-menu-search" type="search" placeholder="Search item or scan barcode..." />
                </x-ui.field>
                <div class="d-flex gap-1 flex-wrap mb-3" id="pos-category-tabs">
                    <x-ui.button variant="primary" size="sm" label="All" data-category-id="all" />
                    @foreach ($categories as $cat)
                        <x-ui.button variant="quiet" size="sm" :label="$cat['name'] ?? ''" :data-category-id="$cat['id'] ?? ''" />
                    @endforeach
                </div>
                <div class="row g-2" id="pos-menu-grid"></div>
            </x-ui.card>
        </div>
    </div>
</x-layout.pos-shell>
