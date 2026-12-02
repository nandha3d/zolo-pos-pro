@props([
    'name' => 'check',
    'label' => null,
])
@php
    $icons = [
        'add' => 'bi-plus-lg',
        'menu' => 'bi-list',
        'sync' => 'bi-arrow-clockwise',
        'lock' => 'bi-shield-lock',
        'print' => 'bi-printer',
        'warning' => 'bi-exclamation-triangle',
        'check' => 'bi-check-circle',
        'cart' => 'bi-cart4',
        'trash' => 'bi-trash',
        'settings' => 'bi-gear',
        'dashboard' => 'bi-bar-chart-line',
        'sales' => 'bi-receipt',
        'kitchen' => 'bi-fire',
        'user' => 'bi-person',
        'home' => 'bi-house-door',
        'box' => 'bi-box-seam',
        'truck' => 'bi-truck',
        'people' => 'bi-people',
        'chart' => 'bi-graph-up',
        'shop' => 'bi-shop',
        'wallet' => 'bi-wallet2',
        'clock' => 'bi-clock-history',
        'table' => 'bi-grid-3x3',
        'tag' => 'bi-tag',
        'sliders' => 'bi-sliders',
        'shield' => 'bi-shield-check',
        'key' => 'bi-key',
        'logout' => 'bi-box-arrow-right',
        'plus' => 'bi-plus',
        'minus' => 'bi-dash',
        'display' => 'bi-display',
        'globe' => 'bi-globe2',
    ];
    $iconClass = $icons[$name] ?? 'bi-circle';
@endphp
<i class="bi {{ $iconClass }}" @if ($label) aria-label="{{ $label }}" role="img" @else aria-hidden="true" @endif></i>
