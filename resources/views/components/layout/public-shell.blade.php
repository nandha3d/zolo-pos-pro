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
    @vite(['resources/css/app.css', 'resources/js/online-order.ts'])
</head>
<body>
    <main class="container py-4">
        {{ $slot }}
    </main>
</body>
</html>
