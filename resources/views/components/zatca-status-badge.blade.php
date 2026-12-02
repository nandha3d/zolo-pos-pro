@props([
    'status' => 'unknown',
    'environment' => 'sandbox',
])
@php
    $variant = match ($status) {
        'connected' => 'success',
        'error' => 'danger',
        default => 'info',
    };
@endphp
<x-ui.badge :variant="$variant" dataTest="zatca-connection-badge">
    ZATCA Phase 2 ({{ ucfirst($environment) }}): {{ ucfirst($status) }}
</x-ui.badge>
