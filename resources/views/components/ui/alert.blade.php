@props([
    'variant' => 'info',
    'dataTest' => null,
])
@php
    $variants = [
        'success' => 'alert-success',
        'warning' => 'alert-warning',
        'danger' => 'alert-danger',
        'info' => 'alert-info',
    ];
@endphp
<div class="alert {{ $variants[$variant] ?? $variants['info'] }}" role="alert" @if ($dataTest) data-testid="{{ $dataTest }}" @endif>
    {{ $slot }}
</div>
