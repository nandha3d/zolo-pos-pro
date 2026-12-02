<?php

namespace App\Domain\Finance\Services;

use App\Domain\Finance\Support\Money;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Manages POS register open/close lifecycle and ONLY_FULL_GROUP_BY-compliant summaries.
 */
final class RegisterService
{
    public function openRegister(int $companyId, int $outletId, int $userId, int $counterId, string $openingBalance, array $openingDetails = []): object
    {
        return DB::transaction(function () use ($companyId, $outletId, $userId, $counterId, $openingBalance, $openingDetails): object {
            $existing = DB::table('tbl_register')
                ->where('company_id', $companyId)
                ->where('outlet_id', $outletId)
                ->where('user_id', $userId)
                ->where('register_status', 1)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                throw new RuntimeException('An open register already exists for this cashier.');
            }

            $id = (int) DB::table('tbl_register')->insertGetId([
                'opening_balance' => (float) Money::normalize($openingBalance, 2),
                'opening_details' => json_encode($openingDetails, JSON_THROW_ON_ERROR),
                'closing_balance' => 0.0,
                'opening_balance_date_time' => now()->format('Y-m-d H:i:s'),
                'sale_paid_amount' => 0.0,
                'refund_amount' => 0.0,
                'customer_due_receive' => 0.0,
                'payment_methods_sale' => json_encode([], JSON_THROW_ON_ERROR),
                'register_status' => 1,
                'total_purchase' => 0.0,
                'total_due_payment' => 0.0,
                'total_expense' => 0.0,
                'user_id' => $userId,
                'outlet_id' => $outletId,
                'company_id' => $companyId,
                'counter_id' => $counterId,
                'revision' => 1,
            ]);

            return DB::table('tbl_register')->where('id', $id)->first();
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function getRegisterSummary(int $companyId, int $outletId, int $userId): array
    {
        $register = DB::table('tbl_register')
            ->where('company_id', $companyId)
            ->where('outlet_id', $outletId)
            ->where('user_id', $userId)
            ->where('register_status', 1)
            ->orderByDesc('id')
            ->first();

        if ($register === null) {
            return ['status' => 'closed', 'register' => null];
        }

        // ONLY_FULL_GROUP_BY compliant payment breakdown since register opening
        $paymentBreakdown = DB::table('tbl_sale_payments')
            ->select('payment_name', DB::raw('SUM(amount) AS total_amount'), DB::raw('COUNT(*) AS tx_count'))
            ->where('outlet_id', $outletId)
            ->where('user_id', $userId)
            ->where('del_status', 'Live')
            ->where('date_time', '>=', $register->opening_balance_date_time)
            ->groupBy('payment_name')
            ->get();

        $expectedCash = Money::sub(
            Money::add(
                Money::add((string) $register->opening_balance, (string) $register->sale_paid_amount),
                (string) $register->customer_due_receive
            ),
            Money::add(
                Money::add((string) $register->refund_amount, (string) $register->total_expense),
                Money::add((string) $register->total_purchase, (string) $register->total_due_payment)
            )
        );

        return [
            'status' => 'open',
            'register' => $register,
            'expected_balance' => $expectedCash,
            'payment_breakdown' => $paymentBreakdown,
        ];
    }

    public function closeRegister(int $companyId, int $outletId, int $userId, ?string $declaredClosingBalance = null): object
    {
        return DB::transaction(function () use ($companyId, $outletId, $userId, $declaredClosingBalance): object {
            $register = DB::table('tbl_register')
                ->where('company_id', $companyId)
                ->where('outlet_id', $outletId)
                ->where('user_id', $userId)
                ->where('register_status', 1)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if ($register === null) {
                throw new RuntimeException('No open register found to close.');
            }

            $summary = $this->getRegisterSummary($companyId, $outletId, $userId);
            $closing = $declaredClosingBalance !== null
                ? Money::normalize($declaredClosingBalance, 2)
                : (string) $summary['expected_balance'];

            DB::table('tbl_register')
                ->where('id', $register->id)
                ->update([
                    'closing_balance' => (float) $closing,
                    'closing_balance_date_time' => now()->format('Y-m-d H:i:s'),
                    'register_status' => 2,
                    'revision' => ((int) $register->revision) + 1,
                ]);

            return DB::table('tbl_register')->where('id', $register->id)->first();
        });
    }
}
