<?php

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\Services\DocumentSequenceService;
use App\Domain\Finance\Support\Money;
use App\Domain\Identity\Services\RbacService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Shared transactional action for recording customer due collections across
 * Web/Inertia and API endpoints with atomic reference numbers and fixed-precision amounts.
 */
final class RecordCustomerDueAction
{
    public function __construct(
        private readonly DocumentSequenceService $sequences,
        private readonly RbacService $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{id: int, reference_no: string, amount: string}
     */
    public function execute(int $companyId, int $outletId, int $actorId, array $input): array
    {
        $customerId = (int) ($input['customer_id'] ?? 0);
        $paymentId = (int) ($input['payment_id'] ?? 0);
        $normalizedAmount = Money::normalize((string) ($input['amount'] ?? '0'), 2);
        if (Money::compare($normalizedAmount, '0', 2) <= 0) {
            throw ValidationException::withMessages(['amount' => ['Amount must be greater than zero.']]);
        }

        $note = trim((string) ($input['note'] ?? ''));

        return DB::transaction(function () use ($companyId, $outletId, $actorId, $customerId, $paymentId, $normalizedAmount, $note): array {
            $outletValid = DB::table('tbl_outlets')
                ->where('id', $outletId)
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->exists();
            if (! $outletValid) {
                throw ValidationException::withMessages(['outlet_id' => ['Outlet not found in company.']]);
            }

            $customerValid = DB::table('tbl_customers')
                ->where('id', $customerId)
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->exists();
            if (! $customerValid) {
                throw ValidationException::withMessages(['customer_id' => ['Customer not found in company.']]);
            }

            $paymentValid = DB::table('tbl_payment_methods')
                ->where('id', $paymentId)
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->exists();
            if (! $paymentValid) {
                throw ValidationException::withMessages(['payment_id' => ['Payment method not found in company.']]);
            }

            $referenceNo = $this->sequences->nextReference(
                $companyId,
                $outletId,
                'CDR',
                'CDR-',
                6,
                'ALL',
                static fn (): int => (int) (DB::table('tbl_customer_due_receives')
                    ->where('company_id', $companyId)
                    ->where('outlet_id', $outletId)
                    ->selectRaw("COALESCE(MAX(CAST(SUBSTRING_INDEX(reference_no, '-', -1) AS UNSIGNED)), 0) AS max_no")
                    ->value('max_no') ?? 0)
            );

            $id = (int) DB::table('tbl_customer_due_receives')->insertGetId([
                'reference_no' => $referenceNo,
                'payment_id' => $paymentId,
                'only_date' => now()->format('Y-m-d'),
                'date' => now()->format('Y-m-d H:i:s'),
                'customer_id' => $customerId,
                'amount' => $normalizedAmount,
                'note' => substr($note, 0, 200),
                'user_id' => $actorId,
                'outlet_id' => $outletId,
                'company_id' => $companyId,
                'del_status' => 'Live',
            ]);

            $this->audit->recordAudit(
                $actorId,
                'Customer Due Received',
                "{$referenceNo} amount {$normalizedAmount}",
                $outletId
            );

            DB::table('zolo_outbox_events')->insert([
                'company_id' => $companyId,
                'outlet_id' => $outletId,
                'aggregate_type' => 'customer_due_receive',
                'aggregate_id' => $id,
                'event_type' => 'finance.customer_due.recorded',
                'payload' => json_encode([
                    'id' => $id,
                    'reference_no' => $referenceNo,
                    'customer_id' => $customerId,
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
                'reference_no' => $referenceNo,
                'amount' => $normalizedAmount,
            ];
        }, 3);
    }
}
