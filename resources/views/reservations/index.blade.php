@props(['reservations' => collect()])
<x-layout.app-shell title="Zolo-POS-Pro" header="Reservations">
    <x-patterns.page-header title="Table Reservations" subtitle="Upcoming guest bookings & table assignments" />

    <div class="row g-3">
        <div class="col-12 col-lg-4">
            <x-ui.card title="New Reservation">
                <form method="POST" action="{{ route('reservations.store') }}">
                    @csrf
                    <x-ui.field for="name" label="Guest Name" :required="true">
                        <x-ui.input id="name" name="name" :required="true" />
                    </x-ui.field>
                    <x-ui.field for="phone" label="Phone" :required="true">
                        <x-ui.input id="phone" name="phone" :required="true" />
                    </x-ui.field>
                    <x-ui.field for="number_of_guest" label="Party Size" :required="true">
                        <x-ui.input id="number_of_guest" name="number_of_guest" type="number" value="2" :required="true" />
                    </x-ui.field>
                    <x-ui.field for="reservation_date" label="Date" :required="true">
                        <x-ui.input id="reservation_date" name="reservation_date" type="date" :required="true" />
                    </x-ui.field>
                    <x-ui.field for="reservation_time" label="Time" :required="true">
                        <x-ui.input id="reservation_time" name="reservation_time" placeholder="19:30" :required="true" />
                    </x-ui.field>
                    <x-ui.action-button tone="primary" type="submit" size="sm" icon="calendar" label="Save Reservation" />
                </form>
            </x-ui.card>
        </div>

        <div class="col-12 col-lg-8">
            <x-ui.card title="Reservations List">
                <x-patterns.data-grid :columns="['Guest', 'Phone', 'Guests', 'Date', 'Time', 'Status']" emptyText="No reservations found.">
                    @foreach ($reservations as $res)
                        <tr>
                            <td class="fw-semibold">{{ $res->name }}</td>
                            <td>{{ $res->phone }}</td>
                            <td>{{ (int) $res->number_of_guest }}</td>
                            <td>{{ $res->reservation_date }}</td>
                            <td>{{ $res->reservation_time }}</td>
                            <td><x-ui.badge variant="info">{{ $res->status }}</x-ui.badge></td>
                        </tr>
                    @endforeach
                </x-patterns.data-grid>
            </x-ui.card>
        </div>
    </div>
</x-layout.app-shell>
