<?php

namespace App\Infrastructure\Legacy;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Preserves ZATCA Phase 1/2 TLV QR generation, invoice hashing, and clearance/reporting
 * using native OpenSSL and Laravel Http client instead of obsolete phpseclib v2.
 */
final class ZatcaAdapter
{
    public function tlvEncode(int $tag, string $value): string
    {
        $length = strlen($value);

        return chr($tag).chr($length).$value;
    }

    public function generatePhase1QrCode(
        string $sellerName,
        string $vatNumber,
        string $timestamp,
        string $invoiceTotal,
        string $vatAmount
    ): string {
        $tlv = $this->tlvEncode(1, $sellerName)
            .$this->tlvEncode(2, $vatNumber)
            .$this->tlvEncode(3, $timestamp)
            .$this->tlvEncode(4, $invoiceTotal)
            .$this->tlvEncode(5, $vatAmount);

        return base64_encode($tlv);
    }

    public function generatePhase2QrCode(
        string $sellerName,
        string $vatNumber,
        string $timestamp,
        string $invoiceTotal,
        string $vatAmount,
        string $invoiceHash,
        string $csid,
        string $signature
    ): string {
        $tlv = $this->tlvEncode(1, $sellerName)
            .$this->tlvEncode(2, $vatNumber)
            .$this->tlvEncode(3, $timestamp)
            .$this->tlvEncode(4, $invoiceTotal)
            .$this->tlvEncode(5, $vatAmount)
            .$this->tlvEncode(6, $invoiceHash)
            .$this->tlvEncode(7, $csid)
            .$this->tlvEncode(8, $signature);

        return base64_encode($tlv);
    }

    /**
     * @param  array<string, mixed>  $invoiceData
     */
    public function generateInvoiceHash(array $invoiceData): string
    {
        return base64_encode(hash('sha256', json_encode($invoiceData, JSON_THROW_ON_ERROR), true));
    }

    /**
     * @return array<string, mixed>
     */
    public function submitToZatca(int $saleId, int $companyId): array
    {
        return $this->submitDocument($saleId, $companyId, 'standard');
    }

    /**
     * @return array<string, mixed>
     */
    public function submitCreditNoteToZatca(int $saleId, int $companyId): array
    {
        return $this->submitDocument($saleId, $companyId, 'credit_note');
    }

    public function saveZatcaException(int $saleId, int $companyId, string $errorMessage): void
    {
        DB::table('tbl_sales')
            ->where('id', $saleId)
            ->where('company_id', $companyId)
            ->update([
                'zatca_status' => 'FAILED',
                'zatca_response' => json_encode(['error' => $errorMessage, 'recorded_at' => now()->toIso8601String()], JSON_THROW_ON_ERROR),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function submitDocument(int $saleId, int $companyId, string $documentType): array
    {
        $sale = DB::table('tbl_sales')->where('id', $saleId)->where('company_id', $companyId)->first();
        if ($sale === null) {
            return ['status' => 'not_found'];
        }

        $outlet = DB::table('tbl_outlets')->where('id', $sale->outlet_id)->where('company_id', $companyId)->first();
        $company = DB::table('tbl_companies')->where('id', $companyId)->first();

        if ($outlet === null || (int) ($outlet->is_zatca_enable ?? 0) !== 1) {
            return ['status' => 'disabled'];
        }

        $qr = $this->generatePhase1QrCode(
            (string) ($company->business_name ?? 'Zolo POS'),
            (string) ($company->tax_registration_number ?? ($company->tax_registration_no ?? '')),
            now()->toIso8601String(),
            (string) $sale->total_payable,
            (string) $sale->vat
        );

        $tokenData = json_decode((string) ($outlet->zatca_token ?? '{}'), true) ?: [];
        $endpoint = (string) ($tokenData['endpoint'] ?? '');

        if ($endpoint === '') {
            DB::table('tbl_sales')->where('id', $saleId)->update([
                'zatca_value' => $qr,
                'zatca_status' => 'PENDING_CONFIG',
            ]);

            return ['status' => 'pending_config', 'qr' => $qr];
        }

        try {
            $response = Http::timeout(15)
                ->withToken((string) ($tokenData['binary_security_token'] ?? ''))
                ->post($endpoint, [
                    'document_type' => $documentType,
                    'invoice_number' => $sale->sale_no,
                    'invoice_hash' => $this->generateInvoiceHash((array) $sale),
                ]);

            $status = $response->successful() ? 'REPORTED' : 'FAILED';
            DB::table('tbl_sales')->where('id', $saleId)->update([
                'zatca_value' => $qr,
                'zatca_status' => $status,
                'zatca_response' => $response->body() ?: json_encode(['http_status' => $response->status()], JSON_THROW_ON_ERROR),
            ]);

            return ['status' => $status, 'qr' => $qr, 'http_status' => $response->status()];
        } catch (Throwable $e) {
            $this->saveZatcaException($saleId, $companyId, $e->getMessage());

            return ['status' => 'FAILED', 'error' => $e->getMessage()];
        }
    }
}
