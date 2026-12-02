@props([
    'orientation' => 'horizontal',
    'ariaLabel' => 'Button group',
    'id' => null,
])
@php
    $dirClass = $orientation === 'vertical' ? 'z-btn-group--vertical' : 'z-btn-group--horizontal';
    $extraClass = trim((string) ($attributes->get('class') ?? ''));
    $classes = trim('z-btn-group ' . $dirClass . ($extraClass !== '' ? ' ' . $extraClass : ''));
@endphp
<div
    role="group"
    data-slot="button-group"
    data-orientation="{{ $orientation }}"
    class="{{ $classes }}"
    @if ($id) id="{{ $id }}" @endif
    aria-label="{{ $ariaLabel }}"
>
    {{ $slot }}
</div>
