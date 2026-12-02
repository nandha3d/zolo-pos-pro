<?php

namespace App\Domain\Orders\Services;

use App\Domain\Identity\Services\RbacService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use stdClass;

/**
 * Manages POS holds, table moves/merges/splits, and restaurant reservations.
 */
final class TableAndHoldService
{
    public function __construct(
        private readonly RbacService $rbac,
        private readonly OrderCalculatorService $calculator,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createHold(int $companyId, int $outletId, int $userId, array $payload): array
    {
        $calc = $this->calculator->calculate($companyId, $outletId, $payload);

        return DB::transaction(function () use ($companyId, $outletId, $userId, $payload, $calc): array {
            $maxHold = (int) (DB::table('tbl_holds')->where('outlet_id', $outletId)->max('id') ?? 0);
            $holdNo = 'H-'.str_pad((string) ($maxHold + 1), 6, '0', STR_PAD_LEFT);
            $nowDate = now()->format('Y-m-d');
            $nowTime = now()->format('H:i:s');

            $holdId = (int) DB::table('tbl_holds')->insertGetId([
                'customer_id' => (string) ($payload['customer_id'] ?? '1'),
                'sale_no' => $holdNo,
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
                'table_id' => (int) ($payload['table_id'] ?? 0),
                'total_item_discount_amount' => (float) $calc['total_item_discount_amount'],
                'sub_total_with_discount' => (float) $calc['sub_total_with_discount'],
                'sub_total_discount_amount' => (float) $calc['sub_total_discount_amount'],
                'total_discount_amount' => (float) $calc['total_discount_amount'],
                'sub_total_discount_value' => (string) $calc['sub_total_discount_value'],
                'sub_total_discount_type' => (string) $calc['sub_total_discount_type'],
                'sale_date' => $nowDate,
                'sale_time' => now()->format('Y-m-d h:i A'),
                'order_time' => $nowTime,
                'modified' => 'No',
                'user_id' => $userId,
                'waiter_id' => (int) ($payload['waiter_id'] ?? $userId),
                'outlet_id' => $outletId,
                'company_id' => $companyId,
                'order_status' => 1,
                'order_type' => (int) ($payload['order_type'] ?? 1),
                'del_status' => 'Live',
                'counter_id' => (int) ($payload['counter_id'] ?? 1),
                'sale_vat_objects' => json_encode($calc['sale_vat_objects'], JSON_THROW_ON_ERROR),
            ]);

            foreach ($calc['items'] as $item) {
                DB::table('tbl_holds_details')->insert([
                    'food_menu_id' => $item['food_menu_id'],
                    'menu_name' => substr($item['menu_name'], 0, 50),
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
                    'previous_id' => 0,
                    'sales_id' => $holdId,
                    'order_status' => 1,
                    'user_id' => $userId,
                    'outlet_id' => $outletId,
                    'del_status' => 'Live',
                ]);
            }

            return ['hold_id' => $holdId, 'sale_no' => $holdNo, 'total_payable' => $calc['total_payable']];
        });
    }

    public function moveTable(int $companyId, int $outletId, int $kitchenSaleId, int $targetTableId): void
    {
        DB::transaction(function () use ($companyId, $outletId, $kitchenSaleId, $targetTableId): void {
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

            $table = DB::table('tbl_tables')
                ->where('id', $targetTableId)
                ->where('company_id', $companyId)
                ->where('outlet_id', $outletId)
                ->where('del_status', 'Live')
                ->first();

            if ($table === null) {
                throw new RuntimeException('Target table not found in outlet.');
            }

            DB::table('tbl_kitchen_sales')->where('id', $kitchenSaleId)->update([
                'table_id' => $targetTableId,
                'revision' => ((int) $order->revision) + 1,
            ]);

            DB::table('tbl_orders_table')
                ->where('sale_id', $kitchenSaleId)
                ->where('outlet_id', $outletId)
                ->where('del_status', 'Live')
                ->update(['table_id' => $targetTableId]);
        });
    }

    public function mergeOrders(int $companyId, int $outletId, int $userId, int $targetOrderId, array $sourceOrderIds): object
    {
        return DB::transaction(function () use ($companyId, $outletId, $userId, $targetOrderId, $sourceOrderIds): object {
            $target = DB::table('tbl_kitchen_sales')
                ->where('id', $targetOrderId)
                ->where('company_id', $companyId)
                ->where('outlet_id', $outletId)
                ->where('del_status', 'Live')
                ->lockForUpdate()
                ->first();

            if ($target === null) {
                throw new RuntimeException('Target running order not found.');
            }

            foreach ($sourceOrderIds as $srcId) {
                $srcId = (int) $srcId;
                if ($srcId === $targetOrderId) {
                    continue;
                }

                $source = DB::table('tbl_kitchen_sales')
                    ->where('id', $srcId)
                    ->where('company_id', $companyId)
                    ->where('outlet_id', $outletId)
                    ->where('del_status', 'Live')
                    ->lockForUpdate()
                    ->first();

                if ($source === null) {
                    continue;
                }

                DB::table('tbl_kitchen_sales_details')
                    ->where('sales_id', $srcId)
                    ->where('del_status', 'Live')
                    ->update(['sales_id' => $targetOrderId, 'is_merge' => 1]);

                DB::table('tbl_kitchen_sales')->where('id', $srcId)->update([
                    'del_status' => 'Deleted',
                    'is_merge' => 1,
                    'status' => 'Merged',
                ]);
                DB::table('tbl_orders_table')->where('sale_id', $srcId)->update(['del_status' => 'Deleted']);
            }

            $totals = DB::table('tbl_kitchen_sales_details')
                ->where('sales_id', $targetOrderId)
                ->where('del_status', 'Live')
                ->selectRaw('COALESCE(SUM(qty), 0) AS items_count, COALESCE(SUM(menu_price_without_discount), 0) AS sub_total, COALESCE(SUM(menu_price_with_discount), 0) AS net_total')
                ->first();

            DB::table('tbl_kitchen_sales')->where('id', $targetOrderId)->update([
                'total_items' => (int) ($totals->items_count ?? 0),
                'sub_total' => (float) ($totals->sub_total ?? 0),
                'sub_total_with_discount' => (float) ($totals->net_total ?? 0),
                'total_payable' => (float) ($totals->net_total ?? 0),
                'is_merge' => 1,
                'revision' => ((int) $target->revision) + 1,
            ]);

            $this->rbac->recordAudit($userId, 'Orders Merged', "Merged orders into {$target->sale_no}", $outletId);

            return DB::table('tbl_kitchen_sales')->where('id', $targetOrderId)->first();
        });
    }

    public function splitOrder(int $companyId, int $outletId, int $userId, int $sourceOrderId, array $detailIds): int
    {
        return DB::transaction(function () use ($companyId, $outletId, $userId, $sourceOrderId, $detailIds): int {
            $source = DB::table('tbl_kitchen_sales')
                ->where('id', $sourceOrderId)
                ->where('company_id', $companyId)
                ->where('outlet_id', $outletId)
                ->where('del_status', 'Live')
                ->lockForUpdate()
                ->first();

            if ($source === null) {
                throw new RuntimeException('Source order not found.');
            }

            $maxId = (int) (DB::table('tbl_kitchen_sales')->where('outlet_id', $outletId)->max('id') ?? 0);
            $newSaleNo = 'KOT-'.str_pad((string) ($maxId + 1), 6, '0', STR_PAD_LEFT);

            $newOrderId = (int) DB::table('tbl_kitchen_sales')->insertGetId([
                'customer_id' => $source->customer_id,
                'sale_no' => $newSaleNo,
                'total_items' => 0,
                'sub_total' => 0,
                'paid_amount' => 0,
                'due_amount' => 0,
                'disc' => '0',
                'disc_actual' => 0,
                'vat' => 0,
                'total_payable' => 0,
                'payment_method_id' => $source->payment_method_id,
                'close_time' => $source->close_time,
                'table_id' => $source->table_id,
                'total_item_discount_amount' => 0,
                'sub_total_with_discount' => 0,
                'sub_total_discount_amount' => 0,
                'total_discount_amount' => 0,
                'sub_total_discount_value' => '0',
                'sub_total_discount_type' => 'fixed',
                'sale_date' => $source->sale_date,
                'order_time' => $source->order_time,
                'modified' => 'No',
                'user_id' => $userId,
                'waiter_id' => $source->waiter_id,
                'outlet_id' => $outletId,
                'company_id' => $companyId,
                'order_status' => $source->order_status,
                'order_type' => $source->order_type,
                'del_status' => 'Live',
                'counter_id' => $source->counter_id,
                'split_sale_id' => $sourceOrderId,
                'status' => 'New',
                'revision' => 1,
            ]);

            DB::table('tbl_kitchen_sales_details')
                ->where('sales_id', $sourceOrderId)
                ->whereIn('id', array_map('intval', $detailIds))
                ->where('del_status', 'Live')
                ->update(['sales_id' => $newOrderId]);

            foreach ([$sourceOrderId, $newOrderId] as $oid) {
                $agg = DB::table('tbl_kitchen_sales_details')
                    ->where('sales_id', $oid)
                    ->where('del_status', 'Live')
                    ->selectRaw('COALESCE(SUM(qty), 0) AS qty_sum, COALESCE(SUM(menu_price_without_discount), 0) AS sub_sum, COALESCE(SUM(menu_price_with_discount), 0) AS net_sum')
                    ->first();
                DB::table('tbl_kitchen_sales')->where('id', $oid)->update([
                    'total_items' => (int) ($agg->qty_sum ?? 0),
                    'sub_total' => (float) ($agg->sub_sum ?? 0),
                    'sub_total_with_discount' => (float) ($agg->net_sum ?? 0),
                    'total_payable' => (float) ($agg->net_sum ?? 0),
                ]);
            }

            $this->rbac->recordAudit($userId, 'Order Split', "Split order {$source->sale_no} into {$newSaleNo}", $outletId);

            return $newOrderId;
        });
    }

    /**
     * @return Collection<int, stdClass>
     */
    public function listReservations(int $companyId, int $outletId): Collection
    {
        return DB::table('tbl_reservations')
            ->where('company_id', $companyId)
            ->where('outlet_id', $outletId)
            ->where('del_status', 'Live')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @return Collection<int, stdClass>
     */
    public function getPublicOrderStatus(int $companyId, int $outletId): Collection
    {
        return DB::table('tbl_kitchen_sales')
            ->where('company_id', $companyId)
            ->where('outlet_id', $outletId)
            ->where('del_status', 'Live')
            ->orderByDesc('id')
            ->limit(30)
            ->get(['sale_no', 'token_number', 'status', 'order_status', 'order_type']);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function createPublicReservation(int $companyId, int $outletId, array $validated): ?int
    {
        $outletValid = DB::table('tbl_outlets')
            ->where('id', $outletId)
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->where('active_status', 'active')
            ->exists();

        if (! $outletValid) {
            return null;
        }

        return (int) DB::table('tbl_reservations')->insertGetId([
            'company_id' => $companyId,
            'outlet_id' => $outletId,
            'name' => $validated['name'],
            'phone' => $validated['phone'],
            'email' => $validated['email'] ?? null,
            'number_of_guest' => (int) $validated['number_of_guest'],
            'reservation_date' => $validated['reservation_date'],
            'reservation_time' => $validated['reservation_time'],
            'notes' => $validated['notes'] ?? null,
            'status' => 'Pending',
            'del_status' => 'Live',
        ]);
    }
}
