<?php

namespace App\Domain\Orders\Actions;

use App\Domain\Orders\Services\OrderCalculatorService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Persists or updates a running kitchen order transactionally with optimistic revision checking
 * and emits a durable outbox KOT routing event.
 */
final class SaveRunningOrderAction
{
    public function __construct(
        private readonly OrderCalculatorService $calculator,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function execute(int $companyId, int $outletId, int $userId, array $payload): array
    {
        $calc = $this->calculator->calculate($companyId, $outletId, $payload);

        return DB::transaction(function () use ($companyId, $outletId, $userId, $payload, $calc): array {
            $kitchenSaleId = isset($payload['kitchen_sale_id']) ? (int) $payload['kitchen_sale_id'] : null;
            $tableId = isset($payload['table_id']) ? (int) $payload['table_id'] : 0;
            $orderType = (int) ($payload['order_type'] ?? 1);
            $nowDate = now()->format('Y-m-d');
            $nowTime = now()->format('H:i:s');

            if ($kitchenSaleId !== null && $kitchenSaleId > 0) {
                $existing = DB::table('tbl_kitchen_sales')
                    ->where('id', $kitchenSaleId)
                    ->where('company_id', $companyId)
                    ->where('outlet_id', $outletId)
                    ->where('del_status', 'Live')
                    ->lockForUpdate()
                    ->first();

                if ($existing === null) {
                    throw new ConflictHttpException('Running order not found.');
                }

                $expectedRevision = isset($payload['expected_revision']) ? (int) $payload['expected_revision'] : null;
                if ($expectedRevision !== null && (int) $existing->revision !== $expectedRevision) {
                    throw new ConflictHttpException('Running order revision conflict: stale state.');
                }

                $newRevision = ((int) $existing->revision) + 1;
                DB::table('tbl_kitchen_sales')->where('id', $kitchenSaleId)->update([
                    'customer_id' => (string) ($payload['customer_id'] ?? $existing->customer_id),
                    'total_items' => $calc['total_items'],
                    'sub_total' => (float) $calc['sub_total'],
                    'vat' => (float) $calc['vat'],
                    'total_payable' => (float) $calc['total_payable'],
                    'table_id' => $tableId > 0 ? $tableId : $existing->table_id,
                    'total_item_discount_amount' => (float) $calc['total_item_discount_amount'],
                    'sub_total_with_discount' => (float) $calc['sub_total_with_discount'],
                    'sub_total_discount_amount' => (float) $calc['sub_total_discount_amount'],
                    'total_discount_amount' => (float) $calc['total_discount_amount'],
                    'delivery_charge_actual_charge' => (float) $calc['delivery_charge_actual_charge'],
                    'tips_amount_actual_charge' => (float) $calc['tips_amount_actual_charge'],
                    'sub_total_discount_value' => (string) $calc['sub_total_discount_value'],
                    'sub_total_discount_type' => (string) $calc['sub_total_discount_type'],
                    'sale_vat_objects' => json_encode($calc['sale_vat_objects'], JSON_THROW_ON_ERROR),
                    'modified' => 'Yes',
                    'revision' => $newRevision,
                    'waiter_id' => (int) ($payload['waiter_id'] ?? $existing->waiter_id),
                ]);

                DB::table('tbl_kitchen_sales_details')->where('sales_id', $kitchenSaleId)->update(['del_status' => 'Deleted']);
                $saleNo = (string) $existing->sale_no;
            } else {
                $outletLock = DB::table('tbl_outlets')->where('id', $outletId)->where('company_id', $companyId)->lockForUpdate()->first();
                if ($outletLock === null) {
                    throw new ConflictHttpException('Outlet not found for company.');
                }

                $maxId = (int) (DB::table('tbl_kitchen_sales')->where('outlet_id', $outletId)->max('id') ?? 0);
                $saleNo = 'KOT-'.str_pad((string) ($maxId + 1), 6, '0', STR_PAD_LEFT);
                $newRevision = 1;

                $kitchenSaleId = (int) DB::table('tbl_kitchen_sales')->insertGetId([
                    'customer_id' => (string) ($payload['customer_id'] ?? '1'),
                    'sale_no' => $saleNo,
                    'total_items' => $calc['total_items'],
                    'sub_total' => (float) $calc['sub_total'],
                    'paid_amount' => 0.0,
                    'due_amount' => (float) $calc['total_payable'],
                    'disc' => (string) $calc['sub_total_discount_value'],
                    'disc_actual' => (float) $calc['total_discount_amount'],
                    'vat' => (float) $calc['vat'],
                    'total_payable' => (float) $calc['total_payable'],
                    'payment_method_id' => (int) ($payload['payment_method_id'] ?? 1),
                    'close_time' => $nowTime,
                    'table_id' => $tableId,
                    'total_item_discount_amount' => (float) $calc['total_item_discount_amount'],
                    'sub_total_with_discount' => (float) $calc['sub_total_with_discount'],
                    'sub_total_discount_amount' => (float) $calc['sub_total_discount_amount'],
                    'total_discount_amount' => (float) $calc['total_discount_amount'],
                    'charge_type' => (string) ($payload['charge_type'] ?? 'service'),
                    'delivery_charge' => (string) ($payload['delivery_charge'] ?? '0'),
                    'tips_amount' => (string) ($payload['tips_amount'] ?? '0'),
                    'tips_amount_actual_charge' => (float) $calc['tips_amount_actual_charge'],
                    'delivery_charge_actual_charge' => (float) $calc['delivery_charge_actual_charge'],
                    'sub_total_discount_value' => (string) $calc['sub_total_discount_value'],
                    'sub_total_discount_type' => (string) $calc['sub_total_discount_type'],
                    'sale_date' => $nowDate,
                    'order_time' => $nowTime,
                    'modified' => 'No',
                    'user_id' => $userId,
                    'waiter_id' => (int) ($payload['waiter_id'] ?? $userId),
                    'outlet_id' => $outletId,
                    'company_id' => $companyId,
                    'order_status' => 1,
                    'order_type' => $orderType,
                    'del_status' => 'Live',
                    'counter_id' => (int) ($payload['counter_id'] ?? 1),
                    'sale_vat_objects' => json_encode($calc['sale_vat_objects'], JSON_THROW_ON_ERROR),
                    'random_code' => (string) ($payload['random_code'] ?? Str::random(12)),
                    'is_self_order' => (string) ($payload['is_self_order'] ?? 'No'),
                    'is_online_order' => (string) ($payload['is_online_order'] ?? 'No'),
                    'self_order_status' => (string) ($payload['self_order_status'] ?? 'Pending'),
                    'status' => 'New',
                    'revision' => 1,
                    'client_operation_id' => $payload['client_operation_id'] ?? null,
                ]);

                if ($tableId > 0) {
                    DB::table('tbl_orders_table')->insert([
                        'persons' => max(1, (int) ($payload['persons'] ?? 1)),
                        'booking_time' => now()->format('Y-m-d H:i:s'),
                        'sale_id' => $kitchenSaleId,
                        'sale_no' => substr($saleNo, 0, 20),
                        'outlet_id' => $outletId,
                        'table_id' => $tableId,
                        'del_status' => 'Live',
                    ]);
                }
            }

            $detailIds = [];
            foreach ($calc['items'] as $item) {
                $detailId = (int) DB::table('tbl_kitchen_sales_details')->insertGetId([
                    'food_menu_id' => $item['food_menu_id'],
                    'menu_name' => $item['menu_name'],
                    'qty' => $item['qty'],
                    'tmp_qty' => $item['qty'],
                    'menu_price_without_discount' => (float) $item['menu_price_without_discount'],
                    'menu_price_with_discount' => (float) $item['menu_price_with_discount'],
                    'menu_unit_price' => (float) $item['menu_unit_price'],
                    'menu_vat_percentage' => (float) $item['menu_vat_percentage'],
                    'menu_taxes' => json_encode($item['menu_taxes'], JSON_THROW_ON_ERROR),
                    'menu_discount_value' => $item['menu_discount_value'],
                    'discount_type' => $item['discount_type'],
                    'menu_note' => substr($item['menu_note'], 0, 150),
                    'discount_amount' => (float) $item['discount_amount'],
                    'cooking_status' => 'New',
                    'previous_id' => 0,
                    'loyalty_point_earn' => $item['loyalty_point_earn'],
                    'sales_id' => $kitchenSaleId,
                    'order_status' => 1,
                    'user_id' => $userId,
                    'outlet_id' => $outletId,
                    'is_free_item' => $item['is_free_item'],
                    'is_print' => 1,
                    'del_status' => 'Live',
                    'discount_reason' => substr($item['discount_reason'], 0, 250),
                ]);
                $detailIds[] = $detailId;

                foreach ($item['modifiers'] as $mod) {
                    DB::table('tbl_kitchen_sales_details_modifiers')->insert([
                        'modifier_id' => $mod['modifier_id'],
                        'modifier_price' => (float) $mod['price'],
                        'food_menu_id' => $item['food_menu_id'],
                        'sales_id' => $kitchenSaleId,
                        'order_status' => 1,
                        'sales_details_id' => $detailId,
                        'user_id' => $userId,
                        'outlet_id' => $outletId,
                        'customer_id' => (int) ($payload['customer_id'] ?? 1),
                        'del_status' => 'Live',
                    ]);
                }
            }

            DB::table('zolo_outbox_events')->insert([
                'company_id' => $companyId,
                'outlet_id' => $outletId,
                'aggregate_type' => 'kitchen_sale',
                'aggregate_id' => $kitchenSaleId,
                'event_type' => 'kitchen.order_saved',
                'payload' => json_encode(['sale_no' => $saleNo, 'revision' => $newRevision, 'detail_count' => count($detailIds)], JSON_THROW_ON_ERROR),
                'status' => 'pending',
                'attempts' => 0,
                'available_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return [
                'kitchen_sale_id' => $kitchenSaleId,
                'sale_no' => $saleNo,
                'revision' => $newRevision,
                'calculation' => $calc,
            ];
        });
    }
}
