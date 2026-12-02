@props([
    'waiterName' => 'Waiter Panel',
])
<x-layouts.app title="Zolo-POS- Pro" :header="$waiterName">
    <div id="waiter-notifications-list" class="list-group mb-3"></div>
    <div id="waiter-tables-grid" class="row g-2"></div>
    @push('scripts')
        @vite(['resources/js/waiter.ts'])
    @endpush
</x-layouts.app>
