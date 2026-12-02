import { describe, expect, it } from 'vitest';
import { formatMultiCurrencyPayment } from '../../resources/js/sales/multi-currency';

describe('Multi-Currency Sale List Formatting', () => {
    it('formats base and foreign currency amounts cleanly', () => {
        expect(
            formatMultiCurrencyPayment({
                method_name: 'Cash',
                base_amount: 100,
                base_symbol: '$',
                foreign_amount: 92,
                foreign_symbol: '€',
            }),
        ).toBe('Cash ($100.00 / €92.00)');

        expect(
            formatMultiCurrencyPayment({
                method_name: 'Card',
                base_amount: 50,
                base_symbol: '$',
            }),
        ).toBe('Card ($50.00)');
    });
});
