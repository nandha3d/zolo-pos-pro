@props(['customers' => collect()])
<x-layout.app-shell title="Zolo-POS-Pro" header="Customers">
    <x-patterns.page-header title="Customers" subtitle="Tenant customer master & loyalty balances" />

    <div class="row g-3">
        @if ($canAdd)
        <div class="col-12 col-lg-4">
            <x-ui.card title="Add Customer">
                <form method="POST" action="{{ route('customers.store') }}">
                    @csrf
                    <x-ui.field for="name" label="Full Name" :required="true">
                        <x-ui.input id="name" name="name" :required="true" :value="old('name')" />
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
                    <x-ui.action-button tone="primary" type="submit" size="sm" icon="user" label="Save Customer" />
                </form>
            </x-ui.card>
        </div>
        @endif

        <div class="col-12 {{ $canAdd ? 'col-lg-8' : '' }}">
            <x-ui.card title="Customer List">
                <x-patterns.data-grid :columns="['Name', 'Phone', 'Email', 'Address', 'Default Discount']" emptyText="No customers found.">
                    @foreach ($customers as $cust)
                        <tr>
                            <td class="fw-semibold">{{ $cust->name }}</td>
                            <td>{{ $cust->phone }}</td>
                            <td>{{ $cust->email }}</td>
                            <td>{{ $cust->address }}</td>
                            <td>{{ $cust->default_discount }}</td>
                        </tr>
                    @endforeach
                </x-patterns.data-grid>
            </x-ui.card>
        </div>
    </div>
</x-layout.app-shell>
