@props([
    'message' => 'You do not have permission to access this resource.',
])
<x-layout.auth-shell title="Access Denied — Zolo POS Pro">
    <x-ui.card dataTest="access-denied-card">
        <div class="text-center">
            <x-ui.alert variant="danger">{{ $message }}</x-ui.alert>
            <a href="{{ route('dashboard') }}" class="btn z-btn z-btn--primary">Return to Dashboard</a>
        </div>
    </x-ui.card>
</x-layout.auth-shell>
