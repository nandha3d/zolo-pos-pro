<?php

namespace App\Domain\Orders\Actions;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Returns POS catalog, modifiers, combos, tables, counters, and payment methods
 * using tenant/outlet-scoped cache with explicit version invalidation.
 */
final class GetPosCatalogAction
{
    /**
     * @return array<string, mixed>
     */
    public function execute(int $companyId, int $outletId): array
    {
        $version = (int) Cache::get($this->versionKey($companyId, $outletId), 1);
        $cacheKey = "zolo:pos_catalog:{$companyId}:{$outletId}:arrays:v{$version}";

        /** @var array<string, mixed> */
        return Cache::remember($cacheKey, 300, function () use ($companyId, $outletId): array {
            $categories = DB::table('tbl_food_menu_categories')
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->orderBy('order_by')
                ->get();

            $menus = DB::table('tbl_food_menus')
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->orderBy('id')
                ->get();

            $combos = DB::table('tbl_combo_food_menus')
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->get()
                ->groupBy('food_menu_id');

            $modifiers = DB::table('tbl_modifiers')
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->get();

            $areas = DB::table('tbl_areas')
                ->where('company_id', $companyId)
                ->where('outlet_id', $outletId)
                ->where('del_status', 'Live')
                ->get();

            $tables = DB::table('tbl_tables')
                ->where('company_id', $companyId)
                ->where('outlet_id', $outletId)
                ->where('del_status', 'Live')
                ->get();

            $paymentMethods = DB::table('tbl_payment_methods')
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->orderBy('order_by')
                ->get();

            $customers = DB::table('tbl_customers')
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->orderBy('id')
                ->limit(250)
                ->get(['id', 'name', 'phone', 'email', 'address', 'default_discount', 'same_or_diff_state']);

            return [
                'categories' => $categories->map(static fn (object $row): array => (array) $row)->values()->all(),
                'food_menus' => $menus->map(static fn (object $row): array => (array) $row)->values()->all(),
                'combos' => $combos->map(static fn ($group): array => $group->map(static fn (object $row): array => (array) $row)->values()->all())->all(),
                'modifiers' => $modifiers->map(static fn (object $row): array => (array) $row)->values()->all(),
                'areas' => $areas->map(static fn (object $row): array => (array) $row)->values()->all(),
                'tables' => $tables->map(static fn (object $row): array => (array) $row)->values()->all(),
                'payment_methods' => $paymentMethods->map(static fn (object $row): array => (array) $row)->values()->all(),
                'customers' => $customers->map(static fn (object $row): array => (array) $row)->values()->all(),
            ];
        });
    }

    public function invalidate(int $companyId, int $outletId): void
    {
        $key = $this->versionKey($companyId, $outletId);
        $current = (int) Cache::get($key, 1);
        Cache::put($key, $current + 1, 86400);
    }

    private function versionKey(int $companyId, int $outletId): string
    {
        return "zolo:pos_catalog_ver:{$companyId}:{$outletId}";
    }
}
