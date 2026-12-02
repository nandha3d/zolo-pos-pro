@props([
    'title',
    'subtitle' => null,
])
<div class="z-page-header">
    <div>
        <h1 class="h4 mb-0 fw-bold">{{ $title }}</h1>
        @if ($subtitle)
            <div class="text-muted small">{{ $subtitle }}</div>
        @endif
    </div>
    @isset($actions)
        <div class="d-flex align-items-center gap-2 flex-wrap">{{ $actions }}</div>
    @endisset
</div>
