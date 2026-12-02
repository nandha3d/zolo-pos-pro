<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ ($page['props']['tenant']['rtl'] ?? false) ? 'rtl' : 'ltr' }}" data-theme="stitch-ember" data-mode="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title inertia>{{ config('app.name', 'Zolo POS Pro') }}</title>
    @viteReactRefresh
    @vite(['resources/css/react.css', 'resources/js/inertia.tsx'])
    @inertiaHead
</head>
<body>
    @inertia
</body>
</html>
