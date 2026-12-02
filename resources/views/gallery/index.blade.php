@if (app()->environment('local', 'testing'))
<x-layout.app-shell title="Zolo-POS- Pro Component Gallery" header="Component Gallery (Local/Test Only)">
    <x-patterns.page-header title="Design System Gallery" subtitle="Canonical UI primitives and states" />

    <div class="row g-3">
        <div class="col-md-6">
            <x-ui.card title="Buttons">
                <div class="d-flex flex-wrap gap-2">
                    <x-ui.button variant="primary" icon="add" label="Primary" />
                    <x-ui.button variant="secondary" label="Secondary" />
                    <x-ui.button variant="quiet" icon="sync" label="Quiet" />
                    <x-ui.button variant="danger" icon="trash" label="Danger" />
                </div>
            </x-ui.card>
        </div>

        <div class="col-md-6">
            <x-ui.card title="Badges & Alerts">
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <x-ui.badge variant="success">Active</x-ui.badge>
                    <x-ui.badge variant="warning">Grace</x-ui.badge>
                    <x-ui.badge variant="danger">Offline</x-ui.badge>
                    <x-ui.badge variant="info">Info</x-ui.badge>
                </div>
                <x-ui.alert variant="info">Token-driven alert state.</x-ui.alert>
            </x-ui.card>
        </div>
    </div>
</x-layout.app-shell>
@endif
