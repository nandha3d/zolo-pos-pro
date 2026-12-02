@props(['records' => collect(), 'canPunch' => false])
<x-layout.app-shell title="Zolo-POS-Pro" header="Attendance">
    <x-patterns.page-header title="Staff Attendance" subtitle="Shift check-in and check-out logs">
        @if ($canPunch)
            <x-slot:actions>
                <div class="d-flex gap-2">
                    <form method="POST" action="{{ route('attendance.punch') }}">
                        @csrf
                        <x-ui.input name="action" type="hidden" value="check_in" />
                        <x-ui.action-button tone="primary" type="submit" size="sm" icon="clock" label="Check In" />
                    </form>
                    <form method="POST" action="{{ route('attendance.punch') }}">
                        @csrf
                        <x-ui.input name="action" type="hidden" value="check_out" />
                        <x-ui.action-button tone="secondary" type="submit" size="sm" icon="logout" label="Check Out" />
                    </form>
                </div>
            </x-slot:actions>
        @endif
    </x-patterns.page-header>

    <x-ui.card title="Attendance Log">
        <x-patterns.data-grid :columns="['Ref #', 'Employee', 'Date', 'In Time', 'Out Time', 'Status']" emptyText="No attendance records found.">
            @foreach ($records as $rec)
                <tr>
                    <td class="fw-semibold">{{ $rec->reference_no }}</td>
                    <td>{{ $rec->employee_name ?? '—' }}</td>
                    <td>{{ $rec->date }}</td>
                    <td>{{ $rec->in_time }}</td>
                    <td>{{ $rec->out_time ?? '—' }}</td>
                    <td><x-ui.badge :variant="(int) $rec->is_closed === 1 ? 'success' : 'warning'">{{ (int) $rec->is_closed === 1 ? 'Closed' : 'Checked In' }}</x-ui.badge></td>
                </tr>
            @endforeach
        </x-patterns.data-grid>
    </x-ui.card>
</x-layout.app-shell>
