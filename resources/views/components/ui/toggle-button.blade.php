@props([
    'label' => null,
    'icon' => null,
    'pressed' => false,
    'shape' => 'segment',
    'size' => 'sm',
    'id' => null,
    'dataTest' => null,
])
@php
    $isPressed = filter_var($pressed, FILTER_VALIDATE_BOOLEAN);
    $shapeClass = match ($shape) {
        'pill' => 'z-toggle-pill',
        'chip' => 'z-toggle-chip',
        default => 'z-toggle-segment',
    };
    $variantClass = $isPressed ? 'z-btn--primary' : 'z-btn--quiet';
    $sizes = [
        'xs' => 'z-btn--xs',
        'sm' => 'btn-sm z-btn--sm',
        'md' => '',
    ];
    $extraClass = trim((string) ($attributes->get('class') ?? ''));
    $classes = trim('btn z-btn z-toggle-btn ' . $shapeClass . ' ' . $variantClass . ' ' . ($sizes[$size] ?? '') . ($extraClass !== '' ? ' ' . $extraClass : ''));
@endphp
<button
    type="button"
    data-slot="toggle-button"
    data-shape="{{ $shape }}"
    aria-pressed="{{ $isPressed ? 'true' : 'false' }}"
    class="{{ $classes }}"
    @if ($id) id="{{ $id }}" @endif
    @if ($dataTest) data-testid="{{ $dataTest }}" @endif
    {{ $attributes->only(['aria-label', 'title', 'data-order-type', 'data-quick-filter', 'data-menu-size-opt', 'data-category-id', 'data-pane', 'data-tab']) }}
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
