@props(['roles' => collect(), 'permissions' => collect(), 'canAdd' => false])
<x-layout.app-shell title="Zolo-POS-Pro" header="Roles & Permissions">
    <x-patterns.page-header title="Roles & Grant Ceiling" subtitle="Normalized tenant RBAC roles & permission catalog" />

    <div class="row g-3">
        @if ($canAdd)
            <div class="col-12 col-lg-4">
                <x-ui.card title="Create Role">
                    <form method="POST" action="{{ route('roles.store') }}">
                        @csrf
                        <x-ui.field for="role_name" label="Role Name" :required="true">
                            <x-ui.input id="role_name" name="role_name" :required="true" placeholder="Shift Supervisor" />
                        </x-ui.field>
                        <x-ui.action-button tone="primary" type="submit" size="sm" icon="shield" label="Save Role" />
                    </form>
                </x-ui.card>
            </div>
        @endif

        <div class="col-12 {{ $canAdd ? 'col-lg-8' : '' }}">
            <x-ui.card title="Tenant Roles" class="mb-3">
                <x-patterns.data-grid :columns="['Name', 'Slug', 'Type']" emptyText="No roles found.">
                    @foreach ($roles as $role)
                        <tr>
                            <td class="fw-semibold">{{ $role->name }}</td>
                            <td><code>{{ $role->slug }}</code></td>
                            <td><x-ui.badge :variant="$role->is_system ? 'info' : 'success'">{{ $role->is_system ? 'System' : 'Custom' }}</x-ui.badge></td>
                        </tr>
                    @endforeach
                </x-patterns.data-grid>
            </x-ui.card>

            <x-ui.card title="Permission Catalog">
                <x-patterns.data-grid :columns="['Code', 'Module', 'Action']" emptyText="No permissions indexed.">
                    @foreach ($permissions as $perm)
                        <tr>
                            <td><code>{{ $perm->permission_key }}</code></td>
                            <td>{{ $perm->module_name }}</td>
                            <td>{{ $perm->action_name }}</td>
                        </tr>
                    @endforeach
                </x-patterns.data-grid>
            </x-ui.card>
        </div>
    </div>
</x-layout.app-shell>
