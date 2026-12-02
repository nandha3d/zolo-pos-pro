@props([
    'outlets' => collect(),
    'areas' => collect(),
    'counters' => collect(),
    'printers' => collect(),
    'canAdd' => false,
])
<x-layout.app-shell title="Zolo-POS-Pro" header="Outlets">
    <x-patterns.page-header title="Outlets" subtitle="Branches, dining areas, POS counters & thermal printers" />

    <x-ui.card title="Outlets List" class="mb-3">
        <x-patterns.data-grid :columns="['Code', 'Outlet Name', 'Phone', 'Status']" emptyText="No outlets found.">
            @foreach ($outlets as $outlet)
                <tr>
                    <td class="fw-semibold">{{ $outlet->outlet_code }}</td>
                    <td>{{ $outlet->outlet_name }}</td>
                    <td>{{ $outlet->phone }}</td>
                    <td><x-ui.badge variant="success">{{ $outlet->active_status }}</x-ui.badge></td>
                </tr>
            @endforeach
        </x-patterns.data-grid>
    </x-ui.card>

    <div class="row g-3">
        <div class="col-12 col-lg-4">
            <x-ui.card title="Dining Areas" class="mb-3">
                @if ($canAdd)
                    <form method="POST" action="{{ route('outlets.sub.store', 'area') }}" class="mb-3">
                        @csrf
                        <x-ui.field for="area_name" label="Area Name" :required="true">
                            <x-ui.input id="area_name" name="area_name" :required="true" />
                        </x-ui.field>
                        <x-ui.action-button tone="primary" type="submit" size="sm" icon="add" label="Add Area" />
                    </form>
                @endif
                <x-patterns.data-grid :columns="['Area']" emptyText="No areas defined.">
                    @foreach ($areas as $area)
                        <tr><td>{{ $area->area_name }}</td></tr>
                    @endforeach
                </x-patterns.data-grid>
            </x-ui.card>
        </div>

        <div class="col-12 col-lg-4">
            <x-ui.card title="POS Counters" class="mb-3">
                @if ($canAdd)
                    <form method="POST" action="{{ route('outlets.sub.store', 'counter') }}" class="mb-3">
                        @csrf
                        <x-ui.field for="name" label="Counter Name" :required="true">
                            <x-ui.input id="name" name="name" :required="true" />
                        </x-ui.field>
                        <x-ui.action-button tone="primary" type="submit" size="sm" icon="add" label="Add Counter" />
                    </form>
                @endif
                <x-patterns.data-grid :columns="['Counter']" emptyText="No counters defined.">
                    @foreach ($counters as $cnt)
                        <tr><td>{{ $cnt->name }}</td></tr>
                    @endforeach
                </x-patterns.data-grid>
            </x-ui.card>
        </div>

        <div class="col-12 col-lg-4">
            <x-ui.card title="Thermal Printers" class="mb-3">
                @if ($canAdd)
                    <form method="POST" action="{{ route('outlets.sub.store', 'printer') }}" class="mb-3">
                        @csrf
                        <x-ui.field for="title" label="Printer Title" :required="true">
                            <x-ui.input id="title" name="title" :required="true" />
                        </x-ui.field>
                        <x-ui.field for="type" label="Type" :required="true">
                            <x-ui.select id="type" name="type" :options="['network' => 'Network / TCP', 'windows' => 'USB / Bridge', 'browser' => 'Browser']" selected="network" :required="true" />
                        </x-ui.field>
                        <x-ui.field for="printer_ip_address" label="IP Address">
                            <x-ui.input id="printer_ip_address" name="printer_ip_address" placeholder="192.168.1.50" />
                        </x-ui.field>
                        <x-ui.action-button tone="primary" type="submit" size="sm" icon="print" label="Add Printer" />
                    </form>
                @endif
                <x-patterns.data-grid :columns="['Printer', 'Type', 'IP']" emptyText="No printers configured.">
                    @foreach ($printers as $prt)
                        <tr>
                            <td>{{ $prt->title }}</td>
                            <td>{{ $prt->type }}</td>
                            <td>{{ $prt->printer_ip_address }}</td>
                        </tr>
                    @endforeach
                </x-patterns.data-grid>
            </x-ui.card>
        </div>
    </div>
</x-layout.app-shell>
