<?php

namespace App\Domain\Finance\Services;

use App\Domain\Finance\Support\Money;
use App\Domain\Identity\Services\RbacService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Shared transactional domain service for Finance master records & reversals
 * (Customers, Expense Categories & Expenses, Currencies, Payment Methods,
 * Denominations, Delivery Partners, and Due Reversals).
 */
final class FinanceSetupService
{
    public function __construct(
        private readonly RbacService $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveCustomer(int $companyId, ?int $outletId, int $actorId, array $data, ?int $customerId = null): int
    {
        return DB::transaction(function () use ($companyId, $outletId, $actorId, $data, $customerId): int {
            $payload = [
                'name' => trim((string) $data['name']),
                'phone' => trim((string) $data['phone']),
                'email' => trim((string) ($data['email'] ?? '')),
                'address' => trim((string) ($data['address'] ?? '')),
                'gst_number' => trim((string) ($data['gst_number'] ?? '')),
                'default_discount' => trim((string) ($data['default_discount'] ?? '0')) ?: '0',
                'date_of_birth' => ($data['date_of_birth'] ?? null) ?: null,
                'date_of_anniversary' => ($data['date_of_anniversary'] ?? null) ?: null,
            ];

            if (! empty($data['area_id'])) {
                $areaExists = DB::table('tbl_areas')
                    ->where('id', (int) $data['area_id'])
                    ->where('company_id', $companyId)
                    ->where('del_status', 'Live')
                    ->exists();
                if (! $areaExists) {
                    throw ValidationException::withMessages(['area_id' => ['Delivery area does not belong to this company.']]);
                }
                $payload['area_id'] = (int) $data['area_id'];
            } else {
                $payload['area_id'] = null;
            }

            if ($customerId !== null) {
                $updated = DB::table('tbl_customers')
                    ->where('id', $customerId)
                    ->where('company_id', $companyId)
                    ->where('del_status', 'Live')
                    ->update($payload);
                abort_if($updated === 0, 404);
                $this->audit->recordAudit($actorId, 'Customer Updated', $payload['name'], $outletId);

                return $customerId;
            }

            $id = (int) DB::table('tbl_customers')->insertGetId(array_merge($payload, [
                'user_id' => $actorId,
                'company_id' => $companyId,
                'del_status' => 'Live',
            ]));
            $this->audit->recordAudit($actorId, 'Customer Created', $payload['name'], $outletId);

            return $id;
        });
    }

    public function archiveCustomer(int $companyId, ?int $outletId, int $actorId, int $customerId): void
    {
        DB::transaction(function () use ($companyId, $outletId, $actorId, $customerId): void {
            $row = DB::table('tbl_customers')
                ->where('id', $customerId)
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->first(['id', 'name']);
            abort_if($row === null, 404);

            DB::table('tbl_customers')->where('id', $customerId)->update(['del_status' => 'Deleted']);
            $this->audit->recordAudit($actorId, 'Customer Archived', (string) $row->name, $outletId);
        });
    }

    public function reverseCustomerDue(int $companyId, int $outletId, int $actorId, int $dueId): void
    {
        DB::transaction(function () use ($companyId, $outletId, $actorId, $dueId): void {
            $row = DB::table('tbl_customer_due_receives')
                ->where('id', $dueId)
                ->where('company_id', $companyId)
                ->where('outlet_id', $outletId)
                ->where('del_status', 'Live')
                ->lockForUpdate()
                ->first(['id', 'reference_no', 'amount']);
            abort_if($row === null, 404);

            DB::table('tbl_customer_due_receives')->where('id', $dueId)->update(['del_status' => 'Deleted']);
            $this->audit->recordAudit($actorId, 'Customer Due Reversed', "{$row->reference_no} ({$row->amount})", $outletId);
            $this->enqueueOutbox($companyId, $outletId, 'customer_due_receive', $dueId, 'finance.customer_due.reversed', [
                'id' => $dueId,
                'reference_no' => $row->reference_no,
                'amount' => $row->amount,
                'actor_id' => $actorId,
            ]);
        });
    }

    public function reverseSupplierPayment(int $companyId, int $outletId, int $actorId, int $paymentId): void
    {
        DB::transaction(function () use ($companyId, $outletId, $actorId, $paymentId): void {
            $row = DB::table('tbl_supplier_payments as sp')
                ->join('tbl_outlets as o', 'o.id', '=', 'sp.outlet_id')
                ->where('sp.id', $paymentId)
                ->where('sp.outlet_id', $outletId)
                ->where('o.company_id', $companyId)
                ->where('sp.del_status', 'Live')
                ->lockForUpdate()
                ->first(['sp.id', 'sp.supplier_id', 'sp.amount']);
            abort_if($row === null, 404);

            DB::table('tbl_supplier_payments')->where('id', $paymentId)->update(['del_status' => 'Deleted']);
            $this->audit->recordAudit($actorId, 'Supplier Payment Reversed', "Payment #{$paymentId} ({$row->amount})", $outletId);
            $this->enqueueOutbox($companyId, $outletId, 'supplier_payment', $paymentId, 'finance.supplier_payment.reversed', [
                'id' => $paymentId,
                'supplier_id' => $row->supplier_id,
                'amount' => $row->amount,
                'actor_id' => $actorId,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateExpense(int $companyId, int $outletId, int $actorId, int $expenseId, array $data): void
    {
        $amount = Money::normalize((string) ($data['amount'] ?? '0'), 2);
        if (Money::compare($amount, '0', 2) <= 0) {
            throw ValidationException::withMessages(['amount' => ['Amount must be greater than zero.']]);
        }

        DB::transaction(function () use ($companyId, $outletId, $actorId, $expenseId, $data, $amount): void {
            $row = DB::table('tbl_expenses as e')
                ->join('tbl_outlets as o', 'o.id', '=', 'e.outlet_id')
                ->where('e.id', $expenseId)
                ->where('e.outlet_id', $outletId)
                ->where('o.company_id', $companyId)
                ->where('e.del_status', 'Live')
                ->lockForUpdate()
                ->first(['e.id']);
            abort_if($row === null, 404);

            DB::table('tbl_expenses')->where('id', $expenseId)->update([
                'date' => (string) ($data['date'] ?? now()->format('Y-m-d')),
                'category_id' => (int) $data['category_id'],
                'payment_id' => (int) $data['payment_id'],
                'amount' => $amount,
                'note' => substr(trim((string) ($data['note'] ?? '')), 0, 200),
            ]);
            $this->audit->recordAudit($actorId, 'Expense Updated', "Expense #{$expenseId} ({$amount})", $outletId);
        });
    }

    public function archiveExpense(int $companyId, int $outletId, int $actorId, int $expenseId): void
    {
        DB::transaction(function () use ($companyId, $outletId, $actorId, $expenseId): void {
            $row = DB::table('tbl_expenses as e')
                ->join('tbl_outlets as o', 'o.id', '=', 'e.outlet_id')
                ->where('e.id', $expenseId)
                ->where('e.outlet_id', $outletId)
                ->where('o.company_id', $companyId)
                ->where('e.del_status', 'Live')
                ->lockForUpdate()
                ->first(['e.id', 'e.amount']);
            abort_if($row === null, 404);

            DB::table('tbl_expenses')->where('id', $expenseId)->update(['del_status' => 'Deleted']);
            $this->audit->recordAudit($actorId, 'Expense Archived', "Expense #{$expenseId} ({$row->amount})", $outletId);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveExpenseCategory(int $companyId, ?int $outletId, int $actorId, array $data, ?int $categoryId = null): int
    {
        return DB::transaction(function () use ($companyId, $outletId, $actorId, $data, $categoryId): int {
            $payload = [
                'name' => trim((string) $data['name']),
                'description' => trim((string) ($data['description'] ?? '')),
            ];
            if ($categoryId !== null) {
                $updated = DB::table('tbl_expense_items')
                    ->where('id', $categoryId)
                    ->where('company_id', $companyId)
                    ->where('del_status', 'Live')
                    ->update($payload);
                abort_if($updated === 0, 404);
                $this->audit->recordAudit($actorId, 'Expense Category Updated', $payload['name'], $outletId);

                return $categoryId;
            }

            $id = (int) DB::table('tbl_expense_items')->insertGetId(array_merge($payload, [
                'user_id' => $actorId,
                'company_id' => $companyId,
                'del_status' => 'Live',
            ]));
            $this->audit->recordAudit($actorId, 'Expense Category Created', $payload['name'], $outletId);

            return $id;
        });
    }

    public function archiveExpenseCategory(int $companyId, ?int $outletId, int $actorId, int $categoryId): void
    {
        DB::transaction(function () use ($companyId, $outletId, $actorId, $categoryId): void {
            $updated = DB::table('tbl_expense_items')
                ->where('id', $categoryId)
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->update(['del_status' => 'Deleted']);
            abort_if($updated === 0, 404);
            $this->audit->recordAudit($actorId, 'Expense Category Archived', "ID {$categoryId}", $outletId);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveCurrency(int $companyId, ?int $outletId, int $actorId, array $data, ?int $currencyId = null): int
    {
        $rate = Money::normalize((string) ($data['conversion_rate'] ?? '1'), 4);
        if (Money::compare($rate, '0', 4) <= 0) {
            throw ValidationException::withMessages(['conversion_rate' => ['Conversion rate must be positive.']]);
        }

        return DB::transaction(function () use ($companyId, $outletId, $actorId, $data, $currencyId, $rate): int {
            $payload = [
                'currency' => trim((string) $data['currency']),
                'conversion_rate' => $rate,
            ];
            if ($currencyId !== null) {
                $updated = DB::table('tbl_multiple_currencies')
                    ->where('id', $currencyId)
                    ->where('company_id', $companyId)
                    ->where('del_status', 'Live')
                    ->update($payload);
                abort_if($updated === 0, 404);
                $this->audit->recordAudit($actorId, 'Currency Updated', $payload['currency'], $outletId);

                return $currencyId;
            }

            $id = (int) DB::table('tbl_multiple_currencies')->insertGetId(array_merge($payload, [
                'company_id' => $companyId,
                'del_status' => 'Live',
            ]));
            $this->audit->recordAudit($actorId, 'Currency Added', $payload['currency'], $outletId);

            return $id;
        });
    }

    public function archiveCurrency(int $companyId, ?int $outletId, int $actorId, int $currencyId): void
    {
        DB::transaction(function () use ($companyId, $outletId, $actorId, $currencyId): void {
            $updated = DB::table('tbl_multiple_currencies')
                ->where('id', $currencyId)
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->update(['del_status' => 'Deleted']);
            abort_if($updated === 0, 404);
            $this->audit->recordAudit($actorId, 'Currency Archived', "ID {$currencyId}", $outletId);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function savePaymentMethod(int $companyId, ?int $outletId, int $actorId, array $data, ?int $methodId = null): int
    {
        return DB::transaction(function () use ($companyId, $outletId, $actorId, $data, $methodId): int {
            $payload = [
                'name' => trim((string) $data['name']),
                'description' => trim((string) ($data['description'] ?? '')),
                'order_by' => (int) ($data['order_by'] ?? 0),
            ];
            if ($methodId !== null) {
                $updated = DB::table('tbl_payment_methods')
                    ->where('id', $methodId)
                    ->where('company_id', $companyId)
                    ->where('del_status', 'Live')
                    ->update($payload);
                abort_if($updated === 0, 404);
                $this->audit->recordAudit($actorId, 'Payment Method Updated', $payload['name'], $outletId);

                return $methodId;
            }

            $id = (int) DB::table('tbl_payment_methods')->insertGetId(array_merge($payload, [
                'user_id' => $actorId,
                'company_id' => $companyId,
                'del_status' => 'Live',
            ]));
            $this->audit->recordAudit($actorId, 'Payment Method Added', $payload['name'], $outletId);

            return $id;
        });
    }

    public function archivePaymentMethod(int $companyId, ?int $outletId, int $actorId, int $methodId): void
    {
        DB::transaction(function () use ($companyId, $outletId, $actorId, $methodId): void {
            $updated = DB::table('tbl_payment_methods')
                ->where('id', $methodId)
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->update(['del_status' => 'Deleted']);
            abort_if($updated === 0, 404);
            $this->audit->recordAudit($actorId, 'Payment Method Archived', "ID {$methodId}", $outletId);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveDenomination(int $companyId, ?int $outletId, int $actorId, array $data, ?int $denomId = null): int
    {
        $amount = Money::normalize((string) ($data['amount'] ?? '0'), 2);
        if (Money::compare($amount, '0', 2) <= 0) {
            throw ValidationException::withMessages(['amount' => ['Denomination amount must be positive.']]);
        }

        return DB::transaction(function () use ($companyId, $outletId, $actorId, $data, $denomId, $amount): int {
            $payload = [
                'amount' => $amount,
                'description' => trim((string) ($data['description'] ?? '')),
            ];
            if ($denomId !== null) {
                $updated = DB::table('tbl_denominations')
                    ->where('id', $denomId)
                    ->where('company_id', $companyId)
                    ->where('del_status', 'Live')
                    ->update($payload);
                abort_if($updated === 0, 404);
                $this->audit->recordAudit($actorId, 'Denomination Updated', $amount, $outletId);

                return $denomId;
            }

            $id = (int) DB::table('tbl_denominations')->insertGetId(array_merge($payload, [
                'company_id' => $companyId,
                'del_status' => 'Live',
            ]));
            $this->audit->recordAudit($actorId, 'Denomination Added', $amount, $outletId);

            return $id;
        });
    }

    public function archiveDenomination(int $companyId, ?int $outletId, int $actorId, int $denomId): void
    {
        DB::transaction(function () use ($companyId, $outletId, $actorId, $denomId): void {
            $updated = DB::table('tbl_denominations')
                ->where('id', $denomId)
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->update(['del_status' => 'Deleted']);
            abort_if($updated === 0, 404);
            $this->audit->recordAudit($actorId, 'Denomination Archived', "ID {$denomId}", $outletId);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveDeliveryPartner(int $companyId, ?int $outletId, int $actorId, array $data, ?int $partnerId = null): int
    {
        return DB::transaction(function () use ($companyId, $outletId, $actorId, $data, $partnerId): int {
            $payload = [
                'name' => trim((string) $data['name']),
                'aggregator_tran_code' => trim((string) ($data['aggregator_tran_code'] ?? '')),
                'description' => trim((string) ($data['description'] ?? '')),
            ];
            if ($partnerId !== null) {
                $updated = DB::table('tbl_delivery_partners')
                    ->where('id', $partnerId)
                    ->where('company_id', $companyId)
                    ->where('del_status', 'Live')
                    ->update($payload);
                abort_if($updated === 0, 404);
                $this->audit->recordAudit($actorId, 'Delivery Partner Updated', $payload['name'], $outletId);

                return $partnerId;
            }

            $id = (int) DB::table('tbl_delivery_partners')->insertGetId(array_merge($payload, [
                'user_id' => $actorId,
                'company_id' => $companyId,
                'logo' => '',
                'del_status' => 'Live',
            ]));
            $this->audit->recordAudit($actorId, 'Delivery Partner Added', $payload['name'], $outletId);

            return $id;
        });
    }

    public function archiveDeliveryPartner(int $companyId, ?int $outletId, int $actorId, int $partnerId): void
    {
        DB::transaction(function () use ($companyId, $outletId, $actorId, $partnerId): void {
            $updated = DB::table('tbl_delivery_partners')
                ->where('id', $partnerId)
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->update(['del_status' => 'Deleted']);
            abort_if($updated === 0, 404);
            $this->audit->recordAudit($actorId, 'Delivery Partner Archived', "ID {$partnerId}", $outletId);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function enqueueOutbox(
        int $companyId,
        int $outletId,
        string $aggregateType,
        int $aggregateId,
        string $eventType,
        array $payload
    ): void {
        DB::table('zolo_outbox_events')->insert([
            'company_id' => $companyId,
            'outlet_id' => $outletId,
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId,
            'event_type' => $eventType,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'status' => 'pending',
            'attempts' => 0,
            'available_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
