@props(['outlets' => collect()])
<x-layout.app-shell title="Zolo POS Pro" header="Outlets">
    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr><th>Code</th><th>Outlet Name</th><th>Phone</th><th>Status</th></tr>
                </thead>
                <tbody>
                    @forelse ($outlets as $outlet)
                        <tr>
                            <td>{{ $outlet->outlet_code }}</td>
                            <td>{{ $outlet->outlet_name }}</td>
                            <td>{{ $outlet->phone }}</td>
                            <td><span class="badge bg-success">{{ $outlet->active_status }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-3">No outlets found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-layout.app-shell>
