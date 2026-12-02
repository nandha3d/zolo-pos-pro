@props([
    'title' => 'Zolo-POS-Pro',
    'shortName' => 'Z',
    'header' => null,
    'subscriptionStatus' => 'active',
    'graceDaysLeft' => null,
    'rtl' => false,
    'navigationSections' => [],
])
@php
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
    $authUser = auth()->user();
    $displayName = (string) ($authUser?->full_name ?? $authUser?->email_address ?? 'User');
    $parts = preg_split('/\s+/', trim($displayName)) ?: [];
    $initials = strtoupper(substr($parts[0] ?? 'Z', 0, 1) . substr($parts[1] ?? ($parts[0] ?? 'P'), 0, 1));
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}" data-theme="stitch-ember" data-mode="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }}</title>
    @vite(['resources/js/app.ts', 'resources/css/app.css'])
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
        <aside id="zolo-sidebar" class="z-sidebar p-3 d-none d-lg-flex flex-column" data-collapsed="false">
            <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                <div class="d-flex align-items-center gap-2 min-w-0">
                    <span class="z-brand-mark" data-testid="sidebar-short-name">{{ substr($shortName, 0, 1) ?: 'Z' }}</span>
                    <span class="fw-bold text-truncate z-sidebar-brand-text">{{ $title }}</span>
                </div>
                <x-ui.icon-button id="zolo-sidebar-collapse" variant="ghost" size="sm" icon="sliders" ariaLabel="Collapse Sidebar" title="Collapse Sidebar" />
            </div>

            <div class="z-sidebar-search-wrap mb-3">
                <x-ui.input name="sidebar_search" id="zolo-sidebar-search" type="search" placeholder="Search menu..." aria-label="Filter navigation" />
            </div>

            <nav class="z-sidebar-scroll flex-grow-1" aria-label="Main Navigation">
                @if (isset($sidebar) && trim((string) $sidebar) !== '')
                    {{ $sidebar }}
                @else
                    <x-patterns.sidebar-nav :sections="$navigationSections" />
                @endif
            </nav>

            @auth
                <form method="POST" action="{{ route('logout') }}" class="mt-3 pt-3 border-top d-grid">
                    @csrf
                    <x-ui.danger-button mode="soft" type="submit" size="sm" icon="logout" label="Sign Out" dataTest="logout-btn" />
                </form>
            @endauth
        </aside>

        <div class="flex-grow-1 d-flex flex-column min-w-0">
            <header class="z-topbar px-3 py-2 d-flex align-items-center justify-content-between gap-2 flex-wrap">
                <div class="d-flex align-items-center gap-2 min-w-0">
                    <div class="d-lg-none">
                        <x-ui.icon-button variant="outline" size="sm" icon="menu" ariaLabel="Toggle Menu" data-bs-toggle="offcanvas" data-bs-target="#zoloMobileSidebar" />
                    </div>
                    <div class="d-none d-md-flex align-items-center gap-1" aria-label="Quick Screen Shortcuts">
                        <x-ui.icon-button :href="route('pos')" variant="outline" size="sm" icon="cart" ariaLabel="POS Terminal" title="POS Terminal" />
                        <x-ui.icon-button :href="route('register')" variant="outline" size="sm" icon="wallet" ariaLabel="Cash Register" title="Cash Register" />
                        <x-ui.icon-button :href="route('kitchen')" variant="outline" size="sm" icon="kitchen" ariaLabel="Kitchen Display" title="Kitchen Display" />
                        <x-ui.icon-button :href="route('waiter')" variant="outline" size="sm" icon="user" ariaLabel="Waiter Panel" title="Waiter Panel" />
                        <x-ui.icon-button :href="route('tables')" variant="outline" size="sm" icon="table" ariaLabel="Tables & Areas" title="Tables & Areas" />
                    </div>
                    <div class="fw-semibold text-truncate ms-1">{{ $header ?? $title }}</div>
                </div>

                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <x-ui.select id="zolo-theme-select" name="zolo_theme" :options="$themeOptions" selected="stitch-ember" aria-label="Select Theme" />
                    <x-ui.toggle-button id="zolo-mode-toggle" shape="pill" size="sm" icon="moon" label="Dark / Light" aria-label="Toggle Dark Mode" />
                    {{ $headerActions ?? '' }}
                    @auth
                        <div class="d-flex align-items-center gap-2 ps-2 border-start">
                            <div class="d-none d-sm-flex flex-column text-end lh-sm">
                                <span class="small fw-semibold">{{ $displayName }}</span>
                                <span class="small text-muted">{{ $authUser?->designation ?? $authUser?->role ?? 'Staff' }}</span>
                            </div>
                            <span class="z-user-avatar" aria-hidden="true">{{ $initials }}</span>
                        </div>
                    @endauth
                </div>
            </header>

            <main class="p-3 flex-grow-1">
                @if (session('status'))
                    <x-ui.alert variant="success">{{ session('status') }}</x-ui.alert>
                @endif
                {{ $slot }}
            </main>

            <footer class="z-footer-bar px-3 py-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span>{{ $title }}</span>
                <span>Version {{ config('zolo.version', '7.8-laravel13') }}</span>
            </footer>
        </div>
    </div>

    <div class="offcanvas offcanvas-start z-sidebar" tabindex="-1" id="zoloMobileSidebar">
        <div class="offcanvas-header border-bottom">
            <div class="d-flex align-items-center gap-2">
                <span class="z-brand-mark">{{ substr($shortName, 0, 1) ?: 'Z' }}</span>
                <h5 class="offcanvas-title mb-0">{{ $title }}</h5>
            </div>
            <x-ui.button variant="ghost" size="sm" label="Close" data-bs-dismiss="offcanvas" aria-label="Close" />
        </div>
        <div class="offcanvas-body d-flex flex-column gap-3">
            @if (isset($sidebar) && trim((string) $sidebar) !== '')
                <nav class="nav flex-column gap-1" aria-label="Mobile Navigation">{{ $sidebar }}</nav>
            @else
                <nav class="flex-grow-1" aria-label="Mobile Navigation">
                    <x-patterns.sidebar-nav :sections="$navigationSections" instance="mobile" />
                </nav>
            @endif
            @auth
                <form method="POST" action="{{ route('logout') }}" class="pt-3 border-top d-grid">
                    @csrf
                    <x-ui.danger-button mode="soft" type="submit" size="sm" icon="logout" label="Sign Out" />
                </form>
            @endauth
        </div>
    </div>

    @stack('scripts')
</body>
</html>
