@props([
    'title' => 'Zolo-POS- Pro Platform Console',
    'header' => 'Platform Administration',
])
<x-layout.app-shell :title="$title" shortName="PL" :header="$header">
    <x-slot:headerActions>
        <x-ui.badge variant="warning" dataTest="platform-context-badge">Platform Console</x-ui.badge>
    </x-slot:headerActions>
    {{ $slot }}
</x-layout.app-shell>
