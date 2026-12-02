@props([
    'mode' => 'soft',
    'type' => 'submit',
    'size' => 'sm',
    'icon' => 'trash',
    'label' => 'Delete',
    'disabled' => false,
    'id' => null,
    'dataTest' => null,
])
@php
    $modes = [
        'solid' => 'btn z-btn z-btn--danger',
        'soft' => 'btn z-btn z-btn--soft-danger',
        'outline' => 'btn z-btn z-btn--outline-danger',
        'ghost' => 'btn z-btn z-btn--ghost-danger',
    ];
    $sizes = [
        'xs' => 'z-btn--xs',
        'sm' => 'btn-sm z-btn--sm',
        'md' => '',
    ];
    $extraClass = trim((string) ($attributes->get('class') ?? ''));
    $classes = trim(($modes[$mode] ?? $modes['soft']) . ' ' . ($sizes[$size] ?? '') . ($extraClass !== '' ? ' ' . $extraClass : ''));
@endphp
<button
    type="{{ in_array($type, ['submit', 'button', 'reset'], true) ? $type : 'submit' }}"
    data-slot="danger-button"
    data-mode="{{ $mode }}"
    class="{{ $classes }}"
    @if ($id) id="{{ $id }}" @endif
    @if ($dataTest) data-testid="{{ $dataTest }}" @endif
    @if ($disabled) disabled @endif
    {{ $attributes->only(['aria-label', 'title']) }}
>
    @if ($icon)
        <x-ui.icon :name="$icon" />
    @endif
    <span>{{ $label }}</span>
</button>
