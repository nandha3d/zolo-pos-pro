@props([
    'id' => null,
    'columns' => [],
    'bodyId' => null,
    'emptyText' => 'No records found.',
])
<div class="z-table-wrap">
    <table class="table table-hover align-middle mb-0 z-table" @if ($id) id="{{ $id }}" @endif>
        @if (!empty($columns))
            <thead>
                <tr>
                    @foreach ($columns as $col)
                        <th>{{ $col }}</th>
                    @endforeach
                </tr>
            </thead>
        @endif
        <tbody @if ($bodyId) id="{{ $bodyId }}" @endif>
            @if (trim((string) $slot) === '')
                <tr>
                    <td colspan="{{ max(1, count($columns)) }}" class="text-center text-muted py-4">{{ $emptyText }}</td>
                </tr>
            @else
                {{ $slot }}
            @endif
        </tbody>
    </table>
</div>
