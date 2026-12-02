<?php

namespace App\Domain\Reports;

use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use App\Domain\Identity\Services\RbacService;
use Illuminate\Support\Facades\DB;

final class ReportRegistry
{
    public const array REPORTS = [
        'daily-summary' => ['Daily Summary', 161, 'date'],
        'z-report' => ['Z Report', 314, 'range'],
        'register' => ['Register', 159, 'range'],
        'today' => ['Today', 161, 'none'],
        'inventory' => ['Inventory', 171, 'none'],
        'inventory-alert' => ['Inventory Alerts', 173, 'none'],
        'inventory-food-menu' => ['Food Menu Availability', 346, 'none'],
        'sales-by-month' => ['Sales by Month', 165, 'range'],
        'sales-by-date' => ['Sales by Date', 165, 'range'],
        'detailed-sale' => ['Detailed Sales', 167, 'range'],
        'food-menu-sales' => ['Food Menu Sales', 163, 'range'],
        'food-menu-sales-by-category' => ['Food Menu Sales by Category', 197, 'range'],
        'food-menu-sale-details-by-category' => ['Food Menu Sale Details by Category', 197, 'range'],
        'product-analysis' => ['Product Analysis', 332, 'range'],
        'vat' => ['VAT', 195, 'range'],
        'tips' => ['Tips', 199, 'range'],
        'profit-loss' => ['Profit and Loss', 175, 'range'],
        'consumption' => ['Consumption', 169, 'range'],
        'service-delivery-charge' => ['Service and Delivery Charges', 370, 'range'],
        'purchase-by-month' => ['Purchases by Month', 189, 'range'],
        'purchase-by-date' => ['Purchases by Date', 189, 'range'],
        'purchase-by-ingredient' => ['Purchases by Ingredient', 189, 'range'],
        'detailed-purchase' => ['Detailed Purchases', 189, 'range'],
        'waste' => ['Waste', 193, 'range'],
        'expense' => ['Expenses', 191, 'range'],
        'kitchen-performance' => ['Kitchen Performance', 362, 'range'],
        'supplier-ledger' => ['Supplier Ledger', 181, 'supplier'],
        'supplier-due' => ['Supplier Dues', 183, 'none'],
        'customer-ledger' => ['Customer Ledger', 187, 'customer'],
        'customer-due' => ['Customer Dues', 185, 'none'],
        'loyalty-available' => ['Available Loyalty Points', 205, 'none'],
        'loyalty-usage' => ['Loyalty Point Usage', 203, 'range'],
        'attendance' => ['Attendance', 179, 'range'],
        'audit-log' => ['Audit Log', 201, 'range'],
        'transfer' => ['Transfers', 307, 'range'],
        'production' => ['Production', 337, 'range'],
    ];

    public function __construct(
        private readonly TenantResourcePolicy $policy,
        private readonly RbacService $rbac,
    ) {}

    public function allows(ZoloUser $actor, string $key): bool
    {
        $definition = self::REPORTS[$key] ?? null;

        return $definition !== null
            && $this->policy->accessModule($actor, $definition[1], 'view')
            && (! in_array($key, ['attendance', 'loyalty-available'], true)
                || $this->policy->accessModule($actor, 'report.company_wide', 'company_wide'));
    }

    public function visible(ZoloUser $actor): array
    {
        $permissions = DB::table('tenant_permissions')->whereIn('id', $this->rbac->userPermissionIds($actor));
        $modules = (clone $permissions)->where('action_name', 'view')->pluck('legacy_parent_id')
            ->map(static fn ($id): int => (int) $id)->all();
        $companyWide = $permissions->where('permission_key', 'report.company_wide')->exists();

        return array_filter(self::REPORTS, static fn (array $definition, string $key): bool => in_array($definition[1], $modules, true)
            && ($companyWide || ! in_array($key, ['attendance', 'loyalty-available'], true)), ARRAY_FILTER_USE_BOTH);
    }
}
