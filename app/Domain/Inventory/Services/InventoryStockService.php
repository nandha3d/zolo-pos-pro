<?php

namespace App\Domain\Inventory\Services;

use App\Domain\Finance\Support\Money;
use App\Domain\Identity\Services\RbacService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Reproduces exact legacy Zolo POS v7.8 outlet-level ingredient stock balances
 * under strict MySQL 8.4 ONLY_FULL_GROUP_BY, preserving negative stock values
 * and atomic procurement/production/transfer/waste/adjustment mutations.
 */
final class InventoryStockService
{
    public function __construct(private readonly RbacService $audit) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getStockReport(int $companyId, int $outletId, ?int $ingredientId = null): array
    {
        $this->assertOutletBelongsToCompany($companyId, $outletId);

        $ingredientsQuery = DB::table('tbl_ingredients AS i')
            ->leftJoin('tbl_ingredient_categories AS c', function ($join) use ($companyId): void {
                $join->on('c.id', '=', 'i.category_id')
                    ->where('c.company_id', '=', $companyId);
            })
            ->leftJoin('tbl_units AS u_cons', function ($join) use ($companyId): void {
                $join->on('u_cons.id', '=', 'i.unit_id')
                    ->where('u_cons.company_id', '=', $companyId);
            })
            ->leftJoin('tbl_units AS u_pur', function ($join) use ($companyId): void {
                $join->on('u_pur.id', '=', 'i.purchase_unit_id')
                    ->where('u_pur.company_id', '=', $companyId);
            })
            ->where('i.company_id', $companyId)
            ->where('i.del_status', 'Live')
            ->select(
                'i.id',
                'i.code',
                'i.name',
                'i.purchase_price',
                'i.alert_quantity',
                'i.conversion_rate',
                'c.category_name',
                'u_cons.unit_name AS consumption_unit',
                'u_pur.unit_name AS purchase_unit'
            )
            ->orderBy('i.id');

        if ($ingredientId !== null) {
            $ingredientsQuery->where('i.id', $ingredientId);
        }

        $ingredients = $ingredientsQuery->get();
        if ($ingredients->isEmpty()) {
            return [];
        }

        $purchases = $this->sumByIngredient('tbl_purchase_ingredients', 'quantity_amount', ['outlet_id' => $outletId, 'del_status' => 'Live']);
        $saleConsumptions = $this->sumByIngredient('tbl_sale_consumptions_of_menus', 'consumption', ['outlet_id' => $outletId, 'del_status' => 'Live']);
        $modifierConsumptions = $this->sumByIngredient('tbl_sale_consumptions_of_modifiers_of_menus', 'consumption', ['outlet_id' => $outletId, 'del_status' => 'Live']);
        $wastes = $this->sumByIngredient('tbl_waste_ingredients', 'waste_amount', ['outlet_id' => $outletId, 'del_status' => 'Live']);
        $adjPlus = $this->sumByIngredient('tbl_inventory_adjustment_ingredients', 'consumption_amount', ['outlet_id' => $outletId, 'del_status' => 'Live', 'consumption_status' => 'Plus']);
        $adjMinus = $this->sumByIngredient('tbl_inventory_adjustment_ingredients', 'consumption_amount', ['outlet_id' => $outletId, 'del_status' => 'Live', 'consumption_status' => 'Minus']);
        $productions = $this->sumByIngredient('tbl_production_ingredients', 'quantity_amount', ['outlet_id' => $outletId, 'del_status' => 'Live', 'status' => 1]);
        $transferPlus1 = $this->sumByIngredient('tbl_transfer_ingredients', 'quantity_amount', ['to_outlet_id' => $outletId, 'del_status' => 'Live', 'status' => 1, 'transfer_type' => 1]);
        $transferMinus1 = $this->sumByIngredient('tbl_transfer_ingredients', 'quantity_amount', ['from_outlet_id' => $outletId, 'del_status' => 'Live', 'status' => 1, 'transfer_type' => 1]);
        $transferPlus2 = $this->sumByIngredient('tbl_transfer_received_ingredients', 'quantity_amount', ['to_outlet_id' => $outletId, 'del_status' => 'Live', 'status' => 1]);
        $transferMinus2 = $this->sumByIngredient('tbl_transfer_received_ingredients', 'quantity_amount', ['from_outlet_id' => $outletId, 'del_status' => 'Live', 'status' => 1]);

        $rows = [];
        foreach ($ingredients as $ing) {
            $id = (int) $ing->id;
            $conv = ((float) ($ing->conversion_rate ?? 0)) > 0 ? (float) $ing->conversion_rate : 1.0;

            $totalPurchase = (float) ($purchases[$id] ?? 0);
            $totalConsumption = (float) ($saleConsumptions[$id] ?? 0);
            $totalModConsumption = (float) ($modifierConsumptions[$id] ?? 0);
            $totalWaste = (float) ($wastes[$id] ?? 0);
            $totalAdjPlus = (float) ($adjPlus[$id] ?? 0);
            $totalAdjMinus = (float) ($adjMinus[$id] ?? 0);
            $totalProd = (float) ($productions[$id] ?? 0);
            $totalTrPlus = (float) ($transferPlus1[$id] ?? 0) + (float) ($transferPlus2[$id] ?? 0);
            $totalTrMinus = (float) ($transferMinus1[$id] ?? 0) + (float) ($transferMinus2[$id] ?? 0);

            // Exact legacy formula from Inventory_model::getCurrentInventory() without clamping negative stock
            $consumptionUnitBalance = ($totalPurchase * $conv)
                - $totalConsumption
                - $totalModConsumption
                - $totalWaste
                + $totalAdjPlus
                - $totalAdjMinus
                + ($totalTrPlus * $conv)
                - ($totalTrMinus * $conv)
                + ($totalProd * $conv);

            $rows[] = [
                'ingredient_id' => $id,
                'code' => $ing->code,
                'name' => $ing->name,
                'category_name' => $ing->category_name,
                'consumption_unit' => $ing->consumption_unit,
                'purchase_unit' => $ing->purchase_unit,
                'conversion_rate' => $conv,
                'alert_quantity' => (float) ($ing->alert_quantity ?? 0),
                'consumption_unit_stock' => round($consumptionUnitBalance, 4),
                'purchase_unit_stock' => round($consumptionUnitBalance / $conv, 4),
                'low_stock_alert' => $consumptionUnitBalance <= (float) ($ing->alert_quantity ?? 0),
            ];
        }

        return $rows;
    }

    public function createPurchase(int $companyId, int $outletId, int $userId, array $payload, ?string $operation = null): int
    {
        return DB::transaction(function () use ($companyId, $outletId, $userId, $payload, $operation): int {
            $outlet = DB::table('tbl_outlets')->where('id', $outletId)->where('company_id', $companyId)
                ->where('del_status', 'Live')->lockForUpdate()->first(['id']);
            abort_if($outlet === null, 403);

            $operationKey = $payloadHash = null;
            if ($operation !== null) {
                $operationKey = hash('sha256', "{$companyId}:{$outletId}:{$userId}:{$operation}");
                $payloadHash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
                $existing = DB::table('tbl_purchase')->where('outlet_id', $outletId)
                    ->where('operation_key', $operationKey)->first(['id', 'operation_payload_hash']);
                if ($existing !== null) {
                    abort_unless(hash_equals((string) $existing->operation_payload_hash, $payloadHash), 409, 'Purchase operation already has a different payload.');

                    return (int) $existing->id;
                }
            }

            $supplier = DB::table('tbl_suppliers')->where('id', (int) $payload['supplier_id'])
                ->where('company_id', $companyId)->where('del_status', 'Live')->lockForUpdate()->first(['id']);
            if ($supplier === null) {
                throw ValidationException::withMessages(['supplier_id' => 'Select an active supplier from this company.']);
            }

            $paymentMethods = DB::table('tbl_payment_methods')->where('company_id', $companyId)->where('del_status', 'Live');
            $paymentId = $payload['payment_id'] ?? (clone $paymentMethods)->orderBy('order_by')->orderBy('id')->value('id');
            if ($paymentId !== null && ! $paymentMethods->where('id', $paymentId)->exists()) {
                throw ValidationException::withMessages(['payment_id' => 'Select a payment method from this company.']);
            }

            $subtotal = Money::normalize('0', 2);
            foreach ($payload['items'] as $item) {
                $line = Money::mul((string) $item['unit_price'], (string) $item['quantity_amount'], 2);
                $subtotal = Money::add($subtotal, $line, 2);
            }

            $other = Money::normalize((string) ($payload['other'] ?? '0'), 2);
            $grandTotal = Money::add($subtotal, $other, 2);
            $paid = Money::normalize((string) ($payload['paid'] ?? '0'), 2);
            if (Money::compare($paid, $grandTotal) > 0) {
                throw ValidationException::withMessages(['paid' => 'Paid amount cannot exceed the purchase total.']);
            }
            if ($paymentId === null && Money::compare($paid, '0') > 0) {
                throw ValidationException::withMessages(['payment_id' => 'A payment method is required for a paid purchase.']);
            }
            $due = Money::sub($grandTotal, $paid, 2);

            $outletPurchases = DB::table('tbl_purchase')->where('outlet_id', $outletId);
            $sequence = $outletPurchases->count() + 1;
            do {
                $refNo = 'PUR-'.str_pad((string) $sequence++, 6, '0', STR_PAD_LEFT);
            } while ((clone $outletPurchases)->where('reference_no', $refNo)->exists());

            $purchaseId = (int) DB::table('tbl_purchase')->insertGetId([
                'reference_no' => $refNo,
                'supplier_id' => (int) $payload['supplier_id'],
                'date' => (string) ($payload['date'] ?? now()->format('Y-m-d')),
                'subtotal' => $subtotal,
                'other' => $other,
                'grand_total' => $grandTotal,
                'paid' => $paid,
                'due' => $due,
                'note' => (string) ($payload['note'] ?? ''),
                'user_id' => $userId,
                'outlet_id' => $outletId,
                'payment_id' => (int) $paymentId,
                'del_status' => 'Live',
                'operation_key' => $operationKey,
                'operation_payload_hash' => $payloadHash,
            ]);

            foreach ($payload['items'] as $item) {
                $ingId = (int) $item['ingredient_id'];
                $ing = DB::table('tbl_ingredients')->where('id', $ingId)->where('company_id', $companyId)->where('del_status', 'Live')->first();
                if ($ing === null) {
                    throw ValidationException::withMessages(['items' => ["Ingredient {$ingId} does not belong to company."]]);
                }
                $qty = (string) $item['quantity_amount'];
                $price = (string) $item['unit_price'];
                $conv = number_format((float) ($ing->conversion_rate ?? 0), 6, '.', '');
                $conv = Money::compare($conv, '0', 6) > 0 ? $conv : '1';

                DB::table('tbl_purchase_ingredients')->insert([
                    'ingredient_id' => $ingId,
                    'unit_price' => $price,
                    'quantity_amount' => $qty,
                    'total' => Money::mul($qty, $price, 2),
                    'purchase_id' => $purchaseId,
                    'outlet_id' => $outletId,
                    'del_status' => 'Live',
                    'cost_per_unit' => Money::div($price, $conv, 6),
                ]);
            }

            $this->audit->recordAudit($userId, 'Purchase recorded', "Purchase ID {$purchaseId}", $outletId);

            return $purchaseId;
        }, 3);
    }

    public function dispatchTransfer(int $companyId, int $fromOutletId, int $userId, array $payload): int
    {
        $toOutletId = (int) $payload['to_outlet_id'];
        $this->assertOutletBelongsToCompany($companyId, $fromOutletId);
        $this->assertOutletBelongsToCompany($companyId, $toOutletId);

        return DB::transaction(function () use ($companyId, $fromOutletId, $toOutletId, $userId, $payload): int {
            $count = (int) DB::table('tbl_transfer')->where('outlet_id', $fromOutletId)->count();
            $refNo = 'TR-'.str_pad((string) ($count + 1), 6, '0', STR_PAD_LEFT);

            // status: 2=In-Transit, 1=Received, 3=Rejected
            $transferId = (int) DB::table('tbl_transfer')->insertGetId([
                'transfer_type' => 1,
                'reference_no' => $refNo,
                'date' => (string) ($payload['date'] ?? now()->format('Y-m-d')),
                'note_for_sender' => (string) ($payload['note'] ?? ''),
                'user_id' => $userId,
                'outlet_id' => $fromOutletId,
                'from_outlet_id' => $fromOutletId,
                'to_outlet_id' => $toOutletId,
                'status' => 2,
                'del_status' => 'Live',
            ]);

            foreach ($payload['items'] as $item) {
                $ingId = (int) $item['ingredient_id'];
                $ing = DB::table('tbl_ingredients')->where('id', $ingId)->where('company_id', $companyId)->where('del_status', 'Live')->first();
                if ($ing === null) {
                    throw ValidationException::withMessages(['items' => ["Ingredient {$ingId} does not belong to company."]]);
                }

                DB::table('tbl_transfer_ingredients')->insert([
                    'transfer_type' => 1,
                    'status' => 2,
                    'ingredient_id' => $ingId,
                    'quantity_amount' => (float) $item['quantity_amount'],
                    'unit_price' => (float) ($ing->purchase_price ?? 0),
                    'transfer_id' => $transferId,
                    'from_outlet_id' => $fromOutletId,
                    'to_outlet_id' => $toOutletId,
                    'total_cost' => (float) $item['quantity_amount'] * (float) ($ing->purchase_price ?? 0),
                    'del_status' => 'Live',
                ]);
            }

            return $transferId;
        });
    }

    /**
     * Receives or rejects an in-transit transfer with lockForUpdate idempotency guard
     * so duplicate receipt calls never double-credit destination outlet stock.
     */
    public function receiveTransfer(int $companyId, int $receivingOutletId, int $transferId, string $decision, array $receivedItems = []): object
    {
        $this->assertOutletBelongsToCompany($companyId, $receivingOutletId);

        return DB::transaction(function () use ($receivingOutletId, $transferId, $decision, $receivedItems): object {
            $transfer = DB::table('tbl_transfer')
                ->where('id', $transferId)
                ->where('to_outlet_id', $receivingOutletId)
                ->where('del_status', 'Live')
                ->lockForUpdate()
                ->first();

            if ($transfer === null) {
                throw new RuntimeException('Transfer not found for destination outlet.');
            }

            if ((int) $transfer->status !== 2) {
                throw new ConflictHttpException('Transfer has already been finalized.');
            }

            $newStatus = $decision === 'reject' ? 3 : 1;
            DB::table('tbl_transfer')->where('id', $transferId)->update([
                'status' => $newStatus,
                'received_date' => now()->format('Y-m-d'),
            ]);

            if ($newStatus === 3) {
                DB::table('tbl_transfer_ingredients')->where('transfer_id', $transferId)->update(['status' => 3]);

                return DB::table('tbl_transfer')->where('id', $transferId)->first();
            }

            $sentLines = DB::table('tbl_transfer_ingredients')
                ->where('transfer_id', $transferId)
                ->where('del_status', 'Live')
                ->get()
                ->keyBy('ingredient_id');

            // Deduct exact sent/accepted quantity at source and credit exact received quantity at destination
            $receivedByIng = [];
            foreach ($receivedItems as $ri) {
                $receivedByIng[(int) $ri['ingredient_id']] = (float) $ri['quantity_amount'];
            }

            foreach ($sentLines as $ingId => $line) {
                $qty = $receivedByIng[$ingId] ?? (float) $line->quantity_amount;
                DB::table('tbl_transfer_ingredients')->where('id', $line->id)->update([
                    'status' => 1,
                    'quantity_amount' => $qty,
                    'total_cost' => $qty * (float) $line->unit_price,
                ]);
            }

            return DB::table('tbl_transfer')->where('id', $transferId)->first();
        });
    }

    public function createProduction(int $companyId, int $outletId, int $userId, array $payload): int
    {
        $this->assertOutletBelongsToCompany($companyId, $outletId);

        return DB::transaction(function () use ($outletId, $userId, $payload): int {
            $count = (int) DB::table('tbl_production')->where('outlet_id', $outletId)->count();
            $refNo = 'PRD-'.str_pad((string) ($count + 1), 6, '0', STR_PAD_LEFT);

            $prodId = (int) DB::table('tbl_production')->insertGetId([
                'reference_no' => $refNo,
                'date' => (string) ($payload['date'] ?? now()->format('Y-m-d')),
                'user_id' => $userId,
                'outlet_id' => $outletId,
                'del_status' => 'Live',
                'status' => 1,
            ]);

            foreach ($payload['items'] as $item) {
                DB::table('tbl_production_ingredients')->insert([
                    'ingredient_id' => (int) $item['ingredient_id'],
                    'quantity_amount' => (float) $item['quantity_amount'],
                    'production_id' => $prodId,
                    'outlet_id' => $outletId,
                    'del_status' => 'Live',
                    'status' => 1,
                ]);
            }

            return $prodId;
        });
    }

    public function createWaste(int $companyId, int $outletId, int $userId, array $payload): int
    {
        $this->assertOutletBelongsToCompany($companyId, $outletId);

        return DB::transaction(function () use ($companyId, $outletId, $userId, $payload): int {
            $count = (int) DB::table('tbl_wastes')->where('outlet_id', $outletId)->count();
            $refNo = 'WST-'.str_pad((string) ($count + 1), 6, '0', STR_PAD_LEFT);

            $totalLoss = 0.0;
            $lines = [];
            foreach ($payload['items'] as $item) {
                $ingId = (int) $item['ingredient_id'];
                $ing = DB::table('tbl_ingredients')->where('id', $ingId)->where('company_id', $companyId)->where('del_status', 'Live')->first();
                if ($ing === null) {
                    throw ValidationException::withMessages(['items' => ["Invalid ingredient {$ingId}."]]);
                }
                $amt = (float) $item['waste_amount'];
                $unitLoss = (float) ($ing->consumption_unit_cost ?? $ing->purchase_price ?? 0);
                $loss = round($amt * $unitLoss, 2);
                $totalLoss += $loss;
                $lines[] = ['ingredient_id' => $ingId, 'waste_amount' => $amt, 'last_purchase_price' => $unitLoss, 'loss_amount' => $loss];
            }

            $wasteId = (int) DB::table('tbl_wastes')->insertGetId([
                'reference_no' => $refNo,
                'date' => (string) ($payload['date'] ?? now()->format('Y-m-d')),
                'total_loss' => $totalLoss,
                'note' => (string) ($payload['note'] ?? ''),
                'employee_id' => (int) ($payload['employee_id'] ?? $userId),
                'user_id' => $userId,
                'outlet_id' => $outletId,
                'del_status' => 'Live',
            ]);

            foreach ($lines as $line) {
                DB::table('tbl_waste_ingredients')->insert(array_merge($line, [
                    'waste_id' => $wasteId,
                    'outlet_id' => $outletId,
                    'del_status' => 'Live',
                ]));
            }

            return $wasteId;
        });
    }

    public function createAdjustment(int $companyId, int $outletId, int $userId, array $payload): int
    {
        $this->assertOutletBelongsToCompany($companyId, $outletId);

        return DB::transaction(function () use ($outletId, $userId, $payload): int {
            $count = (int) DB::table('tbl_inventory_adjustment')->where('outlet_id', $outletId)->count();
            $refNo = 'ADJ-'.str_pad((string) ($count + 1), 6, '0', STR_PAD_LEFT);

            $adjId = (int) DB::table('tbl_inventory_adjustment')->insertGetId([
                'reference_no' => $refNo,
                'date' => (string) ($payload['date'] ?? now()->format('Y-m-d')),
                'note' => (string) ($payload['note'] ?? ''),
                'employee_id' => (int) ($payload['employee_id'] ?? $userId),
                'user_id' => $userId,
                'outlet_id' => $outletId,
                'del_status' => 'Live',
            ]);

            foreach ($payload['items'] as $item) {
                DB::table('tbl_inventory_adjustment_ingredients')->insert([
                    'ingredient_id' => (int) $item['ingredient_id'],
                    'consumption_amount' => (float) $item['consumption_amount'],
                    'inventory_adjustment_id' => $adjId,
                    'consumption_status' => (string) $item['consumption_status'], // Plus | Minus
                    'outlet_id' => $outletId,
                    'del_status' => 'Live',
                ]);
            }

            return $adjId;
        });
    }

    public function archiveAdjustment(int $companyId, int $outletId, int $userId, int $adjustmentId): void
    {
        $this->assertOutletBelongsToCompany($companyId, $outletId);
        DB::transaction(function () use ($outletId, $userId, $adjustmentId): void {
            $updated = DB::table('tbl_inventory_adjustment')
                ->where('id', $adjustmentId)
                ->where('outlet_id', $outletId)
                ->where('del_status', 'Live')
                ->update(['del_status' => 'Deleted']);
            abort_if($updated === 0, 404);
            DB::table('tbl_inventory_adjustment_ingredients')
                ->where('inventory_adjustment_id', $adjustmentId)
                ->where('outlet_id', $outletId)
                ->update(['del_status' => 'Deleted']);
            $this->audit->recordAudit($userId, 'Inventory Adjustment Archived', "Adjustment #{$adjustmentId}", $outletId);
        });
    }

    public function archiveWaste(int $companyId, int $outletId, int $userId, int $wasteId): void
    {
        $this->assertOutletBelongsToCompany($companyId, $outletId);
        DB::transaction(function () use ($outletId, $userId, $wasteId): void {
            $updated = DB::table('tbl_wastes')
                ->where('id', $wasteId)
                ->where('outlet_id', $outletId)
                ->where('del_status', 'Live')
                ->update(['del_status' => 'Deleted']);
            abort_if($updated === 0, 404);
            DB::table('tbl_waste_ingredients')
                ->where('waste_id', $wasteId)
                ->where('outlet_id', $outletId)
                ->update(['del_status' => 'Deleted']);
            $this->audit->recordAudit($userId, 'Waste Archived', "Waste #{$wasteId}", $outletId);
        });
    }

    public function archiveTransfer(int $companyId, int $outletId, int $userId, int $transferId): void
    {
        $this->assertOutletBelongsToCompany($companyId, $outletId);
        DB::transaction(function () use ($outletId, $userId, $transferId): void {
            $updated = DB::table('tbl_transfer')
                ->where('id', $transferId)
                ->where('from_outlet_id', $outletId)
                ->where('status', 2)
                ->where('del_status', 'Live')
                ->update(['del_status' => 'Deleted']);
            abort_if($updated === 0, 404);
            DB::table('tbl_transfer_ingredients')
                ->where('transfer_id', $transferId)
                ->where('from_outlet_id', $outletId)
                ->update(['del_status' => 'Deleted']);
            $this->audit->recordAudit($userId, 'Transfer Archived', "Transfer #{$transferId}", $outletId);
        });
    }

    public function archiveProduction(int $companyId, int $outletId, int $userId, int $productionId): void
    {
        $this->assertOutletBelongsToCompany($companyId, $outletId);
        DB::transaction(function () use ($outletId, $userId, $productionId): void {
            $updated = DB::table('tbl_production')
                ->where('id', $productionId)
                ->where('outlet_id', $outletId)
                ->where('del_status', 'Live')
                ->update(['del_status' => 'Deleted']);
            abort_if($updated === 0, 404);
            DB::table('tbl_production_ingredients')
                ->where('production_id', $productionId)
                ->where('outlet_id', $outletId)
                ->update(['del_status' => 'Deleted']);
            $this->audit->recordAudit($userId, 'Production Archived', "Production #{$productionId}", $outletId);
        });
    }

    private function assertOutletBelongsToCompany(int $companyId, int $outletId): void
    {
        $exists = DB::table('tbl_outlets')
            ->where('id', $outletId)
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->exists();

        if (! $exists) {
            throw new RuntimeException('Outlet does not belong to current company.');
        }
    }

    /**
     * @param  array<string, mixed>  $wheres
     * @return array<int, float>
     */
    private function sumByIngredient(string $table, string $sumColumn, array $wheres): array
    {
        $query = DB::table($table)
            ->select('ingredient_id', DB::raw("COALESCE(SUM({$sumColumn}), 0) AS total_val"))
            ->groupBy('ingredient_id');

        foreach ($wheres as $col => $val) {
            $query->where($col, $val);
        }

        $map = [];
        foreach ($query->get() as $row) {
            $map[(int) $row->ingredient_id] = (float) $row->total_val;
        }

        return $map;
    }
}
