<?php

namespace App\Domain\Platform\Services;

use App\Domain\Platform\Models\PlatformUser;
use Illuminate\Support\Facades\DB;

/**
 * Deny-by-default permission & role assignment evaluator for platform operators.
 */
final class PlatformRbacService
{
    /**
     * @return array<int, string>
     */
    public function getRoleSlugs(PlatformUser $user): array
    {
        if (! $user->isActive()) {
            return [];
        }

        return DB::table('platform_role_assignments as pra')
            ->join('platform_roles as pr', 'pr.id', '=', 'pra.role_id')
            ->where('pra.platform_user_id', $user->id)
            ->whereNull('pra.revoked_at')
            ->where(function ($q): void {
                $q->whereNull('pra.expires_at')->orWhere('pra.expires_at', '>', now());
            })
            ->pluck('pr.slug')
            ->map(static fn ($slug): string => (string) $slug)
            ->values()
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public function getPermissions(PlatformUser $user): array
    {
        if (! $user->isActive()) {
            return [];
        }

        return DB::table('platform_role_assignments as pra')
            ->join('platform_role_permissions as prp', 'prp.role_id', '=', 'pra.role_id')
            ->join('platform_permissions as pp', 'pp.id', '=', 'prp.permission_id')
            ->where('pra.platform_user_id', $user->id)
            ->whereNull('pra.revoked_at')
            ->where(function ($q): void {
                $q->whereNull('pra.expires_at')->orWhere('pra.expires_at', '>', now());
            })
            ->distinct()
            ->pluck('pp.permission_key')
            ->map(static fn ($key): string => (string) $key)
            ->values()
            ->all();
    }

    public function hasPermission(PlatformUser $user, string $permissionKey): bool
    {
        if (! $user->isActive()) {
            return false;
        }

        return DB::table('platform_role_assignments as pra')
            ->join('platform_role_permissions as prp', 'prp.role_id', '=', 'pra.role_id')
            ->join('platform_permissions as pp', 'pp.id', '=', 'prp.permission_id')
            ->where('pra.platform_user_id', $user->id)
            ->where('pp.permission_key', $permissionKey)
            ->whereNull('pra.revoked_at')
            ->where(function ($q): void {
                $q->whereNull('pra.expires_at')->orWhere('pra.expires_at', '>', now());
            })
            ->exists();
    }

    public function isPlatformOwner(PlatformUser $user): bool
    {
        return in_array('platform_owner', $this->getRoleSlugs($user), true);
    }

    public function assignRoleBySlug(int $platformUserId, string $roleSlug, ?int $assignedBy = null): bool
    {
        $roleId = DB::table('platform_roles')->where('slug', $roleSlug)->value('id');
        if ($roleId === null) {
            return false;
        }

        $existing = DB::table('platform_role_assignments')
            ->where('platform_user_id', $platformUserId)
            ->where('role_id', (int) $roleId)
            ->first();

        if ($existing === null) {
            DB::table('platform_role_assignments')->insert([
                'platform_user_id' => $platformUserId,
                'role_id' => (int) $roleId,
                'assigned_by_platform_user_id' => $assignedBy,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            DB::table('platform_role_assignments')
                ->where('id', $existing->id)
                ->update([
                    'revoked_at' => null,
                    'expires_at' => null,
                    'assigned_by_platform_user_id' => $assignedBy,
                    'updated_at' => now(),
                ]);
        }

        return true;
    }
}
