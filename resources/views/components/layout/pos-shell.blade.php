@props([
    'title' => 'Zolo-POS- Pro',
    'outletName' => 'Main Outlet',
    'counterName' => 'Counter 1',
    'rtl' => false,
])
@php
    $themeOptions = [
        'stitch-ember' => 'Stitch Ember',
        'royal-indigo' => 'Royal Indigo',
        'ocean-teal' => 'Ocean Teal',
        'forest-emerald' => 'Forest Emerald',
        'slate-graphite' => 'Slate Graphite',
        'saffron-spice' => 'Saffron Spice',
        'ruby-bistro' => 'Ruby Bistro',
        'midnight-cobalt' => 'Midnight Cobalt',
        'espresso-gold' => 'Espresso Gold',
        'mint-fresh' => 'Mint Fresh',
        'terracotta-clay' => 'Terracotta Clay',
        'nordic-frost' => 'Nordic Frost',
        'crimson-velvet' => 'Crimson Velvet',
        'olive-garden' => 'Olive Garden',
        'plum-noir' => 'Plum Noir',
        'amber-harvest' => 'Amber Harvest',
        'cyan-wave' => 'Cyan Wave',
        'bronze-roast' => 'Bronze Roast',
        'steel-blue' => 'Steel Blue',
        'charcoal-lime' => 'Charcoal Lime',
    ];
    $layoutOptions = [
        'stitch-3col' => '1. Stitch 3-Col',
        'classic-2col' => '2. Classic 2-Col',
        'catalog-first' => '3. Catalog First',
        'compact-touch' => '4. Compact Touch',
        'wide-4col' => '5. Ultrawide 4-Col',
        'bottom-dock' => '6. Tablet Bottom Dock',
        'mobile-tabbed' => '7. Mobile Tabbed',
        'kiosk-grid' => '8. Kiosk Grid',
        'supermarket-scan' => '9. Supermarket Scan',
        'split-rail' => '10. Split Rail',
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}" data-theme="stitch-ember" data-mode="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} — POS</title>
    @vite(['resources/js/app.ts', 'resources/css/pos.css', 'resources/js/pos.ts'])
    @stack('styles')
</head>
<body>
    <header class="pos-header-bar z-topbar w-100 px-3 py-2 justify-content-between no-print">
        <div class="d-flex align-items-center gap-2 min-w-0">
            <x-ui.badge variant="info">ZP</x-ui.badge>
            <span class="pos-live-dot" aria-hidden="true"></span>
            <span class="fw-semibold text-truncate">{{ $outletName }}</span>
            <x-ui.badge variant="info">{{ $counterName }}</x-ui.badge>
        </div>

        <div class="d-flex align-items-center gap-2 flex-wrap">
            <x-ui.select id="pos-layout-select" name="pos_layout" :options="$layoutOptions" selected="stitch-3col" aria-label="POS Layout" />
            <x-ui.select id="zolo-theme-select" name="zolo_theme" :options="$themeOptions" selected="stitch-ember" aria-label="Theme" />
            <x-ui.toggle-button id="zolo-mode-toggle" shape="pill" size="sm" icon="moon" label="Dark / Light" aria-label="Toggle Dark Mode" />
            <x-ui.button id="pos-fullscreen-btn" variant="outline" size="sm" icon="maximize" label="Fullscreen" aria-label="Toggle Fullscreen" />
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
        <x-patterns.data-grid id="remaining-sync-table" bodyId="remaining-sync-table-body"
            :columns="['Order ID', 'Customer', 'Type', 'Total', 'Status', 'Error']" />
        <x-slot:footer>
            <x-ui.button id="pos-export-sync-btn" variant="outline" size="sm" label="Export JSON" />
            <x-ui.action-button id="pos-sync-now-btn" tone="primary" type="button" size="sm" icon="sync" label="Sync Now" />
        </x-slot:footer>
    </x-ui.modal>

    @stack('scripts')
</body>
</html>
