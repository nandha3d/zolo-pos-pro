@props(['activeRegister' => null])
<x-layout.app-shell title="Zolo POS Pro" header="Cash Register">
    <div class="card shadow-sm">
        <div class="card-body">
            @if ($activeRegister)
                <div class="alert alert-success mb-0">
                    Register #{{ $activeRegister->id }} is <strong>Open</strong> (Opening Balance: {{ number_format((float) $activeRegister->opening_balance, 2) }}).
                </div>
            @else
                <div class="alert alert-warning mb-0">
                    No open register found for the current outlet.
                </div>
            @endif
        </div>
    </div>
</x-layout.app-shell>
