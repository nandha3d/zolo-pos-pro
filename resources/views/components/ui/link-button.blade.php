@props([
    'href' => '#',
    'variant' => 'outline',
    'size' => 'sm',
    'icon' => null,
    'label' => null,
    'active' => false,
    'align' => 'center',
    'dataTest' => null,
])
@php
    $resolvedVariant = $active ? 'primary' : $variant;
    $variants = [
        'default' => 'btn z-btn z-btn--primary',
        'primary' => 'btn z-btn z-btn--primary',
        'secondary' => 'btn z-btn z-btn--secondary',
        'outline' => 'btn z-btn z-btn--outline z-btn--quiet',
        'quiet' => 'btn z-btn z-btn--outline z-btn--quiet',
        'ghost' => 'btn z-btn z-btn--ghost',
        'link' => 'btn z-btn z-btn--link',
    ];
    $sizes = [
        'xs' => 'z-btn--xs',
        'sm' => 'btn-sm z-btn--sm',
        'md' => '',
    ];
    $alignClass = $align === 'start' ? 'justify-content-start text-start' : '';
    $extraClass = trim((string) ($attributes->get('class') ?? ''));
    $classes = trim(($variants[$resolvedVariant] ?? $variants['outline']) . ' ' . ($sizes[$size] ?? '') . ' ' . $alignClass . ($extraClass !== '' ? ' ' . $extraClass : ''));
@endphp
<a
    href="{{ $href }}"
    data-slot="link-button"
    data-variant="{{ $resolvedVariant }}"
    class="{{ $classes }}"
    @if ($dataTest) data-testid="{{ $dataTest }}" @endif
    {{ $attributes->only(['aria-label', 'title']) }}
>
    @if ($icon)
        <x-ui.icon :name="$icon" />
    @endif
    @if ($label)
        <span>{{ $label }}</span>
    @else
        {{ $slot }}
    @endif
</a>
