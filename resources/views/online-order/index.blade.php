@props([
    'siteName' => 'Online Order — Zolo POS Pro',
    'currency' => '₹',
    'menus' => collect(),
])
<x-layout.public-shell :title="$siteName">
    <x-patterns.page-header :title="$siteName" subtitle="Public online menu and ordering storefront" />
    <div id="online-order-menu" class="row g-3">
        @forelse ($menus as $menu)
            <div class="col-12 col-sm-6 col-lg-4">
                <x-ui.card :title="$menu->name">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="small text-muted">#{{ $menu->code }}</span>
                        <span class="fw-bold">{{ $currency }}{{ number_format((float) $menu->sale_price, 2) }}</span>
                    </div>
                    @if (! empty($menu->description))
                        <p class="small text-muted mb-0">{{ $menu->description }}</p>
                    @endif
                </x-ui.card>
            </div>
        @empty
            <div class="col-12">
                <x-ui.alert variant="info">No published menu items are available for online ordering right now.</x-ui.alert>
            </div>
        @endforelse
    </div>
</x-layout.public-shell>
