<?php

namespace App\Domain\Finance\Services;

use Illuminate\Support\Facades\DB;

/**
 * Generates collision-free, gap-resistant per-tenant/outlet document numbers
 * using row-level MySQL locks instead of vulnerable count() + 1 queries.
 */
final class DocumentSequenceService
{
    /**
     * @param  (callable(): int)|null  $baselineResolver
     */
    public function nextNumber(
        int $companyId,
        int $outletId,
        string $docType,
        string $periodKey = 'ALL',
        ?callable $baselineResolver = null,
    ): int {
        return DB::transaction(function () use ($companyId, $outletId, $docType, $periodKey, $baselineResolver): int {
            $row = DB::table('zolo_document_sequences')
                ->where('company_id', $companyId)
                ->where('outlet_id', $outletId)
                ->where('doc_type', $docType)
                ->where('period_key', $periodKey)
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                $initial = $baselineResolver !== null ? max(0, (int) $baselineResolver()) : 0;

                DB::table('zolo_document_sequences')->insertOrIgnore([
                    'company_id' => $companyId,
                    'outlet_id' => $outletId,
                    'doc_type' => $docType,
                    'period_key' => $periodKey,
                    'last_number' => $initial,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $row = DB::table('zolo_document_sequences')
                    ->where('company_id', $companyId)
                    ->where('outlet_id', $outletId)
                    ->where('doc_type', $docType)
                    ->where('period_key', $periodKey)
                    ->lockForUpdate()
                    ->first();
            }

            $next = ($row !== null ? (int) $row->last_number : 0) + 1;

            DB::table('zolo_document_sequences')
                ->where('company_id', $companyId)
                ->where('outlet_id', $outletId)
                ->where('doc_type', $docType)
                ->where('period_key', $periodKey)
                ->update([
                    'last_number' => $next,
                    'updated_at' => now(),
                ]);

            return $next;
        }, 3);
    }

    /**
     * @param  (callable(): int)|null  $baselineResolver
     */
    public function nextReference(
        int $companyId,
        int $outletId,
        string $docType,
        string $prefix,
        int $pad = 6,
        string $periodKey = 'ALL',
        ?callable $baselineResolver = null,
    ): string {
        $next = $this->nextNumber($companyId, $outletId, $docType, $periodKey, $baselineResolver);

        return $prefix.str_pad((string) $next, $pad, '0', STR_PAD_LEFT);
    }
}
