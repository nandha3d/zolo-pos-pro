@props([
    'waiterName' => 'Waiter Panel',
])
<x-layout.app-shell title="Zolo-POS- Pro" :header="$waiterName">
    <x-patterns.page-header :title="$waiterName" />
    <div id="waiter-notifications-list" class="list-group mb-3"></div>
    <div id="waiter-tables-grid" class="row g-2"></div>
    @push('scripts')
        @vite(['resources/js/waiter.ts'])
    @endpush
</x-layout.app-shell>
