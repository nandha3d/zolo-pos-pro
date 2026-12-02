@props([
    'stationName' => 'Kitchen Display',
])
<x-layouts.app title="Zolo-POS- Pro" :header="$stationName">
    <div id="kitchen-orders-grid" class="row g-3" data-station="kitchen"></div>
    @push('scripts')
        @vite(['resources/js/kitchen.ts'])
    @endpush
</x-layouts.app>
