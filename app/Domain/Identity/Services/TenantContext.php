<?php

namespace App\Domain\Identity\Services;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;

/**
 * Request/job-scoped authoritative tenant and outlet context.
 * Fails closed whenever company/outlet context or active membership is missing.
 */
final class TenantContext
{
    private ?int $companyId = null;

    private ?int $outletId = null;

    private ?int $userId = null;

    private ?int $membershipId = null;

    private int $permissionsVersion = 1;

    private bool $companyWideMode = false;

    private string $source = 'none';

    private ?string $correlationId = null;

    private bool $systemScope = false;

    public function resolveForUser(
        Authenticatable $user,
        ?int $requestedCompanyId = null,
        ?int $requestedOutletId = null,
        string $source = 'http',
        ?string $correlationId = null,
    ): void {
        $userId = (int) $user->getAuthIdentifier();
        $userCompanyId = (int) data_get($user, 'company_id', 0);

        if ($userId <= 0 || $userCompanyId <= 0) {
            throw new AuthorizationException('Tenant membership context is missing.');
        }

        if ($requestedCompanyId !== null && $requestedCompanyId !== $userCompanyId) {
            throw new AuthorizationException('Cross-company access denied.');
        }

        $company = DB::table('tbl_companies')
            ->where('id', $userCompanyId)
            ->where('del_status', 'Live')
            ->first(['id', 'is_active', 'is_block_all_user', 'lifecycle_status']);

        if ($company === null || (int) $company->is_active !== 1 || ($company->is_block_all_user ?? 'No') === 'Yes') {
            throw new AuthorizationException('Company account is inactive or suspended.');
        }

        $lifecycle = (string) ($company->lifecycle_status ?? 'active');
        if (in_array($lifecycle, ['suspended', 'archived', 'pending_verification', 'provisioning'], true)) {
            throw new AuthorizationException('Company lifecycle state blocks tenant access.');
        }

        $membership = DB::table('tenant_memberships')
            ->where('company_id', $userCompanyId)
            ->where('user_id', $userId)
            ->where('state', 'active')
            ->whereNull('revoked_at')
            ->first(['id', 'version', 'role_id', 'is_owner']);

        if ($membership === null) {
            throw new AuthorizationException('Active tenant membership is required.');
        }

        $authorizedOutlets = DB::table('tenant_membership_outlets as tmo')
            ->join('tbl_outlets as o', function ($join) use ($userCompanyId): void {
                $join->on('o.id', '=', 'tmo.outlet_id')
                    ->where('o.company_id', '=', $userCompanyId);
            })
            ->where('tmo.company_id', $userCompanyId)
            ->where('tmo.membership_id', (int) $membership->id)
            ->where('o.del_status', 'Live')
            ->where('o.active_status', 'active')
            ->orderBy('o.id')
            ->pluck('o.id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $effectiveOutletId = $requestedOutletId;
        if ($effectiveOutletId === null) {
            $defaultOutlet = (int) data_get($user, 'outlet_id', 0);
            if ($defaultOutlet > 0 && in_array($defaultOutlet, $authorizedOutlets, true)) {
                $effectiveOutletId = $defaultOutlet;
            } else {
                $effectiveOutletId = $authorizedOutlets[0] ?? null;
            }
        }

        if ($effectiveOutletId === null || ! in_array($effectiveOutletId, $authorizedOutlets, true)) {
            throw new AuthorizationException('Outlet access denied for current user.');
        }

        $this->userId = $userId;
        $this->companyId = $userCompanyId;
        $this->outletId = $effectiveOutletId;
        $this->membershipId = (int) $membership->id;
        $this->permissionsVersion = (int) $membership->version;
        $this->companyWideMode = false;
        $this->source = $source;
        $this->correlationId = $correlationId;
        $this->systemScope = false;
    }

    /**
     * Restricted internal setter for queued jobs, CLI tools, and verified webhooks.
     */
    public function setExplicit(
        int $companyId,
        ?int $outletId = null,
        ?int $userId = null,
        string $source = 'system',
        ?string $correlationId = null,
    ): void {
        if ($companyId <= 0) {
            throw new AuthorizationException('Explicit tenant context requires positive company ID.');
        }

        $this->companyId = $companyId;
        $this->outletId = $outletId;
        $this->userId = $userId;
        $this->membershipId = null;
        $this->permissionsVersion = 1;
        $this->companyWideMode = $outletId === null;
        $this->source = $source;
        $this->correlationId = $correlationId;
        $this->systemScope = false;
    }

    /**
     * Executes narrow pre-authentication or platform-independent lookup in explicit system scope.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function runInSystemScope(callable $callback): mixed
    {
        $prevSystem = $this->systemScope;
        $this->systemScope = true;

        try {
            return $callback();
        } finally {
            $this->systemScope = $prevSystem;
        }
    }

    public function clear(): void
    {
        $this->companyId = null;
        $this->outletId = null;
        $this->userId = null;
        $this->membershipId = null;
        $this->permissionsVersion = 1;
        $this->companyWideMode = false;
        $this->source = 'none';
        $this->correlationId = null;
        $this->systemScope = false;
    }

    public function companyId(): ?int
    {
        return $this->companyId;
    }

    public function requireCompanyId(): int
    {
        if ($this->companyId === null || $this->companyId <= 0) {
            throw new AuthorizationException('Tenant company context is required.');
        }

        return $this->companyId;
    }

    public function outletId(): ?int
    {
        return $this->outletId;
    }

    public function requireOutletId(): int
    {
        if ($this->outletId === null || $this->outletId <= 0) {
            throw new AuthorizationException('Tenant outlet context is required.');
        }

        return $this->outletId;
    }

    public function userId(): ?int
    {
        return $this->userId;
    }

    public function membershipId(): ?int
    {
        return $this->membershipId;
    }

    public function permissionsVersion(): int
    {
        return $this->permissionsVersion;
    }

    public function isCompanyWideMode(): bool
    {
        return $this->companyWideMode;
    }

    public function source(): string
    {
        return $this->source;
    }

    public function correlationId(): ?string
    {
        return $this->correlationId;
    }

    public function isSystemScope(): bool
    {
        return $this->systemScope;
    }
}
