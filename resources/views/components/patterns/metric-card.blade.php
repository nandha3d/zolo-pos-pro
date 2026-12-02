@props([
    'label',
    'value' => '0',
    'dataTest' => null,
])
<div class="z-metric-card" @if ($dataTest) data-testid="{{ $dataTest }}" @endif>
    <div class="z-metric-card__label">{{ $label }}</div>
    <div class="z-metric-card__value">{{ $value }}</div>
</div>
