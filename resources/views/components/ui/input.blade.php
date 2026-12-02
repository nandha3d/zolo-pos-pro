@props([
    'name',
    'id' => null,
    'type' => 'text',
    'value' => '',
    'placeholder' => '',
    'required' => false,
    'readonly' => false,
    'disabled' => false,
    'autocomplete' => null,
    'accept' => null,
    'maxlength' => null,
    'inputmode' => null,
])
@php
    $inputId = $id ?? $name;
    $allowedTypes = ['text', 'password', 'email', 'number', 'search', 'file', 'tel', 'date', 'hidden'];
    $safeType = in_array($type, $allowedTypes, true) ? $type : 'text';
@endphp
<input
    id="{{ $inputId }}"
    name="{{ $name }}"
    type="{{ $safeType }}"
    class="form-control z-input"
    @if ($safeType !== 'file' && $safeType !== 'password') value="{{ $value }}" @endif
    @if ($placeholder !== '') placeholder="{{ $placeholder }}" @endif
    @if ($autocomplete) autocomplete="{{ $autocomplete }}" @endif
    @if ($accept) accept="{{ $accept }}" @endif
    @if ($maxlength) maxlength="{{ $maxlength }}" @endif
    @if ($inputmode) inputmode="{{ $inputmode }}" @endif
    @if ($required) required @endif
    @if ($readonly) readonly @endif
    @if ($disabled) disabled @endif
    {{ $attributes->only(['aria-label', 'step', 'min', 'max']) }}
>
