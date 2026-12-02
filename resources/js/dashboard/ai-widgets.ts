import { apiRequest } from '../lib/http';

export type ForecastPeriod = 'tomorrow' | 'next_week' | 'next_month';

export interface SalesForecastResponse {
    expected_sales: string;
    expected_customers: number;
    peak_hour: string;
}

export async function fetchSalesForecast(
    endpoint: string,
    period: ForecastPeriod,
): Promise<SalesForecastResponse> {
    const url = `${endpoint}?period=${encodeURIComponent(period)}`;
    return apiRequest<SalesForecastResponse>(url, { method: 'GET' });
}

export function bindForecastSelector(endpoint: string): void {
    const select = document.getElementById('ai-forecast-period') as HTMLSelectElement | null;
    const salesEl = document.getElementById('ai-forecast-sales');
    const customersEl = document.getElementById('ai-forecast-customers');
    const peakEl = document.getElementById('ai-forecast-peak');
    if (!select || !salesEl || !customersEl || !peakEl) {
        return;
    }

    select.addEventListener('change', async () => {
        const period = select.value as ForecastPeriod;
        const data = await fetchSalesForecast(endpoint, period);
        salesEl.textContent = data.expected_sales;
        customersEl.textContent = String(data.expected_customers);
        peakEl.textContent = data.peak_hour;
    });
}
