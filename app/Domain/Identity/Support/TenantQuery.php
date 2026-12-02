<?php

namespace App\Domain\Identity\Support;

use App\Domain\Identity\Services\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Enforces mandatory company (and optional outlet) scoping for Query Builder reads and writes.
 */
final class TenantQuery
{
    public static function table(string $table, int $companyId, ?int $outletId = null): Builder
    {
        if ($companyId <= 0) {
            throw new AuthorizationException('TenantQuery requires a valid company ID.');
        }

        /** @var TenantContext $context */
        $context = app(TenantContext::class);
        if (! $context->isSystemScope() && $context->companyId() !== null && $context->companyId() !== $companyId) {
            throw new AuthorizationException('TenantQuery company mismatch.');
        }

        $query = DB::table($table)->where("{$table}.company_id", $companyId);
        if ($outletId !== null) {
            $query->where("{$table}.outlet_id", $outletId);
        }

        return $query;
    }
}
