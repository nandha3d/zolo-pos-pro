@props([
    'stationName' => 'Bar Display',
])
<x-layouts.app title="Zolo-POS- Pro" :header="$stationName">
    <div id="bar-orders-grid" class="row g-3" data-station="bar"></div>
    @push('scripts')
        @vite(['resources/js/bar.ts'])
    @endpush
</x-layouts.app>
