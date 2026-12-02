<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Zolo Platform Control Plane — MFA Verification</title>
    @vite(['resources/css/app.css', 'resources/js/platform.ts'])
</head>
<body class="bg-dark text-light d-flex align-items-center justify-content-center min-vh-100 p-3">
    <main class="card bg-body-tertiary text-dark shadow-lg w-100" style="max-width: 440px;">
        <div class="card-body p-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h1 class="h4 mb-0 fw-bold">Two-Factor Verification</h1>
                <span class="badge text-bg-info text-uppercase">MFA Required</span>
            </div>
            <p class="small text-muted mb-4">Enter the 6-digit TOTP authenticator code or an unused single-use recovery code.</p>

            <div id="platform-mfa-alert" class="alert alert-danger d-none" role="alert"></div>

            <form id="platform-mfa-form" novalidate>
                <div class="mb-3">
                    <label for="platform-mfa-code" class="form-label">Authenticator or Recovery Code</label>
                    <input id="platform-mfa-code" name="code" type="text" class="form-control" required autocomplete="one-time-code" placeholder="123456">
                </div>
                <button type="submit" class="btn btn-primary w-100" data-testid="platform-mfa-submit">Verify MFA</button>
            </form>
        </div>
    </main>
</body>
</html>
