@props([
    'title' => 'Zolo POS Pro',
    'header' => null,
    'shortName' => 'ZP',
    'subscriptionStatus' => 'active',
    'graceDaysLeft' => null,
    'rtl' => false,
])
@php
    $navItems = [
        ['route' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'bi-speedometer2'],
        ['route' => 'pos', 'label' => 'POS Terminal', 'icon' => 'bi-cart4'],
        ['route' => 'kitchen', 'label' => 'Kitchen Display', 'icon' => 'bi-fire'],
        ['route' => 'bar', 'label' => 'Bar Display', 'icon' => 'bi-cup-straw'],
        ['route' => 'waiter', 'label' => 'Waiter Panel', 'icon' => 'bi-person-badge'],
        ['route' => 'tables', 'label' => 'Tables', 'icon' => 'bi-grid-3x3'],
        ['route' => 'sales', 'label' => 'Sales', 'icon' => 'bi-receipt'],
        ['route' => 'register', 'label' => 'Register', 'icon' => 'bi-cash-stack'],
        ['route' => 'catalog', 'label' => 'Catalog', 'icon' => 'bi-journal-text'],
        ['route' => 'inventory', 'label' => 'Inventory', 'icon' => 'bi-box-seam'],
        ['route' => 'reports', 'label' => 'Reports', 'icon' => 'bi-bar-chart'],
        ['route' => 'outlets', 'label' => 'Outlets', 'icon' => 'bi-shop'],
        ['route' => 'users', 'label' => 'Users', 'icon' => 'bi-people'],
        ['route' => 'subscription', 'label' => 'Subscription', 'icon' => 'bi-credit-card'],
        ['route' => 'devices', 'label' => 'Devices', 'icon' => 'bi-tablet'],
        ['route' => 'settings', 'label' => 'Settings', 'icon' => 'bi-gear'],
    ];
@endphp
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
            Your subscription grace period has {{ $graceDaysLeft ?? 0 }} day(s) remaining.
        </div>
    @endif

    <div class="d-flex min-vh-100">
        <aside id="zolo-sidebar" class="bg-dark text-white p-3 d-none d-lg-flex flex-column" style="width: 250px;">
            <div class="d-flex align-items-center gap-2 mb-4">
                <span class="badge bg-primary fs-6" data-bs-toggle="tooltip" title="{{ $title }}">{{ $shortName }}</span>
                <span class="fw-semibold text-truncate">{{ $title }}</span>
            </div>
            <nav class="nav nav-pills flex-column gap-1 flex-grow-1" aria-label="Main Navigation">
                @if (isset($sidebar) && trim((string) $sidebar) !== '')
                    {{ $sidebar }}
                @else
                    @foreach ($navItems as $item)
                        @if (\Illuminate\Support\Facades\Route::has($item['route']))
                            <a href="{{ route($item['route']) }}"
                               class="nav-link text-white d-flex align-items-center gap-2 {{ request()->routeIs($item['route']) ? 'active bg-primary' : '' }}">
                                <i class="bi {{ $item['icon'] }}"></i>
                                <span>{{ $item['label'] }}</span>
                            </a>
                        @endif
                    @endforeach
                @endif
            </nav>
            @auth
                <form method="POST" action="{{ route('logout') }}" class="mt-3 pt-3 border-top border-secondary">
                    @csrf
                    <button type="submit" class="btn btn-outline-light btn-sm w-100" data-testid="logout-btn">
                        <i class="bi bi-box-arrow-right me-1"></i> Sign Out
                    </button>
                </form>
            @endauth
        </aside>

        <div class="flex-grow-1 d-flex flex-column min-w-0">
            <header class="bg-white border-bottom px-3 py-2 d-flex align-items-center justify-content-between gap-2">
                <div class="d-flex align-items-center gap-2 min-w-0">
                    <button class="btn btn-outline-secondary d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#zoloMobileSidebar" aria-label="Toggle Menu">
                        <i class="bi bi-list"></i>
                    </button>
                    <div class="fw-semibold text-truncate">{{ $header ?? $title }}</div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    {{ $headerActions ?? '' }}
                    @auth
                        <span class="badge bg-secondary-subtle text-dark">{{ auth()->user()->full_name ?? auth()->user()->email_address }}</span>
                    @endauth
                </div>
            </header>

            <main class="p-3 flex-grow-1">
                @if (session('status'))
                    <div class="alert alert-success py-2">{{ session('status') }}</div>
                @endif
                {{ $slot }}
            </main>
        </div>
    </div>

    <div class="offcanvas offcanvas-start bg-dark text-white" tabindex="-1" id="zoloMobileSidebar">
        <div class="offcanvas-header">
            <h5 class="offcanvas-title">{{ $title }}</h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="Close"></button>
        </div>
        <div class="offcanvas-body d-flex flex-column">
            <nav class="nav nav-pills flex-column gap-1 flex-grow-1">
                @foreach ($navItems as $item)
                    @if (\Illuminate\Support\Facades\Route::has($item['route']))
                        <a href="{{ route($item['route']) }}"
                           class="nav-link text-white d-flex align-items-center gap-2 {{ request()->routeIs($item['route']) ? 'active bg-primary' : '' }}">
                            <i class="bi {{ $item['icon'] }}"></i>
                            <span>{{ $item['label'] }}</span>
                        </a>
                    @endif
                @endforeach
            </nav>
        </div>
    </div>

    @stack('scripts')
</body>
</html>
