import './app';
import Chart from 'chart.js/auto';
import { apiRequest } from './lib/http';
import { applyZatcaBadgeState, checkZatcaConnection } from './settings/zatca';
import { formatMultiCurrencyPayment } from './sales/multi-currency';
import { DESIGN_TOKENS } from './design-system/tokens.generated';

export {
    Chart,
    applyZatcaBadgeState,
    checkZatcaConnection,
    formatMultiCurrencyPayment,
};

interface DashboardSummaryResponse {
    data?: {
        sales_by_date?: Array<{ sale_date?: string; total?: number | string }>;
    };
}

if (typeof document !== 'undefined') {
    document.addEventListener('DOMContentLoaded', () => {
        const canvas = document.getElementById('dashboard-sales-chart') as HTMLCanvasElement | null;
        if (!canvas) {
            return;
        }
        void apiRequest<DashboardSummaryResponse>('/api/v1/dashboard/summary', { method: 'GET' })
            .then((res) => {
                const rows = res.data?.sales_by_date ?? [];
                new Chart(canvas, {
                    type: 'bar',
                    data: {
                        labels: rows.map((r) => String(r.sale_date ?? '')),
                        datasets: [
                            {
                                label: 'Daily Sales',
                                data: rows.map((r) => Number(r.total ?? 0)),
                                backgroundColor: DESIGN_TOKENS.chart['series-1'],
                            },
                        ],
                    },
                    options: { responsive: true },
                });
            })
            .catch(() => {
                // Keep empty canvas gracefully on network failure
            });
    });
}
