@props([
    'siteName' => 'Online Order — Zolo-POS- Pro',
])
<x-layout.public-shell :title="$siteName">
    <x-patterns.page-header :title="$siteName" />
    <div id="online-order-menu" class="row g-3"></div>
</x-layout.public-shell>
