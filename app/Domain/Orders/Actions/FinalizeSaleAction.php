<?php

namespace App\Domain\Orders\Actions;

use App\Domain\Finance\Support\Money;
use App\Domain\Orders\Services\OrderCalculatorService;
use App\Domain\Orders\Services\PrintJobService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Atomically finalizes a sale: locks outlet sequence for unique sale_no,
 * persists sale/items/payments, consumes recipe/combo/modifier ingredients deterministically,
 * updates open register balance, closes linked running order, and records durable print/outbox jobs.
 */
final class FinalizeSaleAction
{
    public function __construct(
        private readonly OrderCalculatorService $calculator,
        private readonly PrintJobService $printJobs,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function execute(int $companyId, int $outletId, int $userId, array $payload): array
    {
        $calc = $this->calculator->calculate($companyId, $outletId, $payload);
        $precision = (int) $calc['precision'];
        $totalPayable = (string) $calc['total_payable'];

        $paymentsInput = $payload['payments'] ?? [];
        if (! is_array($paymentsInput) || $paymentsInput === []) {
            $paymentsInput = [[
                'payment_id' => (int) ($payload['payment_method_id'] ?? 1),
                'payment_name' => (string) ($payload['payment_name'] ?? 'Cash'),
                'amount' => $totalPayable,
            ]];
        }

        $paidSum = Money::normalize('0', $precision);
        foreach ($paymentsInput as $p) {
            $amt = Money::normalize((string) ($p['amount'] ?? '0'), $precision);
            if (Money::compare($amt, '0', $precision) < 0) {
                throw ValidationException::withMessages(['payments' => ['Payment amount cannot be negative.']]);
            }
            $paidSum = Money::add($paidSum, $amt, $precision);
        }

        $givenAmount = isset($payload['given_amount'])
            ? Money::normalize((string) $payload['given_amount'], $precision)
            : $paidSum;
        $changeAmount = Money::compare($givenAmount, $totalPayable, $precision) > 0
            ? Money::sub($givenAmount, $totalPayable, $precision)
            : Money::normalize('0', $precision);
        $dueAmount = Money::compare($totalPayable, $paidSum, $precision) > 0
            ? Money::sub($totalPayable, $paidSum, $precision)
            : Money::normalize('0', $precision);

        return DB::transaction(function () use (
            $companyId,
            $outletId,
            $userId,
            $payload,
            $calc,
            $paymentsInput,
            $paidSum,
            $dueAmount,
            $givenAmount,
            $changeAmount,
            $totalPayable
        ): array {
            // Lock outlet row to serialize invoice number generation cleanly per outlet
            $outlet = DB::table('tbl_outlets')->where('id', $outletId)->where('company_id', $companyId)->lockForUpdate()->first();
            if ($outlet === null) {
                throw new RuntimeException('Outlet does not belong to company.');
            }

            $counterId = (int) ($payload['counter_id'] ?? 1);
            $requireRegister = (bool) ($payload['require_open_register'] ?? false);
            $register = DB::table('tbl_register')
                ->where('company_id', $companyId)
                ->where('outlet_id', $outletId)
                ->where('user_id', $userId)
                ->where('register_status', 1)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if ($requireRegister && $register === null) {
                throw new RuntimeException('No open register found for cashier.');
            }

            $maxSaleNo = (int) (DB::table('tbl_sales')
                ->where('company_id', $companyId)
                ->where('outlet_id', $outletId)
                ->selectRaw('COALESCE(MAX(CAST(sale_no AS UNSIGNED)), 0) AS max_no')
                ->value('max_no') ?? 0);
            $saleNo = str_pad((string) ($maxSaleNo + 1), 6, '0', STR_PAD_LEFT);

            $nowDate = now()->format('Y-m-d');
            $nowTime = now()->format('H:i:s');
            $orderType = (int) ($payload['order_type'] ?? 1);
            $primaryPaymentId = (int) ($paymentsInput[0]['payment_id'] ?? 1);

            $saleId = (int) DB::table('tbl_sales')->insertGetId([
                'customer_id' => (string) ($payload['customer_id'] ?? '1'),
                'sale_no' => $saleNo,
                'total_items' => $calc['total_items'],
                'sub_total' => (float) $calc['sub_total'],
                'paid_amount' => (float) $paidSum,
                'due_amount' => (float) $dueAmount,
                'disc' => (string) $calc['sub_total_discount_value'],
                'disc_actual' => (float) $calc['total_discount_amount'],
                'vat' => (float) $calc['vat'],
                'total_payable' => (float) $totalPayable,
                'payment_method_id' => $primaryPaymentId,
                'close_time' => $nowTime,
                'table_id' => (int) ($payload['table_id'] ?? 0),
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
                'order_status' => 3,
                'order_type' => $orderType,
                'del_status' => 'Live',
                'counter_id' => $counterId,
                'given_amount' => (float) $givenAmount,
                'change_amount' => (float) $changeAmount,
                'sale_vat_objects' => json_encode($calc['sale_vat_objects'], JSON_THROW_ON_ERROR),
                'del_address' => (string) ($payload['del_address'] ?? ''),
                'delivery_partner_id' => (int) ($payload['delivery_partner_id'] ?? 0),
                'rounding_amount_hidden' => (float) $calc['rounding_amount_hidden'],
                'status' => 'Completed',
                'used_loyalty_point' => (int) ($payload['used_loyalty_point'] ?? 0),
                'paid_date_time' => now()->format('Y-m-d H:i:s'),
                'is_invoice' => 1,
                'revision' => 1,
                'client_operation_id' => $payload['client_operation_id'] ?? null,
            ]);

            $consumptionId = (int) DB::table('tbl_sale_consumptions')->insertGetId([
                'sale_id' => $saleId,
                'order_status' => 3,
                'user_id' => $userId,
                'outlet_id' => $outletId,
                'del_status' => 'Live',
            ]);

            foreach ($calc['items'] as $item) {
                $detailId = (int) DB::table('tbl_sales_details')->insertGetId([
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
                    'cooking_status' => 'Done',
                    'previous_id' => 0,
                    'loyalty_point_earn' => $item['loyalty_point_earn'],
                    'sales_id' => $saleId,
                    'order_status' => 3,
                    'user_id' => $userId,
                    'outlet_id' => $outletId,
                    'is_free_item' => $item['is_free_item'],
                    'del_status' => 'Live',
                    'discount_reason' => substr($item['discount_reason'], 0, 250),
                ]);

                // Expand combo children if product_type === 2, else consume direct menu recipe
                if ($item['product_type'] === 2) {
                    $comboChildren = DB::table('tbl_combo_food_menus')
                        ->where('food_menu_id', $item['food_menu_id'])
                        ->where('company_id', $companyId)
                        ->where('del_status', 'Live')
                        ->orderBy('added_food_menu_id')
                        ->get();

                    foreach ($comboChildren as $child) {
                        $this->consumeMenuRecipe(
                            (int) $child->added_food_menu_id,
                            (float) $item['qty'] * (float) $child->quantity,
                            $consumptionId,
                            $saleId,
                            $userId,
                            $outletId
                        );
                    }
                } else {
                    $this->consumeMenuRecipe(
                        $item['food_menu_id'],
                        (float) $item['qty'],
                        $consumptionId,
                        $saleId,
                        $userId,
                        $outletId
                    );
                }

                foreach ($item['modifiers'] as $mod) {
                    DB::table('tbl_sales_details_modifiers')->insert([
                        'modifier_id' => $mod['modifier_id'],
                        'modifier_price' => (float) $mod['price'],
                        'food_menu_id' => $item['food_menu_id'],
                        'sales_id' => $saleId,
                        'order_status' => 3,
                        'sales_details_id' => $detailId,
                        'user_id' => $userId,
                        'outlet_id' => $outletId,
                        'customer_id' => (int) ($payload['customer_id'] ?? 1),
                    ]);

                    $modIngredients = DB::table('tbl_modifier_ingredients')
                        ->where('modifier_id', $mod['modifier_id'])
                        ->where('del_status', 'Live')
                        ->orderBy('ingredient_id')
                        ->get();

                    foreach ($modIngredients as $mi) {
                        DB::table('tbl_sale_consumptions_of_modifiers_of_menus')->insert([
                            'ingredient_id' => $mi->ingredient_id,
                            'consumption' => (float) $mi->consumption * (float) $item['qty'],
                            'sale_consumption_id' => $consumptionId,
                            'sales_id' => $saleId,
                            'order_status' => 3,
                            'food_menu_id' => $item['food_menu_id'],
                            'user_id' => $userId,
                            'outlet_id' => $outletId,
                            'del_status' => 'Live',
                            'cost' => (float) ($mi->cost ?? 0),
                        ]);
                    }
                }
            }

            foreach ($paymentsInput as $pay) {
                DB::table('tbl_sale_payments')->insert([
                    'payment_id' => (int) ($pay['payment_id'] ?? 1),
                    'currency_type' => (int) ($pay['currency_type'] ?? 1),
                    'loyalty_rate' => (float) ($pay['loyalty_rate'] ?? 0),
                    'multi_currency' => $pay['multi_currency'] ?? null,
                    'multi_currency_rate' => isset($pay['multi_currency_rate']) ? (float) $pay['multi_currency_rate'] : null,
                    'amount' => (float) Money::normalize((string) ($pay['amount'] ?? '0'), $calc['precision']),
                    'usage_point' => (float) ($pay['usage_point'] ?? 0),
                    'sale_id' => $saleId,
                    'del_status' => 'Live',
                    'counter_id' => $counterId,
                    'user_id' => $userId,
                    'outlet_id' => $outletId,
                    'payment_name' => (string) ($pay['payment_name'] ?? 'Cash'),
                ]);
            }

            if ($register !== null) {
                $newPaid = Money::add((string) $register->sale_paid_amount, $paidSum, 2);
                DB::table('tbl_register')->where('id', $register->id)->update([
                    'sale_paid_amount' => (float) $newPaid,
                    'revision' => ((int) $register->revision) + 1,
                ]);
            }

            if (isset($payload['kitchen_sale_id']) && (int) $payload['kitchen_sale_id'] > 0) {
                $ksId = (int) $payload['kitchen_sale_id'];
                DB::table('tbl_kitchen_sales')
                    ->where('id', $ksId)
                    ->where('company_id', $companyId)
                    ->update(['order_status' => 3, 'status' => 'Closed', 'del_status' => 'Deleted']);
                DB::table('tbl_orders_table')
                    ->where('sale_id', $ksId)
                    ->where('outlet_id', $outletId)
                    ->update(['del_status' => 'Deleted']);
            }

            $invoicePayload = $this->printJobs->buildInvoicePayload($companyId, $saleId);
            $printJobId = $this->printJobs->enqueue($companyId, $outletId, 'invoice', $saleId, null, 1, $invoicePayload, $userId);

            DB::table('zolo_outbox_events')->insert([
                'company_id' => $companyId,
                'outlet_id' => $outletId,
                'aggregate_type' => 'sale',
                'aggregate_id' => $saleId,
                'event_type' => 'sale.finalized',
                'payload' => json_encode(['sale_no' => $saleNo, 'total_payable' => $totalPayable, 'print_job_id' => $printJobId], JSON_THROW_ON_ERROR),
                'status' => 'pending',
                'attempts' => 0,
                'available_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return [
                'sale_id' => $saleId,
                'sale_no' => $saleNo,
                'paid_amount' => $paidSum,
                'due_amount' => $dueAmount,
                'change_amount' => $changeAmount,
                'print_job_id' => $printJobId,
                'calculation' => $calc,
            ];
        });
    }

    private function consumeMenuRecipe(
        int $foodMenuId,
        float $qtyMultiplier,
        int $consumptionId,
        int $saleId,
        int $userId,
        int $outletId
    ): void {
        $ingredients = DB::table('tbl_food_menus_ingredients')
            ->where('food_menu_id', $foodMenuId)
            ->where('del_status', 'Live')
            ->orderBy('ingredient_id')
            ->get();

        foreach ($ingredients as $ing) {
            DB::table('tbl_sale_consumptions_of_menus')->insert([
                'ingredient_id' => $ing->ingredient_id,
                'consumption' => (float) $ing->consumption * $qtyMultiplier,
                'sale_consumption_id' => $consumptionId,
                'sales_id' => $saleId,
                'order_status' => 3,
                'food_menu_id' => $foodMenuId,
                'user_id' => $userId,
                'outlet_id' => $outletId,
                'del_status' => 'Live',
                'cost' => (float) ($ing->cost ?? 0),
                'status' => 1,
            ]);
        }
    }
}
