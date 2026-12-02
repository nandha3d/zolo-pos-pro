@props([
    'message' => 'You do not have permission to access this resource.',
])
<x-layout.auth-shell title="Access Denied — Zolo POS Pro">
    <x-ui.card dataTest="access-denied-card">
        <div class="text-center">
            <x-ui.alert variant="danger">{{ $message }}</x-ui.alert>
            <x-ui.link-button :href="route('dashboard')" variant="primary" size="md" icon="home" label="Return to Dashboard" />
        </div>
    </x-ui.card>
</x-layout.auth-shell>
