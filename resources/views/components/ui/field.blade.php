@props([
    'for',
    'label',
    'help' => null,
    'error' => null,
    'required' => false,
])
<div class="mb-3">
    <label for="{{ $for }}" class="form-label fw-medium">
        {{ $label }}
        @if ($required)
            <span class="text-danger" aria-hidden="true">*</span>
        @endif
    </label>
    {{ $slot }}
    @if ($help)
        <div class="form-text">{{ $help }}</div>
    @endif
    @if ($error)
        <div class="invalid-feedback d-block">{{ $error }}</div>
    @endif
</div>
