<?php

namespace App\Http\Controllers\Reports;

use App\Domain\Identity\Services\RbacService;
use App\Domain\Identity\Services\TenantContext;
use App\Domain\Reports\Services\ReportService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class DashboardController extends Controller
{
    public function __construct(
        private readonly ReportService $reports,
        private readonly TenantContext $context,
        private readonly RbacService $rbac,
    ) {}

    public function summary(Request $request): JsonResponse
    {
        $user = $request->user();
        $companyId = (int) $this->context->companyId();
        $outletId = (int) $this->context->outletId();

        if (! $this->rbac->canAccessOutlet($user, $outletId)) {
            return response()->json(['message' => 'Outlet access denied.'], 403);
        }

        $today = now()->format('Y-m-d');
        $monthStart = now()->startOfMonth()->format('Y-m-d');

        $daily = $this->reports->generate('daily-summary', $companyId, $outletId, ['date' => $today]);
        $byDate = $this->reports->generate('sales-by-date', $companyId, $outletId, [
            'start_date' => $monthStart,
            'end_date' => $today,
        ]);
        $alerts = $this->reports->generate('inventory-alert', $companyId, $outletId);
        $topMenus = $this->reports->generate('food-menu-sales', $companyId, $outletId, [
            'start_date' => $monthStart,
            'end_date' => $today,
        ]);

        return response()->json([
            'data' => [
                'date' => $today,
                'daily_summary' => $daily['summary'],
                'sales_by_date' => $byDate['rows'],
                'low_stock_alert_count' => $alerts['summary']['count'] ?? 0,
                'top_menus' => array_slice($topMenus['rows'], 0, 10),
            ],
        ]);
    }
}
