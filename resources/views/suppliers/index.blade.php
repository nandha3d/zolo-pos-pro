@props(['suppliers' => collect()])
<x-layout.app-shell title="Zolo-POS-Pro" header="Suppliers">
    <x-patterns.page-header title="Suppliers" subtitle="Tenant-isolated vendor directory" />

    <div class="row g-3">
        <div class="col-12 col-lg-4">
            <x-ui.card title="Add Supplier">
                <form method="POST" action="{{ route('suppliers.store') }}">
                    @csrf
                    <x-ui.field for="name" label="Supplier Name" :required="true">
                        <x-ui.input id="name" name="name" :required="true" :value="old('name')" />
                    </x-ui.field>
                    <x-ui.field for="contact_person" label="Contact Person">
                        <x-ui.input id="contact_person" name="contact_person" :value="old('contact_person')" />
                    </x-ui.field>
                    <x-ui.field for="phone" label="Phone" :required="true">
                        <x-ui.input id="phone" name="phone" :required="true" :value="old('phone')" />
                    </x-ui.field>
                    <x-ui.field for="email" label="Email">
                        <x-ui.input id="email" name="email" type="email" :value="old('email')" />
                    </x-ui.field>
                    <x-ui.field for="address" label="Address">
                        <x-ui.input id="address" name="address" :value="old('address')" />
                    </x-ui.field>
                    <x-ui.button type="submit" variant="primary" size="sm" icon="add" label="Save Supplier" />
                </form>
            </x-ui.card>
        </div>

        <div class="col-12 col-lg-8">
            <x-ui.card title="Supplier List">
                <x-patterns.data-grid :columns="['Name', 'Contact Person', 'Phone', 'Email', 'Address']" emptyText="No suppliers recorded yet.">
                    @foreach ($suppliers as $sup)
                        <tr>
                            <td class="fw-semibold">{{ $sup->name }}</td>
                            <td>{{ $sup->contact_person }}</td>
                            <td>{{ $sup->phone }}</td>
                            <td>{{ $sup->email }}</td>
                            <td>{{ $sup->address }}</td>
                        </tr>
                    @endforeach
                </x-patterns.data-grid>
            </x-ui.card>
        </div>
    </div>
</x-layout.app-shell>
