@props([
    'stationName' => 'Kitchen Display',
])
<x-layout.app-shell title="Zolo-POS- Pro" :header="$stationName">
    <x-patterns.page-header :title="$stationName" />
    <div id="kitchen-orders-grid" class="row g-3" data-station="kitchen"></div>
    @push('scripts')
        @vite(['resources/js/kitchen.ts'])
    @endpush
</x-layout.app-shell>
