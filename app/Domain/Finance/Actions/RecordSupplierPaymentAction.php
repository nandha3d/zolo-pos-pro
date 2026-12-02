<?php

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\Support\Money;
use App\Domain\Identity\Services\RbacService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Shared transactional action for recording supplier due settlements across
 * Web/Inertia and API endpoints with active payment-method validation and BCMath normalization.
 */
final class RecordSupplierPaymentAction
{
    public function __construct(
        private readonly RbacService $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{id: int, amount: string}
     */
    public function execute(int $companyId, int $outletId, int $actorId, array $input): array
    {
        $supplierId = (int) ($input['supplier_id'] ?? 0);
        $paymentId = (int) ($input['payment_id'] ?? 0);
        $normalizedAmount = Money::normalize((string) ($input['amount'] ?? '0'), 2);
        if (Money::compare($normalizedAmount, '0', 2) <= 0) {
            throw ValidationException::withMessages(['amount' => ['Amount must be greater than zero.']]);
        }

        $note = trim((string) ($input['note'] ?? ''));

        return DB::transaction(function () use ($companyId, $outletId, $actorId, $supplierId, $paymentId, $normalizedAmount, $note): array {
            $outletValid = DB::table('tbl_outlets')
                ->where('id', $outletId)
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->lockForUpdate()
                ->exists();
            if (! $outletValid) {
                throw ValidationException::withMessages(['outlet_id' => ['Outlet not found in company.']]);
            }

            $supplierValid = DB::table('tbl_suppliers')
                ->where('id', $supplierId)
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->lockForUpdate()
                ->exists();
            if (! $supplierValid) {
                throw ValidationException::withMessages(['supplier_id' => ['Supplier not found in company.']]);
            }

            $paymentValid = DB::table('tbl_payment_methods')
                ->where('id', $paymentId)
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->exists();
            if (! $paymentValid) {
                throw ValidationException::withMessages(['payment_id' => ['Payment method not found in company.']]);
            }

            $id = (int) DB::table('tbl_supplier_payments')->insertGetId([
                'date' => now()->format('Y-m-d'),
                'supplier_id' => $supplierId,
                'payment_id' => $paymentId,
                'amount' => $normalizedAmount,
                'note' => substr($note, 0, 200),
                'user_id' => $actorId,
                'outlet_id' => $outletId,
                'del_status' => 'Live',
            ]);

            $this->audit->recordAudit(
                $actorId,
                'Supplier Payment',
                "Supplier #{$supplierId} amount {$normalizedAmount}",
                $outletId
            );

            DB::table('zolo_outbox_events')->insert([
                'company_id' => $companyId,
                'outlet_id' => $outletId,
                'aggregate_type' => 'supplier_payment',
                'aggregate_id' => $id,
                'event_type' => 'finance.supplier_payment.recorded',
                'payload' => json_encode([
                    'id' => $id,
                    'supplier_id' => $supplierId,
                    'payment_id' => $paymentId,
                    'amount' => $normalizedAmount,
                    'actor_id' => $actorId,
                ], JSON_THROW_ON_ERROR),
                'status' => 'pending',
                'attempts' => 0,
                'available_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return [
                'id' => $id,
                'amount' => $normalizedAmount,
            ];
        }, 3);
    }
}
