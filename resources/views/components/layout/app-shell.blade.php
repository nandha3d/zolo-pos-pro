@props([
    'title' => 'Zolo POS Pro',
    'shortName' => 'ZP',
    'header' => null,
    'subscriptionStatus' => 'active',
    'graceDaysLeft' => null,
    'rtl' => false,
])
@php
    $navItems = [
        ['route' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'dashboard'],
        ['route' => 'pos', 'label' => 'POS Terminal', 'icon' => 'cart'],
        ['route' => 'kitchen', 'label' => 'Kitchen Display', 'icon' => 'kitchen'],
        ['route' => 'bar', 'label' => 'Bar Display', 'icon' => 'kitchen'],
        ['route' => 'waiter', 'label' => 'Waiter Panel', 'icon' => 'user'],
        ['route' => 'tables', 'label' => 'Tables', 'icon' => 'menu'],
        ['route' => 'sales', 'label' => 'Sales', 'icon' => 'sales'],
        ['route' => 'register', 'label' => 'Register', 'icon' => 'sales'],
        ['route' => 'catalog', 'label' => 'Catalog', 'icon' => 'menu'],
        ['route' => 'inventory', 'label' => 'Inventory', 'icon' => 'menu'],
        ['route' => 'reports', 'label' => 'Reports', 'icon' => 'sales'],
        ['route' => 'outlets', 'label' => 'Outlets', 'icon' => 'settings'],
        ['route' => 'users', 'label' => 'Users', 'icon' => 'user'],
        ['route' => 'subscription', 'label' => 'Subscription', 'icon' => 'lock'],
        ['route' => 'devices', 'label' => 'Devices', 'icon' => 'print'],
        ['route' => 'settings', 'label' => 'Settings', 'icon' => 'settings'],
    ];
    $themeOptions = [
        'stitch-ember' => 'Stitch Ember',
        'royal-indigo' => 'Royal Indigo',
        'ocean-teal' => 'Ocean Teal',
        'forest-emerald' => 'Forest Emerald',
        'slate-graphite' => 'Slate Graphite',
        'saffron-spice' => 'Saffron Spice',
        'ruby-bistro' => 'Ruby Bistro',
        'midnight-cobalt' => 'Midnight Cobalt',
        'espresso-gold' => 'Espresso Gold',
        'mint-fresh' => 'Mint Fresh',
        'terracotta-clay' => 'Terracotta Clay',
        'nordic-frost' => 'Nordic Frost',
        'crimson-velvet' => 'Crimson Velvet',
        'olive-garden' => 'Olive Garden',
        'plum-noir' => 'Plum Noir',
        'amber-harvest' => 'Amber Harvest',
        'cyan-wave' => 'Cyan Wave',
        'bronze-roast' => 'Bronze Roast',
        'steel-blue' => 'Steel Blue',
        'charcoal-lime' => 'Charcoal Lime',
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}" data-theme="stitch-ember" data-mode="light">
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
            <nav class="nav nav-pills flex-column gap-1 flex-grow-1" aria-label="Main Navigation">
                @if (isset($sidebar) && trim((string) $sidebar) !== '')
                    {{ $sidebar }}
                @else
                    @foreach ($navItems as $item)
                        @if (\Illuminate\Support\Facades\Route::has($item['route']))
                            <a href="{{ route($item['route']) }}"
                               class="nav-link text-white d-flex align-items-center gap-2 {{ request()->routeIs($item['route']) ? 'active' : '' }}">
                                <x-ui.icon :name="$item['icon']" />
                                <span>{{ $item['label'] }}</span>
                            </a>
                        @endif
                    @endforeach
                @endif
            </nav>
            @auth
                <form method="POST" action="{{ route('logout') }}" class="mt-3 pt-3 border-top">
                    @csrf
                    <x-ui.button type="submit" variant="quiet" size="sm" label="Sign Out" dataTest="logout-btn" />
                </form>
            @endauth
        </aside>

        <div class="flex-grow-1 d-flex flex-column min-w-0">
            <header class="z-topbar px-3 py-2 d-flex align-items-center justify-content-between gap-2 flex-wrap">
                <div class="d-flex align-items-center gap-2 min-w-0">
                    <x-ui.button variant="quiet" size="sm" icon="menu" aria-label="Toggle Menu" data-bs-toggle="offcanvas" data-bs-target="#zoloMobileSidebar" />
                    <div class="fw-semibold text-truncate">{{ $header ?? $title }}</div>
                </div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <x-ui.select id="zolo-theme-select" name="zolo_theme" :options="$themeOptions" selected="stitch-ember" aria-label="Select Theme" />
                    <x-ui.button id="zolo-mode-toggle" variant="quiet" size="sm" label="Dark / Light" aria-label="Toggle Dark Mode" />
                    {{ $headerActions ?? '' }}
                    @auth
                        <x-ui.badge variant="info">{{ auth()->user()->full_name ?? auth()->user()->email_address }}</x-ui.badge>
                    @endauth
                </div>
            </header>

            <main class="p-3 flex-grow-1">
                @if (session('status'))
                    <x-ui.alert variant="success">{{ session('status') }}</x-ui.alert>
                @endif
                {{ $slot }}
            </main>
        </div>
    </div>

    <div class="offcanvas offcanvas-start z-sidebar" tabindex="-1" id="zoloMobileSidebar">
        <div class="offcanvas-header">
            <h5 class="offcanvas-title">{{ $title }}</h5>
            <x-ui.button variant="quiet" size="sm" label="Close" data-bs-dismiss="offcanvas" aria-label="Close" />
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
