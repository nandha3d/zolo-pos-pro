@props([
    'title' => 'Zolo-POS- Pro',
    'shortName' => 'ZP',
    'subscriptionStatus' => 'active',
    'graceDaysLeft' => null,
    'rtl' => false,
])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.ts'])
    @stack('styles')
</head>
<body class="bg-light">
    @if ($subscriptionStatus === 'grace')
        <div class="alert alert-warning rounded-0 mb-0 py-2 text-center" role="alert" data-testid="subscription-grace-banner">
            <strong>Subscription Expiring:</strong>
            Your offline subscription grace period has {{ $graceDaysLeft ?? 0 }} day(s) remaining. Please renew or upload a <code>.zolosub</code> key.
        </div>
    @endif

    <div class="d-flex min-vh-100">
        <aside id="zolo-sidebar" class="bg-dark text-white p-3 d-none d-lg-flex flex-column" style="width: 250px;">
            <div class="d-flex align-items-center gap-2 mb-4">
                <span class="badge bg-primary fs-6" data-bs-toggle="tooltip" title="{{ $title }}">{{ $shortName }}</span>
                <span class="fw-semibold text-truncate">{{ $title }}</span>
            </div>
            <nav class="nav flex-column gap-1">
                {{ $sidebar ?? '' }}
            </nav>
        </aside>

        <div class="flex-grow-1 d-flex flex-column min-w-0">
            <header class="bg-white border-bottom px-3 py-2 d-flex align-items-center justify-content-between">
                <button class="btn btn-outline-secondary d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#zoloMobileSidebar" aria-label="Toggle Menu">
                    <i class="bi bi-list"></i>
                </button>
                <div class="fw-semibold text-truncate">{{ $header ?? $title }}</div>
                <div>{{ $headerActions ?? '' }}</div>
            </header>

            <main class="p-3 flex-grow-1">
                {{ $slot }}
            </main>
        </div>
    </div>

    <div class="offcanvas offcanvas-start bg-dark text-white" tabindex="-1" id="zoloMobileSidebar">
        <div class="offcanvas-header">
            <h5 class="offcanvas-title">{{ $title }}</h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="Close"></button>
        </div>
        <div class="offcanvas-body">
            <nav class="nav flex-column gap-1">
                {{ $sidebar ?? '' }}
            </nav>
        </div>
    </div>

    @stack('scripts')
</body>
</html>
