<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Zolo POS Pro — Forgot Password</title>
    @vite(['resources/css/app.css', 'resources/js/app.ts'])
</head>
<body class="bg-light d-flex align-items-center min-vh-100">
    <div class="container" style="max-width: 440px;">
        <div class="card shadow-sm">
            <div class="card-body p-4">
                <h4 class="fw-bold mb-3">Reset Password</h4>
                <form method="POST" action="{{ route('legacy.forgot-step-one') }}">
                    @csrf
                    <div class="mb-3">
                        <label for="email_address" class="form-label">Registered Email</label>
                        <input id="email_address" type="email" name="email_address" class="form-control" required>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Request Reset</button>
                </form>
                <div class="text-center mt-3">
                    <a href="{{ route('login') }}" class="small text-decoration-none">Back to Login</a>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
