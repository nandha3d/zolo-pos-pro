<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Zolo Platform Control Plane — Sign In</title>
    @vite(['resources/css/app.css', 'resources/js/platform.ts'])
</head>
<body class="bg-dark text-light d-flex align-items-center justify-content-center min-vh-100 p-3">
    <main class="card bg-body-tertiary text-dark shadow-lg w-100" style="max-width: 440px;">
        <div class="card-body p-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h1 class="h4 mb-0 fw-bold">Platform Control Plane</h1>
                <span class="badge text-bg-warning text-uppercase">{{ config('app.env') }}</span>
            </div>
            <p class="small text-muted mb-4">Isolated internal operator access. Merchant POS accounts cannot sign in here.</p>

            <div id="platform-auth-alert" class="alert alert-danger d-none" role="alert"></div>

            <form id="platform-login-form" novalidate>
                <div class="mb-3">
                    <label for="platform-email" class="form-label">Operator Email</label>
                    <input id="platform-email" name="email" type="email" class="form-control" required autocomplete="email">
                </div>
                <div class="mb-3">
                    <label for="platform-password" class="form-label">Password</label>
                    <input id="platform-password" name="password" type="password" class="form-control" required autocomplete="current-password">
                </div>
                <button type="submit" class="btn btn-primary w-100" data-testid="platform-login-submit">Continue to MFA</button>
            </form>
        </div>
    </main>
</body>
</html>
