@props([
    'status' => 'unknown',
    'environment' => 'sandbox',
])
@php
    $badgeClass = match ($status) {
        'connected' => 'bg-success',
        'error' => 'bg-danger',
        default => 'bg-secondary',
    };
@endphp
<span class="badge {{ $badgeClass }}" id="zatca-connection-badge" data-environment="{{ $environment }}">
    ZATCA Phase 2 ({{ ucfirst($environment) }}): {{ ucfirst($status) }}
</span>
