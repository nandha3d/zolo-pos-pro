<x-layouts.app title="Zolo-POS- Pro" header="Table Floor Plan Designer">
    <div class="card shadow-sm">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span class="fw-semibold">Floor Layout</span>
            <button type="button" id="save-table-layout-btn" class="btn btn-primary btn-sm">Save Layout</button>
        </div>
        <div class="card-body position-relative" id="table-designer-canvas" style="min-height: 480px;"></div>
    </div>
    @push('scripts')
        @vite(['resources/js/table-designer.ts'])
    @endpush
</x-layouts.app>
