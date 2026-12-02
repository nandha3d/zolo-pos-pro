@props([
    'title' => 'Zolo-POS- Pro',
    'rtl' => false,
])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }}</title>
    @vite(['resources/js/app.ts', 'resources/css/app.css'])
</head>
<body class="d-flex align-items-center min-vh-100">
    <main class="container z-auth-container">
        {{ $slot }}
    </main>
</body>
</html>
