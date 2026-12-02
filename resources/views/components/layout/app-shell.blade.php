@props([
    'title' => 'Zolo-POS- Pro',
    'shortName' => 'ZP',
    'header' => null,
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
<body>
    @if ($subscriptionStatus === 'grace')
        <x-ui.alert variant="warning" dataTest="subscription-grace-banner">
            <strong>Subscription Expiring:</strong>
            Your offline subscription grace period has {{ $graceDaysLeft ?? 0 }} day(s) remaining. Please renew or upload a <code>.zolosub</code> key.
        </x-ui.alert>
    @endif

    <div class="d-flex min-vh-100">
        <aside id="zolo-sidebar" class="z-sidebar p-3 d-none d-lg-flex flex-column">
            <div class="d-flex align-items-center gap-2 mb-4">
                <x-ui.badge variant="info" dataTest="sidebar-short-name">{{ $shortName }}</x-ui.badge>
                <span class="fw-semibold text-truncate">{{ $title }}</span>
            </div>
            <nav class="nav flex-column gap-1" aria-label="Main Navigation">
                {{ $sidebar ?? '' }}
            </nav>
        </aside>

        <div class="flex-grow-1 d-flex flex-column min-w-0">
            <header class="z-topbar px-3 py-2 d-flex align-items-center justify-content-between">
                <x-ui.button variant="quiet" size="sm" icon="menu" aria-label="Toggle Menu" data-bs-toggle="offcanvas" data-bs-target="#zoloMobileSidebar" />
                <div class="fw-semibold text-truncate">{{ $header ?? $title }}</div>
                <div>{{ $headerActions ?? '' }}</div>
            </header>

            <main class="p-3 flex-grow-1">
                {{ $slot }}
            </main>
        </div>
    </div>

    <div class="offcanvas offcanvas-start z-sidebar" tabindex="-1" id="zoloMobileSidebar">
        <div class="offcanvas-header">
            <h5 class="offcanvas-title">{{ $title }}</h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="Close"></button>
        </div>
        <div class="offcanvas-body">
            <nav class="nav flex-column gap-1" aria-label="Mobile Navigation">
                {{ $sidebar ?? '' }}
            </nav>
        </div>
    </div>

    @stack('scripts')
</body>
</html>
