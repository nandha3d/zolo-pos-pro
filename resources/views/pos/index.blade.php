@props([
    'outletName' => 'Main Outlet',
    'counterName' => 'Counter 1',
    'canApplyDiscount' => false,
    'categories' => [],
])
<x-layout.pos-shell :outletName="$outletName" :counterName="$counterName">
    <div class="row g-2" data-can-apply-discount="{{ $canApplyDiscount ? '1' : '0' }}">
        <div class="col-lg-5">
            <x-ui.card title="Cart" dataTest="pos-cart-card">
                <div id="pos-cart-items"></div>
                <x-slot:footer>
                    <div class="pos-footer-bar justify-content-between">
                        <x-ui.button id="pos-clear-cart-btn" variant="danger" size="sm" icon="trash" label="Clear" />
                        @if ($canApplyDiscount)
                            <x-ui.button id="pos-discount-btn" variant="quiet" size="sm" label="Discount" />
                        @endif
                        <x-ui.button id="pos-hold-btn" variant="secondary" size="sm" label="Hold" />
                        <x-ui.button id="pos-pay-btn" variant="primary" size="sm" icon="print" label="Pay & Print" />
                    </div>
                </x-slot:footer>
            </x-ui.card>
        </div>

        <div class="col-lg-7">
            <x-ui.card title="Catalog" dataTest="pos-catalog-card">
                <x-ui.field for="pos-menu-search" label="Search">
                    <x-ui.input name="pos_menu_search" id="pos-menu-search" type="search" placeholder="Search item or scan barcode..." />
                </x-ui.field>
                <div class="d-flex gap-1 flex-wrap mb-3">
                    @foreach ($categories as $cat)
                        <x-ui.button variant="quiet" size="sm" :label="$cat['name'] ?? ''" />
                    @endforeach
                </div>
                <div class="row g-2" id="pos-menu-grid"></div>
            </x-ui.card>
        </div>
    </div>
</x-layout.pos-shell>
