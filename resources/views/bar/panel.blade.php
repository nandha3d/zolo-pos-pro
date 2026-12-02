@props([
    'stationName' => 'Bar Display',
])
<x-layout.app-shell title="Zolo-POS- Pro" :header="$stationName">
    <x-patterns.page-header :title="$stationName" />
    <div id="bar-orders-grid" class="row g-3" data-station="bar"></div>
    @push('scripts')
        @vite(['resources/js/bar.ts'])
    @endpush
</x-layout.app-shell>
