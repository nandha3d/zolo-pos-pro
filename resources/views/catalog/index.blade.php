@props(['categories' => collect(), 'menus' => collect()])
<x-layout.app-shell title="Zolo POS Pro" header="Menu & Catalog">
    <div class="row g-3">
        <div class="col-md-4">
            <div class="card shadow-sm">
                <div class="card-header fw-semibold">Categories</div>
                <ul class="list-group list-group-flush">
                    @forelse ($categories as $category)
                        <li class="list-group-item">{{ $category->category_name }}</li>
                    @empty
                        <li class="list-group-item text-muted">No categories found.</li>
                    @endforelse
                </ul>
            </div>
        </div>
        <div class="col-md-8">
            <div class="card shadow-sm">
                <div class="card-header fw-semibold">Food Menus</div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0">
                        <thead>
                            <tr><th>Code</th><th>Name</th><th class="text-end">Price</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($menus as $menu)
                                <tr>
                                    <td>{{ $menu->code }}</td>
                                    <td>{{ $menu->name }}</td>
                                    <td class="text-end">{{ number_format((float) $menu->sale_price, 2) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-center text-muted py-3">No menus found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</x-layout.app-shell>
