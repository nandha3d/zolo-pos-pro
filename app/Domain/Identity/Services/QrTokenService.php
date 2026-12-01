<?php

namespace App\Domain\Identity\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Issues and verifies opaque scoped QR tokens so public self-order, online-order,
 * and invoice links cannot be enumerated by sequential IDs across tenants.
 */
final class QrTokenService
{
    public function issue(
        string $scopeType,
        int $companyId,
        int $outletId,
        ?int $tableId = null,
        ?int $saleId = null,
        ?int $ttlMinutes = null
    ): string {
        $rawToken = Str::random(48);
        $ttl = $ttlMinutes ?? (int) config('zolo.qr_token_ttl_minutes', 1440);

        DB::table('zolo_qr_tokens')->insert([
            'token_hash' => hash('sha256', $rawToken),
            'scope_type' => $scopeType,
            'company_id' => $companyId,
            'outlet_id' => $outletId,
            'table_id' => $tableId,
            'sale_id' => $saleId,
            'expires_at' => now()->addMinutes($ttl),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $rawToken;
    }

    public function resolve(string $rawToken, ?string $expectedScope = null): ?object
    {
        if (trim($rawToken) === '') {
            return null;
        }

        $query = DB::table('zolo_qr_tokens')
            ->where('token_hash', hash('sha256', $rawToken))
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now());

        if ($expectedScope !== null) {
            $query->where('scope_type', $expectedScope);
        }

        return $query->first();
    }

    public function revoke(string $rawToken): void
    {
        DB::table('zolo_qr_tokens')
            ->where('token_hash', hash('sha256', $rawToken))
            ->update(['revoked_at' => now(), 'updated_at' => now()]);
    }
}
