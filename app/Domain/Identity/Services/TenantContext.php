<?php

namespace App\Domain\Identity\Services;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Holds authoritative tenant (company) and outlet scope for the current request or job.
 */
final class TenantContext
{
    private ?int $companyId = null;

    private ?int $outletId = null;

    private ?int $userId = null;

    private bool $isSuperAdmin = false;

    public function resolveForUser(Authenticatable $user, ?int $requestedCompanyId = null, ?int $requestedOutletId = null): void
    {
        /** @var int $userId */
        $userId = (int) $user->getAuthIdentifier();
        $userCompanyId = (int) data_get($user, 'company_id', 0);
        $role = (string) data_get($user, 'role', '');
        $designation = (string) data_get($user, 'designation', '');
        $this->isSuperAdmin = $role === 'Super Admin' || $designation === 'Super Admin';

        if (! $this->isSuperAdmin && $requestedCompanyId !== null && $requestedCompanyId !== $userCompanyId) {
            throw new AuthorizationException('Cross-company access denied.');
        }

        $effectiveCompanyId = $this->isSuperAdmin && $requestedCompanyId !== null
            ? $requestedCompanyId
            : $userCompanyId;

        $assignedOutletsRaw = (string) data_get($user, 'outlets', '');
        $assignedOutlets = array_values(array_filter(
            array_map('intval', explode(',', $assignedOutletsRaw)),
            static fn (int $id): bool => $id > 0
        ));

        $effectiveOutletId = $requestedOutletId;
        if ($effectiveOutletId === null) {
            $sessionOutlet = (int) data_get($user, 'outlet_id', 0);
            $effectiveOutletId = $sessionOutlet > 0 ? $sessionOutlet : ($assignedOutlets[0] ?? null);
        }

        if (! $this->isSuperAdmin && $role !== 'Admin' && $effectiveOutletId !== null && $assignedOutlets !== [] && ! in_array($effectiveOutletId, $assignedOutlets, true)) {
            throw new AuthorizationException('Outlet access denied for current user.');
        }

        $this->userId = $userId;
        $this->companyId = $effectiveCompanyId > 0 ? $effectiveCompanyId : null;
        $this->outletId = $effectiveOutletId;
    }

    public function setExplicit(int $companyId, ?int $outletId = null, ?int $userId = null, bool $isSuperAdmin = false): void
    {
        $this->companyId = $companyId;
        $this->outletId = $outletId;
        $this->userId = $userId;
        $this->isSuperAdmin = $isSuperAdmin;
    }

    public function clear(): void
    {
        $this->companyId = null;
        $this->outletId = null;
        $this->userId = null;
        $this->isSuperAdmin = false;
    }

    public function companyId(): ?int
    {
        return $this->companyId;
    }

    public function outletId(): ?int
    {
        return $this->outletId;
    }

    public function userId(): ?int
    {
        return $this->userId;
    }

    public function isSuperAdmin(): bool
    {
        return $this->isSuperAdmin;
    }
}
