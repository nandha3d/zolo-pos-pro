<?php

namespace App\Domain\Identity\Services;

use App\Domain\Identity\Models\AccessPermission;
use App\Domain\Identity\Models\AuditLog;
use App\Domain\Identity\Models\RoleAccess;
use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Outlet\Models\Outlet;

/**
 * Evaluates role-based permissions against legacy tbl_roles / tbl_role_access / tbl_access
 * and enforces company + outlet membership boundaries.
 */
final class RbacService
{
    public function hasPermission(ZoloUser $user, int|string $moduleOrId, string $functionName): bool
    {
        if ($user->del_status !== 'Live' || $user->active_status !== 'Active') {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        if ($user->role_id === null || $user->role_id <= 0) {
            return false;
        }

        $parentId = is_int($moduleOrId)
            ? $moduleOrId
            : (int) (AccessPermission::query()
                ->where('module_name', $moduleOrId)
                ->where('parent_id', 0)
                ->where('del_status', 'Live')
                ->value('id') ?? 0);

        if ($parentId <= 0) {
            return false;
        }

        $childId = (int) (AccessPermission::query()
            ->where('parent_id', $parentId)
            ->where('function_name', $functionName)
            ->where('del_status', 'Live')
            ->value('id') ?? 0);

        if ($childId <= 0) {
            return false;
        }

        return RoleAccess::query()
            ->where('role_id', $user->role_id)
            ->where('access_parent_id', $parentId)
            ->where('access_child_id', $childId)
            ->where('del_status', 'Live')
            ->exists();
    }

    public function canAccessCompany(ZoloUser $user, int $companyId): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return (int) $user->company_id === $companyId;
    }

    public function canAccessOutlet(ZoloUser $user, int $outletId): bool
    {
        /** @var Outlet|null $outlet */
        $outlet = Outlet::query()
            ->withoutGlobalScope('tenant_company')
            ->where('id', $outletId)
            ->where('del_status', 'Live')
            ->first();

        if ($outlet === null) {
            return false;
        }

        if (! $this->canAccessCompany($user, (int) $outlet->company_id)) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        $assigned = $user->assignedOutletIds();

        return $assigned !== [] && in_array($outletId, $assigned, true);
    }

    public function recordAudit(int $userId, string $eventTitle, string $details, ?int $outletId = null): void
    {
        AuditLog::query()->create([
            'user_id' => $userId,
            'event_title' => substr($eventTitle, 0, 100),
            'date_time' => now()->format('Y-m-d H:i:s'),
            'details' => $details,
            'date' => now()->format('Y-m-d'),
            'del_status' => 'Live',
            'outlet_id' => $outletId,
        ]);
    }
}
