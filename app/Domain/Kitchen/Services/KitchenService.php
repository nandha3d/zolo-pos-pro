<?php

namespace App\Domain\Kitchen\Services;

use App\Domain\Identity\Services\RbacService;
use App\Domain\Orders\Services\PrintJobService;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Handles kitchen/bar station KOT routing, item cooking transitions,
 * waiter readiness notifications, and audited order cancellations.
 */
final class KitchenService
{
    public function __construct(
        private readonly RbacService $rbac,
        private readonly PrintJobService $printJobs,
    ) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getKitchenOrders(int $companyId, int $outletId, ?int $kitchenId = null): array
    {
        $categoryFilter = null;
        if ($kitchenId !== null && $kitchenId > 0) {
            $categoryFilter = DB::table('tbl_kitchen_categories')
                ->where('kitchen_id', $kitchenId)
                ->where('outlet_id', $outletId)
                ->where('del_status', 'Live')
                ->pluck('cat_id')
                ->all();
        }

        $orders = DB::table('tbl_kitchen_sales')
            ->where('company_id', $companyId)
            ->where('outlet_id', $outletId)
            ->where('del_status', 'Live')
            ->where('order_status', '!=', 3)
            ->orderBy('id')
            ->get();

        $result = [];
        foreach ($orders as $order) {
            $itemsQuery = DB::table('tbl_kitchen_sales_details AS d')
                ->join('tbl_food_menus AS m', 'm.id', '=', 'd.food_menu_id')
                ->where('d.sales_id', $order->id)
                ->where('d.del_status', 'Live')
                ->select('d.*', 'm.category_id', 'm.beverage_item', 'm.bar_item');

            if ($categoryFilter !== null) {
                $itemsQuery->whereIn('m.category_id', $categoryFilter === [] ? [-1] : $categoryFilter);
            }

            $items = $itemsQuery->get();
            if ($kitchenId !== null && $items->isEmpty()) {
                continue;
            }

            $result[] = [
                'order' => $order,
                'items' => $items,
            ];
        }

        return $result;
    }

    public function updateItemCookingStatus(int $companyId, int $outletId, int $detailId, string $status): object
    {
        $detail = DB::table('tbl_kitchen_sales_details AS d')
            ->join('tbl_kitchen_sales AS s', 's.id', '=', 'd.sales_id')
            ->where('d.id', $detailId)
            ->where('s.company_id', $companyId)
            ->where('s.outlet_id', $outletId)
            ->where('d.del_status', 'Live')
            ->select('d.*', 's.sale_no', 's.waiter_id', 's.id AS kitchen_sale_id')
            ->first();

        if ($detail === null) {
            throw new RuntimeException('Kitchen order item not found.');
        }

        $updates = ['cooking_status' => $status];
        if ($status === 'In Progress') {
            $updates['cooking_start_time'] = now()->format('Y-m-d H:i:s');
        } elseif ($status === 'Done') {
            $updates['cooking_done_time'] = now()->format('Y-m-d H:i:s');
        }

        DB::table('tbl_kitchen_sales_details')->where('id', $detailId)->update($updates);

        if ($status === 'Done') {
            DB::table('tbl_notifications')->insert([
                'notification' => "Item {$detail->menu_name} for order {$detail->sale_no} is ready.",
                'sale_id' => $detail->kitchen_sale_id,
                'waiter_id' => $detail->waiter_id,
                'push_status' => 1,
                'outlet_id' => $outletId,
            ]);
        }

        return DB::table('tbl_kitchen_sales_details')->where('id', $detailId)->first();
    }

    public function cancelRunningOrder(int $companyId, int $outletId, int $userId, int $kitchenSaleId, string $reason): void
    {
        DB::transaction(function () use ($companyId, $outletId, $userId, $kitchenSaleId, $reason): void {
            $order = DB::table('tbl_kitchen_sales')
                ->where('id', $kitchenSaleId)
                ->where('company_id', $companyId)
                ->where('outlet_id', $outletId)
                ->where('del_status', 'Live')
                ->lockForUpdate()
                ->first();

            if ($order === null) {
                throw new RuntimeException('Running order not found.');
            }

            DB::table('tbl_kitchen_sales')->where('id', $kitchenSaleId)->update([
                'del_status' => 'Deleted',
                'status' => 'Cancelled',
                'revision' => ((int) $order->revision) + 1,
            ]);
            DB::table('tbl_kitchen_sales_details')->where('sales_id', $kitchenSaleId)->update(['del_status' => 'Deleted']);
            DB::table('tbl_orders_table')->where('sale_id', $kitchenSaleId)->update(['del_status' => 'Deleted']);

            $this->printJobs->enqueue($companyId, $outletId, 'kot_cancel', $kitchenSaleId, null, (int) $order->revision + 1, [
                'sale_no' => $order->sale_no,
                'reason' => $reason,
            ], $userId, $reason);

            $this->rbac->recordAudit($userId, 'Order Cancelled', "Cancelled running order {$order->sale_no}: {$reason}", $outletId);
        });
    }
}
