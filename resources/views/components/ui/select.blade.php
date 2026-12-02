@props([
    'name',
    'id' => null,
    'options' => [],
    'selected' => null,
    'required' => false,
    'disabled' => false,
])
@php
    $selectId = $id ?? $name;
@endphp
<select
    id="{{ $selectId }}"
    name="{{ $name }}"
    class="form-select z-select"
    @if ($required) required @endif
    @if ($disabled) disabled @endif
    {{ $attributes->only(['aria-label']) }}
>
    @foreach ($options as $val => $label)
        <option value="{{ $val }}" @selected((string) $selected === (string) $val)>{{ $label }}</option>
    @endforeach
    {{ $slot }}
</select>
