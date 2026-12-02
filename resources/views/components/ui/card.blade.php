@props([
    'title' => null,
    'dataTest' => null,
])
<div {{ $attributes->class(['card', 'z-card']) }} @if ($dataTest) data-testid="{{ $dataTest }}" @endif>
    @if ($title)
        <div class="card-header fw-semibold">{{ $title }}</div>
    @endif
    <div class="card-body">
        {{ $slot }}
    </div>
    @isset($footer)
        <div class="card-footer">{{ $footer }}</div>
    @endisset
</div>
