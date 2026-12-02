<?php

namespace App\Domain\Orders\Actions;

use App\Domain\Finance\Support\Money;
use App\Domain\Identity\Services\RbacService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Handles audited refunds and void/cancellations without hard-deleting financial records.
 */
final class RefundSaleAction
{
    public function __construct(
        private readonly RbacService $rbac,
    ) {}

    /**
     * @param  array<int, array{sale_detail_id: int, qty: int}>  $refundItems
     * @return array<string, mixed>
     */
    public function refund(int $companyId, int $outletId, int $userId, int $saleId, array $refundItems, int $paymentMethodId, string $reason): array
    {
        return DB::transaction(function () use ($companyId, $outletId, $userId, $saleId, $refundItems, $paymentMethodId, $reason): array {
            $sale = DB::table('tbl_sales')
                ->where('id', $saleId)
                ->where('company_id', $companyId)
                ->where('outlet_id', $outletId)
                ->where('del_status', 'Live')
                ->lockForUpdate()
                ->first();

            if ($sale === null) {
                throw new RuntimeException('Sale not found.');
            }

            $details = DB::table('tbl_sales_details')
                ->where('sales_id', $saleId)
                ->where('del_status', 'Live')
                ->get()
                ->keyBy('id');

            $company = DB::table('tbl_companies')->where('id', $companyId)->first();
            $isExclusiveTax = ((int) ($company->tax_type ?? 1)) === 1 && (($company->collect_tax ?? 'No') === 'Yes');

            $refundTotal = Money::normalize('0', 2);
            $refundLog = [];

            foreach ($refundItems as $item) {
                $detailId = (int) $item['sale_detail_id'];
                $reqQty = (int) $item['qty'];
                $detail = $details->get($detailId);
                if ($detail === null || $reqQty <= 0 || $reqQty > (int) $detail->qty) {
                    throw ValidationException::withMessages(['items' => ["Invalid refund quantity for detail {$detailId}."]]);
                }

                $unitNet = Money::div((string) $detail->menu_price_with_discount, (string) max(1, (int) $detail->qty), 4);
                $lineNet = Money::mul($unitNet, $reqQty, 2);
                $lineTax = Money::normalize('0', 2);
                if ($isExclusiveTax) {
                    $menuTaxes = json_decode((string) ($detail->menu_taxes ?? '[]'), true) ?: [];
                    $totalTaxForDetail = '0.00';
                    foreach ($menuTaxes as $mt) {
                        $totalTaxForDetail = Money::add($totalTaxForDetail, (string) ($mt['tax_field_amount'] ?? '0'), 2);
                    }
                    if (Money::compare($totalTaxForDetail, '0', 2) > 0) {
                        $unitTax = Money::div($totalTaxForDetail, (string) max(1, (int) $detail->qty), 4);
                        $lineTax = Money::mul($unitTax, $reqQty, 2);
                    } elseif ((float) ($detail->menu_vat_percentage ?? 0) > 0) {
                        $lineTax = Money::percentage($lineNet, (string) $detail->menu_vat_percentage, 2);
                    }
                }
                $lineRefund = Money::add($lineNet, $lineTax, 2);
                $refundTotal = Money::add($refundTotal, $lineRefund, 2);
                $refundLog[] = [
                    'sale_detail_id' => $detailId,
                    'food_menu_id' => $detail->food_menu_id,
                    'qty' => $reqQty,
                    'amount' => $lineRefund,
                ];

                if ($reqQty === (int) $detail->qty) {
                    DB::table('tbl_sale_consumptions_of_menus')
                        ->where('sales_id', $saleId)
                        ->where('food_menu_id', $detail->food_menu_id)
                        ->update(['del_status' => 'Deleted']);
                }
            }

            $newTotalRefund = Money::add((string) ($sale->total_refund ?? 0), $refundTotal, 2);
            if (Money::compare($newTotalRefund, (string) $sale->total_payable, 2) > 0) {
                throw ValidationException::withMessages(['items' => ['Refund exceeds total payable amount.']]);
            }

            DB::table('tbl_sales')->where('id', $saleId)->update([
                'total_refund' => (float) $newTotalRefund,
                'refund_date_time' => now()->format('Y-m-d H:i:s'),
                'refund_payment_id' => $paymentMethodId,
                'refund_content' => json_encode($refundLog, JSON_THROW_ON_ERROR),
                'status' => Money::equals($newTotalRefund, (string) $sale->total_payable, 2) ? 'Refunded' : 'Partially Refunded',
                'revision' => ((int) $sale->revision) + 1,
            ]);

            $register = DB::table('tbl_register')
                ->where('company_id', $companyId)
                ->where('outlet_id', $outletId)
                ->where('user_id', $userId)
                ->where('register_status', 1)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if ($register !== null) {
                DB::table('tbl_register')->where('id', $register->id)->update([
                    'refund_amount' => (float) Money::add((string) $register->refund_amount, $refundTotal, 2),
                    'revision' => ((int) $register->revision) + 1,
                ]);
            }

            $this->rbac->recordAudit($userId, 'Sale Refund', "Sale {$sale->sale_no} refunded {$refundTotal}: {$reason}", $outletId);

            return [
                'sale_id' => $saleId,
                'refund_amount' => $refundTotal,
                'total_refund' => $newTotalRefund,
            ];
        });
    }

    public function voidSale(int $companyId, int $outletId, int $userId, int $saleId, string $reason): void
    {
        DB::transaction(function () use ($companyId, $outletId, $userId, $saleId, $reason): void {
            $sale = DB::table('tbl_sales')
                ->where('id', $saleId)
                ->where('company_id', $companyId)
                ->where('outlet_id', $outletId)
                ->where('del_status', 'Live')
                ->lockForUpdate()
                ->first();

            if ($sale === null) {
                throw new RuntimeException('Sale not found.');
            }

            DB::table('tbl_sales')->where('id', $saleId)->update([
                'del_status' => 'Deleted',
                'status' => 'Voided',
                'revision' => ((int) $sale->revision) + 1,
            ]);
            DB::table('tbl_sales_details')->where('sales_id', $saleId)->update(['del_status' => 'Deleted']);
            DB::table('tbl_sale_payments')->where('sale_id', $saleId)->update(['del_status' => 'Deleted']);
            DB::table('tbl_sale_consumptions')->where('sale_id', $saleId)->update(['del_status' => 'Deleted']);
            DB::table('tbl_sale_consumptions_of_menus')->where('sales_id', $saleId)->update(['del_status' => 'Deleted']);
            DB::table('tbl_sale_consumptions_of_modifiers_of_menus')->where('sales_id', $saleId)->update(['del_status' => 'Deleted']);

            $this->rbac->recordAudit($userId, 'Sale Voided', "Sale {$sale->sale_no} voided: {$reason}", $outletId);
        });
    }
}
