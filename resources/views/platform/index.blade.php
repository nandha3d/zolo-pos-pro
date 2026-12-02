<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Zolo Platform Control Plane</title>
    @vite(['resources/css/app.css', 'resources/js/platform.ts'])
</head>
<body class="bg-light">
    <div id="platform-shell" class="min-vh-100 d-flex flex-column" data-testid="platform-portal-shell">
        <header class="bg-dark text-white px-3 py-2 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="d-flex align-items-center gap-2">
                <span class="fw-bold">Zolo Platform Control</span>
                <span class="badge text-bg-warning text-uppercase" id="platform-env-badge">{{ config('app.env') }}</span>
                <span class="badge text-bg-success" id="platform-mfa-badge">MFA Verified</span>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="small text-light-emphasis" id="platform-operator-summary">Loading operator...</span>
                <button type="button" id="platform-logout-btn" class="btn btn-outline-light btn-sm" data-testid="platform-logout-btn">Sign Out</button>
            </div>
        </header>

        <nav class="bg-white border-bottom px-3 py-2 overflow-auto" aria-label="Platform Navigation">
            <div class="d-flex gap-2 flex-nowrap" role="tablist" id="platform-nav-tabs">
                <button type="button" class="btn btn-sm btn-primary" data-tab="overview">Overview</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-tab="tenants">Tenants</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-tab="plans">Plans &amp; Subscriptions</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-tab="billing">Invoices &amp; Payments</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-tab="devices">Devices</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-tab="integrations">Integrations</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-tab="support">Support</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-tab="audit">Audit</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-tab="system">System Health</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-tab="access">Access Management</button>
            </div>
        </nav>

        <main class="container-fluid py-4 flex-grow-1">
            <div id="platform-status-banner" class="alert d-none mb-3" role="status"></div>
            <div id="platform-tab-content" aria-live="polite">
                <div class="text-muted">Loading platform control-plane metrics...</div>
            </div>
        </main>
    </div>
</body>
</html>
