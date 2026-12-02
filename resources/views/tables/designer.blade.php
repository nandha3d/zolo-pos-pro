<x-layout.app-shell title="Zolo-POS- Pro" header="Table Floor Plan Designer">
    <x-patterns.page-header title="Table Floor Plan Designer">
        <x-slot:actions>
            <x-ui.button id="save-table-layout-btn" variant="primary" size="sm" icon="check" label="Save Layout" />
        </x-slot:actions>
    </x-patterns.page-header>
    <x-ui.card title="Floor Layout">
        <div class="z-designer-canvas" id="table-designer-canvas"></div>
    </x-ui.card>
    @push('scripts')
        @vite(['resources/js/table-designer.ts'])
    @endpush
</x-layout.app-shell>
