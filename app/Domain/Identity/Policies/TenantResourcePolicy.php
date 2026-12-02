<?php

namespace App\Domain\Identity\Policies;

use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Services\RbacService;
use App\Domain\Identity\Services\TenantContext;
use Illuminate\Database\Eloquent\Model;

/**
 * Enforces company membership, outlet membership, and capability permissions.
 */
final class TenantResourcePolicy
{
    public function __construct(
        private readonly RbacService $rbac,
        private readonly TenantContext $context,
    ) {}

    public function accessModule(ZoloUser $actor, int|string $module, string $action, ?Model $target = null): bool
    {
        $contextCompanyId = $this->context->companyId();
        if ($contextCompanyId === null || ! $this->rbac->canAccessCompany($actor, $contextCompanyId)) {
            return false;
        }

        if ($target !== null) {
            $targetCompanyId = (int) data_get($target, 'company_id', 0);
            if ($targetCompanyId <= 0 || $targetCompanyId !== $contextCompanyId || ! $this->rbac->canAccessCompany($actor, $targetCompanyId)) {
                return false;
            }

            $targetOutletId = data_get($target, 'outlet_id');
            if (is_numeric($targetOutletId) && (int) $targetOutletId > 0 && ! $this->rbac->canAccessOutlet($actor, (int) $targetOutletId)) {
                return false;
            }
        }

        return $this->rbac->hasPermission($actor, $module, $action);
    }
}
