<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Zolo-POS- Pro — Customer Display</title>
    @vite(['resources/css/pos.css', 'resources/js/customer-display.ts'])
</head>
<body class="bg-dark text-white p-4">
    <div class="container">
        <h2 class="mb-3">Order Summary</h2>
        <div id="customer-display-items" class="mb-3"></div>
        <div class="display-5 fw-bold" id="customer-display-total">0.00</div>
    </div>
</body>
</html>
