@props([
    'siteName' => 'Online Order — Zolo-POS- Pro',
])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $siteName }}</title>
    @vite(['resources/css/app.css', 'resources/js/online-order.ts'])
</head>
<body class="bg-light">
    <main class="container py-4">
        <h3 class="fw-bold mb-3">{{ $siteName }}</h3>
        <div id="online-order-menu" class="row g-3"></div>
    </main>
</body>
</html>
