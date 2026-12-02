@props([
    'variant' => 'primary',
    'type' => 'button',
    'size' => 'md',
    'icon' => null,
    'label' => null,
    'disabled' => false,
    'id' => null,
    'dataTest' => null,
])
@php
    $variants = [
        'primary' => 'btn z-btn z-btn--primary',
        'secondary' => 'btn z-btn z-btn--secondary',
        'quiet' => 'btn z-btn z-btn--quiet',
        'danger' => 'btn z-btn z-btn--danger',
    ];
    $sizes = [
        'sm' => 'btn-sm',
        'md' => '',
        'lg' => 'btn-lg',
    ];
    $classes = trim(($variants[$variant] ?? $variants['primary']) . ' ' . ($sizes[$size] ?? ''));
@endphp
<button
    type="{{ in_array($type, ['button', 'submit', 'reset'], true) ? $type : 'button' }}"
    class="{{ $classes }}"
    @if ($id) id="{{ $id }}" @endif
    @if ($dataTest) data-testid="{{ $dataTest }}" @endif
    @if ($disabled) disabled @endif
    {{ $attributes->only(['aria-label', 'data-bs-toggle', 'data-bs-target', 'data-bs-dismiss', 'data-category-id', 'data-status', 'data-pending-count', 'data-tab', 'data-pane', 'data-order-type']) }}
>
    @if ($icon)
        <x-ui.icon :name="$icon" />
    @endif
    @if ($label)
        <span>{{ $label }}</span>
    @else
        {{ $slot }}
    @endif
</button>
