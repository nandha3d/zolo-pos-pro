@props(['users' => collect(), 'roles' => [], 'outlets' => [], 'canAdd' => false])
<x-layout.app-shell title="Zolo-POS-Pro" header="Staff & Users">
    <x-patterns.page-header title="Staff & Users" subtitle="Tenant staff accounts, roles & outlet assignments" />

    <div class="row g-3">
        @if ($canAdd)
            <div class="col-12 col-lg-4">
                <x-ui.card title="Add Staff User">
                    <form method="POST" action="{{ route('users.store') }}">
                        @csrf
                        <x-ui.field for="full_name" label="Full Name" :required="true">
                            <x-ui.input id="full_name" name="full_name" :required="true" />
                        </x-ui.field>
                        <x-ui.field for="phone" label="Phone" :required="true">
                            <x-ui.input id="phone" name="phone" :required="true" />
                        </x-ui.field>
                        <x-ui.field for="email_address" label="Email" :required="true">
                            <x-ui.input id="email_address" name="email_address" type="email" :required="true" />
                        </x-ui.field>
                        <x-ui.field for="password" label="Password (min 8 chars)" :required="true">
                            <x-ui.input id="password" name="password" type="password" :required="true" />
                        </x-ui.field>
                        <x-ui.field for="designation" label="Designation" :required="true">
                            <x-ui.input id="designation" name="designation" :required="true" placeholder="Cashier" />
                        </x-ui.field>
                        @if (! empty($roles))
                            <x-ui.field for="role_id" label="Role">
                                <x-ui.select id="role_id" name="role_id" :options="$roles" />
                            </x-ui.field>
                        @endif
                        <x-ui.action-button tone="primary" type="submit" size="sm" icon="user" label="Create Staff" />
                    </form>
                </x-ui.card>
            </div>
        @endif

        <div class="col-12 {{ $canAdd ? 'col-lg-8' : '' }}">
            <x-ui.card title="Staff Directory">
                <x-patterns.data-grid :columns="['Name', 'Email', 'Designation', 'Role', 'Status']" emptyText="No users found.">
                    @foreach ($users as $u)
                        <tr>
                            <td class="fw-semibold">{{ $u->full_name }}</td>
                            <td>{{ $u->email_address }}</td>
                            <td>{{ $u->designation }}</td>
                            <td>{{ $u->role }}</td>
                            <td><x-ui.badge variant="success">{{ $u->active_status }}</x-ui.badge></td>
                        </tr>
                    @endforeach
                </x-patterns.data-grid>
            </x-ui.card>
        </div>
    </div>
</x-layout.app-shell>
