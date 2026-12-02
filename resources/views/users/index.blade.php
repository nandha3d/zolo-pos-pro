@props(['users' => collect()])
<x-layout.app-shell title="Zolo POS Pro" header="Staff & Users">
    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr><th>Name</th><th>Email</th><th>Designation</th><th>Role</th><th>Status</th></tr>
                </thead>
                <tbody>
                    @forelse ($users as $u)
                        <tr>
                            <td>{{ $u->full_name }}</td>
                            <td>{{ $u->email_address }}</td>
                            <td>{{ $u->designation }}</td>
                            <td>{{ $u->role }}</td>
                            <td><span class="badge bg-success">{{ $u->active_status }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-3">No users found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-layout.app-shell>
