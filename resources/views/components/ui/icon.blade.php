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
        'cart' => 'bi-cart',
        'trash' => 'bi-trash',
        'settings' => 'bi-gear',
        'dashboard' => 'bi-speedometer2',
        'sales' => 'bi-receipt',
        'kitchen' => 'bi-fire',
        'user' => 'bi-person',
    ];
    $iconClass = $icons[$name] ?? 'bi-circle';
@endphp
<i class="bi {{ $iconClass }}" @if ($label) aria-label="{{ $label }}" role="img" @else aria-hidden="true" @endif></i>
