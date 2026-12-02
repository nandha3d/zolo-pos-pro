@props([
    'title' => 'Zolo-POS- Pro',
    'outletName' => 'Main Outlet',
    'counterName' => 'Counter 1',
    'rtl' => false,
])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} — POS</title>
    @vite(['resources/css/pos.css', 'resources/js/pos.ts'])
    @stack('styles')
</head>
<body>
    <header class="pos-header-bar z-sidebar px-3 py-2 justify-content-between no-print">
        <div class="d-flex align-items-center gap-2 min-w-0">
            <x-ui.badge variant="info">ZP</x-ui.badge>
            <span class="fw-semibold text-truncate">{{ $outletName }}</span>
            <x-ui.badge variant="info">{{ $counterName }}</x-ui.badge>
        </div>

        <div class="d-flex align-items-center gap-2">
            <x-ui.button
                id="pos-sync-badge"
                variant="secondary"
                size="sm"
                icon="sync"
                label="0"
                data-status="online"
                data-pending-count="0"
                data-bs-toggle="modal"
                data-bs-target="#remainingSyncModal"
                aria-label="Remaining Sync Sales Data Preview"
            />
            {{ $headerActions ?? '' }}
        </div>
    </header>

    <main class="container-fluid py-2">
        {{ $slot }}
    </main>

    <x-ui.modal id="remainingSyncModal" title="Remaining Sync Sales Data Preview">
        <x-patterns.data-grid id="remaining-sync-table" :columns="['Order ID', 'Customer', 'Type', 'Total', 'Status', 'Error']">
            <tbody id="remaining-sync-table-body"></tbody>
        </x-patterns.data-grid>
        <x-slot:footer>
            <x-ui.button id="pos-export-sync-btn" variant="quiet" size="sm" label="Export JSON" />
            <x-ui.button id="pos-sync-now-btn" variant="primary" size="sm" icon="sync" label="Sync Now" />
        </x-slot:footer>
    </x-ui.modal>

    @stack('scripts')
</body>
</html>
