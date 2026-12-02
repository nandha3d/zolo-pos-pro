<?php

namespace App\Domain\Identity\Services;

use App\Domain\Identity\Models\AuditLog;
use App\Domain\Identity\Models\ZoloUser;
use Illuminate\Support\Facades\DB;

/**
 * Evaluates deny-by-default company/outlet membership and normalized role permissions.
 */
final class RbacService
{
    public function hasPermission(ZoloUser $user, int|string $moduleOrId, string $functionName): bool
    {
        if ($user->del_status !== 'Live' || $user->active_status !== 'Active' || $user->company_id === null) {
            return false;
        }

        $membership = DB::table('tenant_memberships')
            ->where('company_id', (int) $user->company_id)
            ->where('user_id', $user->id)
            ->where('state', 'active')
            ->whereNull('revoked_at')
            ->first(['id', 'role_id']);

        if ($membership === null || $membership->role_id === null) {
            return false;
        }

        $roleId = (int) $membership->role_id;

        $query = DB::table('tenant_role_permissions as trp')
            ->join('tenant_permissions as tp', 'tp.id', '=', 'trp.permission_id')
            ->where('trp.company_id', (int) $user->company_id)
            ->where('trp.role_id', $roleId);

        if (is_int($moduleOrId)) {
            return $query
                ->where('tp.legacy_parent_id', $moduleOrId)
                ->where('tp.action_name', $functionName)
                ->exists();
        }

        return $query
            ->where(function ($q) use ($moduleOrId, $functionName): void {
                $q->where('tp.permission_key', $moduleOrId)
                    ->orWhere(function ($sub) use ($moduleOrId, $functionName): void {
                        $sub->where('tp.module_name', $moduleOrId)
                            ->where('tp.action_name', $functionName);
                    });
            })
            ->exists();
    }

    public function canAccessCompany(ZoloUser $user, int $companyId): bool
    {
        if ((int) $user->company_id !== $companyId) {
            return false;
        }

        return DB::table('tenant_memberships')
            ->where('company_id', $companyId)
            ->where('user_id', $user->id)
            ->where('state', 'active')
            ->whereNull('revoked_at')
            ->exists();
    }

    public function canAccessOutlet(ZoloUser $user, int $outletId): bool
    {
        if ($user->company_id === null || $user->company_id <= 0) {
            return false;
        }

        return DB::table('tenant_membership_outlets as tmo')
            ->join('tenant_memberships as tm', function ($join): void {
                $join->on('tm.id', '=', 'tmo.membership_id')
                    ->on('tm.company_id', '=', 'tmo.company_id');
            })
            ->join('tbl_outlets as o', function ($join): void {
                $join->on('o.id', '=', 'tmo.outlet_id')
                    ->on('o.company_id', '=', 'tmo.company_id');
            })
            ->where('tm.company_id', (int) $user->company_id)
            ->where('tm.user_id', $user->id)
            ->where('tm.state', 'active')
            ->whereNull('tm.revoked_at')
            ->where('tmo.outlet_id', $outletId)
            ->where('o.del_status', 'Live')
            ->where('o.active_status', 'active')
            ->exists();
    }

    /**
     * Returns all permission IDs held by the given user within their company.
     *
     * @return array<int, int>
     */
    public function userPermissionIds(ZoloUser $user): array
    {
        if ($user->company_id === null) {
            return [];
        }

        $roleId = DB::table('tenant_memberships')
            ->where('company_id', (int) $user->company_id)
            ->where('user_id', $user->id)
            ->where('state', 'active')
            ->whereNull('revoked_at')
            ->value('role_id');

        if ($roleId === null) {
            return [];
        }

        return DB::table('tenant_role_permissions')
            ->where('company_id', (int) $user->company_id)
            ->where('role_id', (int) $roleId)
            ->pluck('permission_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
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
