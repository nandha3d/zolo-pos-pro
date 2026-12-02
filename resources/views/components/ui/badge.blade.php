@props([
    'variant' => 'info',
    'id' => null,
    'dataTest' => null,
])
@php
    $variants = [
        'success' => 'z-badge--success',
        'warning' => 'z-badge--warning',
        'danger' => 'z-badge--danger',
        'info' => 'z-badge--info',
    ];
    $cls = $variants[$variant] ?? $variants['info'];
@endphp
<span class="badge z-badge {{ $cls }}" @if ($id) id="{{ $id }}" @endif @if ($dataTest) data-testid="{{ $dataTest }}" @endif>
    {{ $slot }}
</span>
