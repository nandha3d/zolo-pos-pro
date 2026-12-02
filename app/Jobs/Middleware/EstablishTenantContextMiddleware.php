<?php

namespace App\Jobs\Middleware;

use App\Domain\Identity\Services\TenantContext;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Establishes and verifies active tenant/outlet/actor context before executing a queued job,
 * and unconditionally clears TenantContext in finally to prevent cross-tenant worker leakage.
 */
final class EstablishTenantContextMiddleware
{
    public function handle(object $job, Closure $next): void
    {
        /** @var TenantContext $context */
        $context = app(TenantContext::class);

        $companyId = (int) ($job->companyId ?? 0);
        $outletId = isset($job->outletId) ? (int) $job->outletId : null;
        $userId = isset($job->userId) ? (int) $job->userId : null;

        if ($companyId <= 0) {
            throw new AuthorizationException('Queued job missing company_id.');
        }

        $companyActive = DB::table('tbl_companies')
            ->where('id', $companyId)
            ->where('del_status', 'Live')
            ->where('is_active', 1)
            ->where(function ($q): void {
                $q->whereNull('is_block_all_user')->orWhere('is_block_all_user', '!=', 'Yes');
            })
            ->whereNotIn('lifecycle_status', ['suspended', 'archived'])
            ->exists();

        if (! $companyActive) {
            throw new AuthorizationException("Queued job aborted: tenant {$companyId} is inactive or suspended.");
        }

        if ($userId !== null && $userId > 0) {
            $membershipActive = DB::table('tenant_memberships')
                ->where('company_id', $companyId)
                ->where('user_id', $userId)
                ->where('state', 'active')
                ->whereNull('revoked_at')
                ->exists();

            if (! $membershipActive) {
                throw new AuthorizationException("Queued job aborted: actor {$userId} membership inactive.");
            }
        }

        $context->setExplicit($companyId, $outletId, $userId, 'job', $job->correlationId ?? null);

        try {
            $next($job);
        } finally {
            $context->clear();
        }
    }
}
