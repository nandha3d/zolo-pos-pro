@props([
    'companyId' => 0,
    'outletId' => 0,
    'userId' => 0,
    'outletName' => 'Main Outlet',
    'counterName' => 'Counter 1',
    'counterId' => null,
    'canApplyDiscount' => false,
    'categories' => [],
    'waiters' => [],
    'customers' => [],
])
<x-layout.pos-shell :outletName="$outletName" :counterName="$counterName">
    <x-slot:headerActions>
        @if (\Illuminate\Support\Facades\Route::has('dashboard'))
            <x-ui.link-button :href="route('dashboard')" variant="ghost" size="sm" icon="dashboard" label="Dashboard" />
        @endif
    </x-slot:headerActions>

    <div id="pos-mobile-tabs" class="pos-mobile-tabs no-print" data-visible="false" role="tablist" aria-label="POS Mobile Panes">
        <x-ui.button-group ariaLabel="POS Mobile Panes">
            <x-ui.toggle-button shape="segment" size="sm" label="Running Orders" data-pane="orders" :pressed="false" />
            <x-ui.toggle-button shape="segment" size="sm" label="Catalog" data-pane="catalog" :pressed="true" />
            <x-ui.toggle-button shape="segment" size="sm" label="Cart" data-pane="cart" :pressed="false" />
        </x-ui.button-group>
    </div>

    <div id="pos-app-root"
         class="pos-workspace"
         data-pos-layout="stitch-3col"
         data-menu-size="md"
         data-company-id="{{ $companyId }}"
         data-outlet-id="{{ $outletId }}"
         data-user-id="{{ $userId }}"
         data-counter-id="{{ $counterId }}"
         data-can-apply-discount="{{ $canApplyDiscount ? '1' : '0' }}">

        <section aria-label="Running Orders" class="pos-pane pos-pane--orders">
            <x-ui.card title="Running Orders" dataTest="pos-orders-rail" class="pos-pane-card">
                <div class="d-flex align-items-end gap-2 mb-2">
                    <div class="flex-grow-1 min-w-0">
                        <x-ui.field for="pos-running-search" label="Filter Orders">
                            <x-ui.input name="pos_running_search" id="pos-running-search" type="search" placeholder="Table, Order #, Waiter" />
                        </x-ui.field>
                    </div>
                    <div class="mb-3">
                        <x-ui.icon-button id="pos-refresh-orders-btn" variant="outline" size="sm" icon="sync" ariaLabel="Refresh Running Orders" title="Refresh Running Orders" />
                    </div>
                </div>
                <div id="pos-running-orders-list" class="vstack gap-2 flex-grow-1">
                    <p class="text-muted small mb-0">No active running orders.</p>
                </div>
                <x-slot:footer>
                    <div class="d-grid gap-2">
                        <x-ui.button id="pos-modify-order-btn" variant="outline" size="sm" icon="pencil" label="Modify Order" />
                        <x-ui.button id="pos-order-details-btn" variant="ghost" size="sm" label="Order Details" />
                        <x-ui.button id="pos-reprint-kot-btn" variant="outline" size="sm" icon="print" label="Re-print KOT" />
                        <x-ui.button-group ariaLabel="Invoice and Bill Actions" class="w-100">
                            <x-ui.button id="pos-invoice-order-btn" variant="outline" size="sm" label="Invoice" class="flex-fill" />
                            <x-ui.button id="pos-bill-order-btn" variant="outline" size="sm" label="Bill" class="flex-fill" />
                        </x-ui.button-group>
                        <x-ui.danger-button id="pos-cancel-order-btn" mode="soft" type="button" size="sm" icon="trash" label="Cancel Order" />
                    </div>
                </x-slot:footer>
            </x-ui.card>
        </section>

        <section aria-label="Order Cart" class="pos-pane pos-pane--cart">
            <x-ui.card title="Order Cart" dataTest="pos-cart-card" class="pos-pane-card">
                <div class="pos-order-type-tabs mb-3" role="tablist" aria-label="Order Type">
                    <x-ui.toggle-button shape="segment" size="sm" label="Dine In" data-order-type="1" :pressed="true" />
                    <x-ui.toggle-button shape="segment" size="sm" label="Take Away" data-order-type="2" :pressed="false" />
                    <x-ui.toggle-button shape="segment" size="sm" label="Delivery" data-order-type="3" :pressed="false" />
                    <x-ui.toggle-button shape="segment" size="sm" label="Table" data-order-type="4" :pressed="false" />
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-sm-4">
                        <x-ui.select id="pos-waiter-select" name="waiter_id" aria-label="Select Waiter">
                            <option value="">Waiter</option>
                            @foreach ($waiters as $waiter)
                                <option value="{{ $waiter['id'] ?? '' }}">{{ $waiter['name'] ?? '' }}</option>
                            @endforeach
                        </x-ui.select>
                    </div>
                    <div class="col-sm-5">
                        <x-ui.select id="pos-customer-select" name="customer_id" aria-label="Select Customer">
                            <option value="">Walk-in Customer</option>
                            @foreach ($customers as $customer)
                                <option value="{{ $customer['id'] ?? '' }}">{{ $customer['name'] ?? '' }}</option>
                            @endforeach
                        </x-ui.select>
                    </div>
                    <div class="col-sm-3">
                        <x-ui.select id="pos-table-select" name="table_id" aria-label="Select Table">
                            <option value="">Table</option>
                        </x-ui.select>
                    </div>
                </div>

                <div class="pos-cart-table-head border-bottom pb-1 mb-2 small fw-semibold text-muted">
                    <span>Item</span>
                    <span class="text-end">Price</span>
                    <span class="text-center">Qty</span>
                    <span class="text-end">Total</span>
                    <span></span>
                </div>

                <div id="pos-cart-items" class="pos-cart-scroll flex-grow-1">
                    <p class="text-muted small mb-0">Select items from the menu to begin.</p>
                </div>

                <div class="pos-total-box px-3 py-2 mt-3 d-flex justify-content-between align-items-center">
                    <span class="fw-semibold">Total Payable</span>
                    <span class="fw-bold fs-4 pos-mono-value" id="pos-cart-total">0.00</span>
                </div>
                <div id="pos-order-feedback" class="px-2 py-1 small"></div>
                <x-slot:footer>
                    <div class="pos-footer-bar justify-content-between">
                        <x-ui.danger-button id="pos-clear-cart-btn" mode="soft" type="button" size="sm" icon="trash" label="Cancel" />
                        @if ($canApplyDiscount)
                            <x-ui.button id="pos-discount-btn" variant="ghost" size="sm" icon="tag" label="Discount" />
                        @endif
                        <x-ui.button id="pos-hold-btn" variant="secondary" size="sm" label="Draft" />
                        <x-ui.button id="pos-quick-invoice-btn" variant="outline" size="sm" label="Quick Invoice" />
                        <x-ui.action-button id="pos-pay-btn" tone="primary" type="button" size="sm" icon="print" label="Place Order" />
                    </div>
                </x-slot:footer>
            </x-ui.card>
        </section>

        <section aria-label="Menu Catalog" class="pos-pane pos-pane--catalog">
            <x-ui.card title="Catalog" dataTest="pos-catalog-card" class="pos-pane-card">
                <div class="pos-catalog-toolbar mb-2">
                    <div class="flex-grow-1 min-w-0">
                        <x-ui.input name="pos_menu_search" id="pos-menu-search" type="search" placeholder="Name, Code, Category or Barcode" aria-label="Search Menu Items" />
                    </div>
                    <x-ui.button-group id="pos-menu-size-bar" class="pos-size-switcher" ariaLabel="Menu Item Card Size">
                        <x-ui.toggle-button shape="segment" size="sm" label="Small" data-menu-size-opt="sm" :pressed="false" aria-label="Small Menu Cards" />
                        <x-ui.toggle-button shape="segment" size="sm" label="Medium" data-menu-size-opt="md" :pressed="true" aria-label="Medium Menu Cards" />
                        <x-ui.toggle-button shape="segment" size="sm" label="Large" data-menu-size-opt="lg" :pressed="false" aria-label="Large Menu Cards" />
                    </x-ui.button-group>
                </div>

                <div class="d-flex gap-1 flex-wrap mb-2" id="pos-quick-filters" role="group" aria-label="Catalog Quick Filters">
                    <x-ui.toggle-button shape="pill" size="sm" label="Online" data-quick-filter="online" :pressed="false" />
                    <x-ui.toggle-button shape="pill" size="sm" label="Veg" data-quick-filter="veg" :pressed="false" />
                    <x-ui.toggle-button shape="pill" size="sm" label="Beverage" data-quick-filter="bev" :pressed="false" />
                    <x-ui.toggle-button shape="pill" size="sm" label="Combo" data-quick-filter="combo" :pressed="false" />
                    <x-ui.toggle-button shape="pill" size="sm" label="Promo" data-quick-filter="promo" :pressed="false" />
                </div>

                <div class="d-flex gap-1 flex-wrap mb-3" id="pos-category-tabs">
                    <x-ui.toggle-button shape="pill" size="sm" label="All" class="pos-category-tab" data-category-id="all" :pressed="true" />
                    @foreach ($categories as $cat)
                        <x-ui.toggle-button shape="pill" size="sm" :label="$cat['name'] ?? ''" class="pos-category-tab" :data-category-id="$cat['id'] ?? ''" :pressed="false" />
                    @endforeach
                </div>

                <div class="pos-catalog-grid flex-grow-1" id="pos-menu-grid"></div>
            </x-ui.card>
        </section>

        <section aria-label="Quick Keys" class="pos-pane pos-pane--quickkeys">
            <x-ui.card title="Quick Keys" dataTest="pos-quickkeys-card" class="pos-pane-card">
                <div class="d-grid gap-2">
                    <x-ui.action-button id="pos-quick-cash-btn" tone="primary" type="button" size="sm" icon="wallet" label="Exact Cash" />
                    <x-ui.button id="pos-quick-card-btn" variant="secondary" size="sm" icon="check" label="Card Tender" />
                    <x-ui.button id="pos-quick-split-btn" variant="outline" size="sm" icon="split" label="Split Bill" />
                    <x-ui.button id="pos-quick-drawer-btn" variant="ghost" size="sm" icon="print" label="Open Drawer" />
                </div>
            </x-ui.card>
        </section>
    </div>
</x-layout.pos-shell>
