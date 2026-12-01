@props([
    'sales' => [],
])
<x-layouts.app title="Zolo-POS- Pro" header="Sale List">
    <div class="card shadow-sm">
        <div class="card-body table-responsive">
            <table class="table table-hover align-middle" id="sales-list-table">
                <thead>
                    <tr>
                        <th>Sale No</th>
                        <th>Date</th>
                        <th>Customer</th>
                        <th>Payment Method</th>
                        <th>Total Payable</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($sales as $sale)
                        <tr>
                            <td>{{ $sale['sale_no'] ?? '' }}</td>
                            <td>{{ $sale['sale_date'] ?? '' }}</td>
                            <td>{{ $sale['customer_name'] ?? '' }}</td>
                            <td class="payment-method-cell">{{ $sale['payment_method_display'] ?? '' }}</td>
                            <td>{{ $sale['total_payable'] ?? '0.00' }}</td>
                            <td class="text-end">
                                <a href="{{ $sale['refund_url'] ?? '#' }}" class="btn btn-sm btn-outline-danger">Refund</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">No sales found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.app>
