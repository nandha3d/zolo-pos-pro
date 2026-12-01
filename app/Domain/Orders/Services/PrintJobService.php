<?php

namespace App\Domain\Orders\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Generates canonical invoice/bill/KOT DTOs and tracks durable print jobs with audited reprints.
 */
final class PrintJobService
{
    /**
     * @return array<string, mixed>
     */
    public function buildInvoicePayload(int $companyId, int $saleId): array
    {
        $sale = DB::table('tbl_sales')->where('id', $saleId)->where('company_id', $companyId)->first();
        if ($sale === null) {
            return [];
        }

        $items = DB::table('tbl_sales_details')->where('sales_id', $saleId)->where('del_status', 'Live')->get();
        $payments = DB::table('tbl_sale_payments')->where('sale_id', $saleId)->where('del_status', 'Live')->get();
        $company = DB::table('tbl_companies')->where('id', $companyId)->first();
        $outlet = DB::table('tbl_outlets')->where('id', $sale->outlet_id)->first();

        return [
            'sale' => $sale,
            'items' => $items,
            'payments' => $payments,
            'company' => [
                'business_name' => $company->business_name ?? '',
                'tax_registration_no' => $company->tax_registration_no ?? '',
                'currency' => $company->currency ?? '$',
                'invoice_footer' => $company->invoice_footer ?? '',
            ],
            'outlet' => [
                'id' => $outlet->id ?? null,
                'outlet_name' => $outlet->outlet_name ?? '',
                'address' => $outlet->address ?? '',
                'phone' => $outlet->phone ?? '',
            ],
        ];
    }

    public function enqueue(
        int $companyId,
        int $outletId,
        string $jobType,
        ?int $saleId,
        ?int $kitchenId,
        int $revision,
        array $payload,
        ?int $actorUserId = null,
        ?string $reprintReason = null
    ): int {
        $existingMaxAttempt = (int) (DB::table('zolo_print_jobs')
            ->where('company_id', $companyId)
            ->where('outlet_id', $outletId)
            ->where('sale_id', $saleId)
            ->where('job_type', $jobType)
            ->max('attempt') ?? 0);

        $attempt = $existingMaxAttempt + 1;
        $eventKey = sprintf('%d:%d:%s:%d:%d:%d:%s', $companyId, $outletId, $jobType, $saleId ?? 0, $kitchenId ?? 0, $attempt, Str::random(8));

        return (int) DB::table('zolo_print_jobs')->insertGetId([
            'company_id' => $companyId,
            'outlet_id' => $outletId,
            'sale_id' => $saleId,
            'kitchen_id' => $kitchenId,
            'job_type' => $jobType,
            'revision' => $revision,
            'attempt' => $attempt,
            'event_key' => $eventKey,
            'status' => 'pending',
            'reprint_reason' => $reprintReason,
            'actor_user_id' => $actorUserId,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
