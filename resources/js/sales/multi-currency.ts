export interface PaymentMethodEntry {
    method_name: string;
    base_amount: number;
    base_symbol: string;
    foreign_amount?: number;
    foreign_symbol?: string;
}

export function formatMultiCurrencyPayment(entry: PaymentMethodEntry): string {
    const base = `${entry.base_symbol}${entry.base_amount.toFixed(2)}`;
    if (entry.foreign_amount !== undefined && entry.foreign_symbol) {
        return `${entry.method_name} (${base} / ${entry.foreign_symbol}${entry.foreign_amount.toFixed(2)})`;
    }
    return `${entry.method_name} (${base})`;
}
