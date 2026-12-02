@props([
    'variant' => 'default',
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
        'default' => 'btn z-btn z-btn--primary',
        'primary' => 'btn z-btn z-btn--primary',
        'secondary' => 'btn z-btn z-btn--secondary',
        'outline' => 'btn z-btn z-btn--outline z-btn--quiet',
        'quiet' => 'btn z-btn z-btn--outline z-btn--quiet',
        'ghost' => 'btn z-btn z-btn--ghost',
        'destructive' => 'btn z-btn z-btn--danger',
        'danger' => 'btn z-btn z-btn--danger',
        'soft-danger' => 'btn z-btn z-btn--soft-danger',
        'link' => 'btn z-btn z-btn--link',
    ];
    $sizes = [
        'xs' => 'z-btn--xs',
        'sm' => 'btn-sm z-btn--sm',
        'md' => '',
        'default' => '',
        'lg' => 'btn-lg z-btn--lg',
        'icon' => 'z-btn--icon',
        'icon-sm' => 'z-btn--icon-sm',
        'icon-xs' => 'z-btn--icon-xs',
    ];
    $extraClass = trim((string) ($attributes->get('class') ?? ''));
    $classes = trim(($variants[$variant] ?? $variants['default']) . ' ' . ($sizes[$size] ?? '') . ($extraClass !== '' ? ' ' . $extraClass : ''));
@endphp
<button
    type="{{ in_array($type, ['button', 'submit', 'reset'], true) ? $type : 'button' }}"
    data-slot="button"
    data-variant="{{ $variant }}"
    data-size="{{ $size }}"
    class="{{ $classes }}"
    @if ($id) id="{{ $id }}" @endif
    @if ($dataTest) data-testid="{{ $dataTest }}" @endif
    @if ($disabled) disabled @endif
    {{ $attributes->only(['aria-label', 'aria-pressed', 'title', 'data-bs-toggle', 'data-bs-target', 'data-bs-dismiss', 'data-category-id', 'data-status', 'data-pending-count', 'data-tab', 'data-pane', 'data-order-type', 'data-menu-size-opt', 'data-quick-filter']) }}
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
