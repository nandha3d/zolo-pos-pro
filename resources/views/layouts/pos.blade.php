@props([
    'title' => 'Zolo-POS- Pro',
    'outletName' => 'Main Outlet',
    'counterName' => 'Counter 1',
    'rtl' => false,
])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} — POS</title>
    @vite(['resources/js/app.ts', 'resources/css/pos.css', 'resources/js/pos.ts'])
    @stack('styles')
</head>
<body class="bg-light">
    <header class="pos-header-bar bg-dark text-white px-3 py-2 justify-content-between no-print">
        <div class="d-flex align-items-center gap-2 min-w-0">
            <span class="badge bg-primary">ZP</span>
            <span class="fw-semibold text-truncate">{{ $outletName }}</span>
            <span class="badge bg-secondary text-truncate">{{ $counterName }}</span>
        </div>

        <div class="d-flex align-items-center gap-2">
            <button
                type="button"
                id="pos-sync-badge"
                class="btn btn-sm pos-sync-badge"
                data-status="online"
                data-pending-count="0"
                data-bs-toggle="modal"
                data-bs-target="#remainingSyncModal"
                title="Remaining Sync Sales Data Preview"
            >
                0
            </button>
            {{ $headerActions ?? '' }}
        </div>
    </header>

    <main class="container-fluid py-2">
        {{ $slot }}
    </main>

    <!-- Remaining Sync Sales Data Preview Modal -->
    <div class="modal fade no-print" id="remainingSyncModal" tabindex="-1" aria-labelledby="remainingSyncModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="remainingSyncModalLabel">Remaining Sync Sales Data Preview</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="table-responsive">
                        <table class="table table-sm table-striped align-middle">
                            <thead>
                                <tr>
                                    <th>Order ID</th>
                                    <th>Customer</th>
                                    <th>Type</th>
                                    <th>Total</th>
                                    <th>Status</th>
                                    <th>Error</th>
                                </tr>
                            </thead>
                            <tbody id="remaining-sync-table-body"></tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" id="pos-export-sync-btn" class="btn btn-outline-secondary btn-sm">Export JSON</button>
                    <button type="button" id="pos-sync-now-btn" class="btn btn-primary btn-sm">Sync Now</button>
                </div>
            </div>
        </div>
    </div>

    @stack('scripts')
</body>
</html>
