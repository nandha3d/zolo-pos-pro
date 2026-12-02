@props([
    'icon' => 'menu',
    'variant' => 'outline',
    'size' => 'sm',
    'href' => null,
    'id' => null,
    'dataTest' => null,
    'ariaLabel' => 'Action',
    'title' => null,
    'disabled' => false,
])
@php
    $variants = [
        'outline' => 'btn z-btn z-btn--outline z-icon-btn',
        'ghost' => 'btn z-btn z-btn--ghost z-icon-btn',
        'subtle' => 'btn z-btn z-btn--secondary z-icon-btn',
    ];
    $sizes = [
        'xs' => 'z-btn--icon-xs',
        'sm' => 'z-btn--icon-sm',
        'md' => 'z-btn--icon',
    ];
    $extraClass = trim((string) ($attributes->get('class') ?? ''));
    $classes = trim(($variants[$variant] ?? $variants['outline']) . ' ' . ($sizes[$size] ?? $sizes['sm']) . ($extraClass !== '' ? ' ' . $extraClass : ''));
    $resolvedLabel = (string) ($attributes->get('aria-label') ?? $ariaLabel);
@endphp
@if ($href)
    <a
        href="{{ $href }}"
        data-slot="icon-button"
        class="{{ $classes }}"
        @if ($id) id="{{ $id }}" @endif
        @if ($dataTest) data-testid="{{ $dataTest }}" @endif
        aria-label="{{ $resolvedLabel }}"
        @if ($title) title="{{ $title }}" @endif
    >
        <x-ui.icon :name="$icon" />
    </a>
@else
    <button
        type="button"
        data-slot="icon-button"
        class="{{ $classes }}"
        @if ($id) id="{{ $id }}" @endif
        @if ($dataTest) data-testid="{{ $dataTest }}" @endif
        @if ($disabled) disabled @endif
        aria-label="{{ $resolvedLabel }}"
        @if ($title) title="{{ $title }}" @endif
        {{ $attributes->only(['aria-expanded', 'aria-controls', 'data-bs-toggle', 'data-bs-target']) }}
    >
        <x-ui.icon :name="$icon" />
    </button>
@endif
