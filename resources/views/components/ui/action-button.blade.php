@props([
    'tone' => 'primary',
    'type' => 'submit',
    'size' => 'sm',
    'icon' => 'check',
    'iconRight' => null,
    'label' => 'Save',
    'kbd' => null,
    'disabled' => false,
    'id' => null,
    'dataTest' => null,
])
@php
    $tones = [
        'primary' => 'btn z-btn z-btn--primary z-btn-action',
        'secondary' => 'btn z-btn z-btn--secondary z-btn-action',
        'outline' => 'btn z-btn z-btn--outline z-btn-action',
    ];
    $sizes = [
        'xs' => 'z-btn--xs',
        'sm' => 'btn-sm z-btn--sm',
        'md' => '',
        'lg' => 'btn-lg z-btn--lg',
    ];
    $extraClass = trim((string) ($attributes->get('class') ?? ''));
    $classes = trim(($tones[$tone] ?? $tones['primary']) . ' ' . ($sizes[$size] ?? '') . ($extraClass !== '' ? ' ' . $extraClass : ''));
@endphp
<button
    type="{{ in_array($type, ['submit', 'button', 'reset'], true) ? $type : 'submit' }}"
    data-slot="action-button"
    data-tone="{{ $tone }}"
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
    @if ($kbd)
        <kbd class="z-kbd">{{ $kbd }}</kbd>
    @endif
    @if ($iconRight)
        <x-ui.icon :name="$iconRight" />
    @endif
</button>
