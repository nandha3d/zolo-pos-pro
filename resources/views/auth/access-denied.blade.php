@props([
    'message' => 'You do not have permission to access this resource.',
])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Access Denied — Zolo POS Pro</title>
    @vite(['resources/css/app.css', 'resources/js/app.ts'])
</head>
<body class="bg-light d-flex align-items-center min-vh-100">
    <div class="container" style="max-width: 480px;">
        <div class="card shadow-sm border-danger">
            <div class="card-body p-4 text-center">
                <h4 class="text-danger fw-bold mb-2">Access Denied</h4>
                <p class="text-muted mb-4">{{ $message }}</p>
                <a href="{{ route('dashboard') }}" class="btn btn-primary">Return to Dashboard</a>
            </div>
        </div>
    </div>
</body>
</html>
