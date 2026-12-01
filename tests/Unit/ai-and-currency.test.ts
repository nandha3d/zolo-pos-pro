import { describe, expect, it, vi } from 'vitest';
import { fetchSalesForecast } from '../../resources/js/dashboard/ai-widgets';
import { formatMultiCurrencyPayment } from '../../resources/js/sales/multi-currency';
import * as httpModule from '../../resources/js/lib/http';

describe('AI Forecast & Multi-Currency Sale List Formatting', () => {
    it('fetches AI sales forecast for tomorrow, next_week, and next_month', async () => {
        const spy = vi.spyOn(httpModule, 'apiRequest').mockResolvedValueOnce({
            expected_sales: '$3,250',
            expected_customers: 128,
            peak_hour: '7 PM - 9 PM',
        });

        const res = await fetchSalesForecast('/api/dashboard/forecast', 'next_week');
        expect(spy).toHaveBeenCalledWith('/api/dashboard/forecast?period=next_week', { method: 'GET' });
        expect(res.expected_sales).toBe('$3,250');
        expect(res.expected_customers).toBe(128);
        expect(res.peak_hour).toBe('7 PM - 9 PM');
    });

    it('formats multi-currency payment method column cleanly', () => {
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
