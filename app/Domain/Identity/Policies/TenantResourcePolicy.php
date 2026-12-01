<?php

namespace App\Domain\Identity\Policies;

use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Services\RbacService;
use Illuminate\Database\Eloquent\Model;

/**
 * Shared policy base enforcing company membership, outlet membership, and RBAC module permissions.
 */
final class TenantResourcePolicy
{
    public function __construct(
        private readonly RbacService $rbac,
    ) {}

    public function accessModule(ZoloUser $actor, int|string $module, string $action, ?Model $target = null): bool
    {
        if ($target !== null) {
            $targetCompanyId = (int) data_get($target, 'company_id', 0);
            if ($targetCompanyId > 0 && ! $this->rbac->canAccessCompany($actor, $targetCompanyId)) {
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
