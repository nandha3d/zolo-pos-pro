<?php

namespace App\Domain\Identity\Services;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Idempotently backfills normalized multi-tenant identity, public IDs,
 * roles, permissions, memberships, and explicit outlet assignments.
 */
final class TenantBackfillService
{
    /**
     * Legacy CodeIgniter modules reserved strictly for the separate Platform Control Plane.
     *
     * @var array<int, int>
     */
    private const PLATFORM_ONLY_LEGACY_MODULES = [3, 6, 9, 12, 15, 22, 26];

    public function backfill(?string $connection = null): void
    {
        $schema = Schema::connection($connection);
        if (! $schema->hasTable('tbl_companies') || ! $schema->hasTable('tenant_memberships')) {
            return;
        }

        $conn = DB::connection($connection);

        $this->backfillCompanies($conn);
        $this->backfillOutlets($conn);
        $this->syncPermissionsCatalog($conn, $connection);

        $companies = $conn->table('tbl_companies')->orderBy('id')->get(['id', 'del_status']);
        foreach ($companies as $company) {
            $companyId = (int) $company->id;
            $adminRoleId = $this->ensureSystemRolesForCompany($conn, $companyId);
            $this->syncLegacyRolesForCompany($conn, $connection, $companyId);
            $this->syncMembershipsForCompany($conn, $connection, $companyId, $adminRoleId);
        }
    }

    /**
     * @param  array<int, int>  $outletIds
     */
    public function provisionUserMembership(
        int $companyId,
        int $userId,
        ?int $legacyRoleId,
        array $outletIds,
        bool $isCompanyAdmin = false,
        bool $isOwner = false,
        string $state = 'active',
        ?string $connection = null,
    ): int {
        $conn = DB::connection($connection);
        $adminRoleId = $this->ensureSystemRolesForCompany($conn, $companyId);
        $tenantRoleId = null;

        if ($isCompanyAdmin) {
            $tenantRoleId = $adminRoleId;
        } elseif ($legacyRoleId !== null && $legacyRoleId > 0) {
            $existing = $conn->table('tenant_roles')
                ->where('company_id', $companyId)
                ->where('legacy_role_id', $legacyRoleId)
                ->value('id');

            if ($existing !== null) {
                $tenantRoleId = (int) $existing;
            } else {
                $byId = $conn->table('tenant_roles')
                    ->where('company_id', $companyId)
                    ->where('id', $legacyRoleId)
                    ->value('id');
                $tenantRoleId = $byId !== null ? (int) $byId : null;
            }
        }

        $existingMembership = $conn->table('tenant_memberships')
            ->where('company_id', $companyId)
            ->where('user_id', $userId)
            ->first();

        if ($existingMembership === null) {
            $membershipId = (int) $conn->table('tenant_memberships')->insertGetId([
                'company_id' => $companyId,
                'user_id' => $userId,
                'role_id' => $tenantRoleId,
                'is_owner' => $isOwner,
                'state' => $state,
                'version' => 1,
                'created_at' => now(),
                'updated_at' => now(),
                'revoked_at' => $state === 'revoked' ? now() : null,
            ]);
        } else {
            $membershipId = (int) $existingMembership->id;
            $conn->table('tenant_memberships')
                ->where('id', $membershipId)
                ->update([
                    'role_id' => $tenantRoleId ?? $existingMembership->role_id,
                    'is_owner' => $isOwner || (bool) $existingMembership->is_owner,
                    'state' => $state,
                    'version' => ((int) $existingMembership->version) + 1,
                    'updated_at' => now(),
                    'revoked_at' => $state === 'revoked' ? now() : null,
                ]);
        }

        $validOutletIds = $conn->table('tbl_outlets')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->when(! $isCompanyAdmin && $outletIds !== [], fn ($q) => $q->whereIn('id', array_values(array_unique(array_map('intval', $outletIds)))))
            ->when(! $isCompanyAdmin && $outletIds === [], fn ($q) => $q->whereRaw('1 = 0'))
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        foreach ($validOutletIds as $outletId) {
            $conn->table('tenant_membership_outlets')->insertOrIgnore([
                'company_id' => $companyId,
                'membership_id' => $membershipId,
                'outlet_id' => $outletId,
                'created_at' => now(),
            ]);
        }

        return $membershipId;
    }

    private function backfillCompanies(ConnectionInterface $conn): void
    {
        $companies = $conn->table('tbl_companies')->orderBy('id')->get();
        foreach ($companies as $company) {
            $updates = [];
            if (empty($company->public_id)) {
                $updates['public_id'] = (string) Str::uuid();
            }
            if (empty($company->slug)) {
                $base = Str::slug((string) ($company->business_name ?? 'company-'.$company->id));
                $slug = ($base !== '' ? $base : 'company').'-'.$company->id;
                $updates['slug'] = substr($slug, 0, 120);
            }
            if (empty($company->timezone) && ! empty($company->zone_name)) {
                $updates['timezone'] = (string) $company->zone_name;
            }
            if (empty($company->lifecycle_status)) {
                $isActive = (int) ($company->is_active ?? 1) === 1 && ($company->is_block_all_user ?? 'No') !== 'Yes';
                $updates['lifecycle_status'] = $isActive ? 'active' : 'suspended';
            }
            if ($updates !== []) {
                $conn->table('tbl_companies')->where('id', $company->id)->update($updates);
            }
        }
    }

    private function backfillOutlets(ConnectionInterface $conn): void
    {
        $outlets = $conn->table('tbl_outlets')->orderBy('id')->get();
        foreach ($outlets as $outlet) {
            $updates = [];
            if (empty($outlet->public_id)) {
                $updates['public_id'] = (string) Str::uuid();
            }
            if (empty($outlet->status)) {
                $updates['status'] = strtolower((string) ($outlet->active_status ?? 'active')) === 'active' ? 'active' : 'inactive';
            }
            if ($updates !== []) {
                $conn->table('tbl_outlets')->where('id', $outlet->id)->update($updates);
            }
        }
    }

    private function syncPermissionsCatalog(ConnectionInterface $conn, ?string $connection): void
    {
        if (Schema::connection($connection)->hasTable('tbl_access')) {
            $parents = $conn->table('tbl_access')
                ->where('parent_id', 0)
                ->where('del_status', 'Live')
                ->get(['id', 'module_name'])
                ->keyBy('id');

            $children = $conn->table('tbl_access')
                ->where('parent_id', '>', 0)
                ->where('del_status', 'Live')
                ->get(['id', 'parent_id', 'function_name']);

            foreach ($children as $child) {
                $parentId = (int) $child->parent_id;
                if (in_array($parentId, self::PLATFORM_ONLY_LEGACY_MODULES, true)) {
                    continue;
                }
                $parent = $parents->get($parentId);
                $moduleSlug = Str::slug((string) ($parent->module_name ?? 'module_'.$parentId), '_');
                $actionSlug = Str::slug((string) ($child->function_name ?? 'action_'.$child->id), '_');
                $key = substr("legacy.{$parentId}.{$actionSlug}", 0, 120);

                $conn->table('tenant_permissions')->insertOrIgnore([
                    'permission_key' => $key,
                    'module_name' => (string) ($parent->module_name ?? $moduleSlug),
                    'action_name' => (string) ($child->function_name ?? $actionSlug),
                    'legacy_parent_id' => $parentId,
                    'legacy_child_id' => (int) $child->id,
                    'catalog_version' => 1,
                    'created_at' => now(),
                ]);
            }
        }

        $canonicalPermissions = [
            ['key' => 'report.company_wide', 'module' => 'Reports', 'action' => 'company_wide'],
            ['key' => 'pos.discount', 'module' => 'POS', 'action' => 'discount'],
            ['key' => 'pos.refund', 'module' => 'POS', 'action' => 'refund'],
            ['key' => 'pos.void', 'module' => 'POS', 'action' => 'void'],
            ['key' => 'pos.reprint', 'module' => 'POS', 'action' => 'reprint'],
            ['key' => 'register.close', 'module' => 'Register', 'action' => 'close'],
            ['key' => 'devices.manage', 'module' => 'Devices', 'action' => 'manage'],
            ['key' => 'subscriptions.manage', 'module' => 'Subscriptions', 'action' => 'manage'],
        ];

        foreach ($canonicalPermissions as $perm) {
            $conn->table('tenant_permissions')->insertOrIgnore([
                'permission_key' => $perm['key'],
                'module_name' => $perm['module'],
                'action_name' => $perm['action'],
                'legacy_parent_id' => null,
                'legacy_child_id' => null,
                'catalog_version' => 1,
                'created_at' => now(),
            ]);
        }
    }

    private function ensureSystemRolesForCompany(ConnectionInterface $conn, int $companyId): int
    {
        $existing = $conn->table('tenant_roles')
            ->where('company_id', $companyId)
            ->where('slug', 'company_admin')
            ->first();

        if ($existing === null) {
            $roleId = (int) $conn->table('tenant_roles')->insertGetId([
                'company_id' => $companyId,
                'legacy_role_id' => null,
                'name' => 'Company Admin',
                'slug' => 'company_admin',
                'is_system' => true,
                'grant_ceiling_version' => 1,
                'del_status' => 'Live',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            $roleId = (int) $existing->id;
        }

        $permissionIds = $conn->table('tenant_permissions')->pluck('id');
        foreach ($permissionIds as $permissionId) {
            $conn->table('tenant_role_permissions')->insertOrIgnore([
                'company_id' => $companyId,
                'role_id' => $roleId,
                'permission_id' => (int) $permissionId,
                'created_at' => now(),
            ]);
        }

        return $roleId;
    }

    private function syncLegacyRolesForCompany(ConnectionInterface $conn, ?string $connection, int $companyId): void
    {
        if (! Schema::connection($connection)->hasTable('tbl_roles')) {
            return;
        }

        $legacyRoles = $conn->table('tbl_roles')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->get();

        foreach ($legacyRoles as $legacyRole) {
            $slug = substr(Str::slug((string) ($legacyRole->role_name ?? 'role'), '_').'_'.$legacyRole->id, 0, 120);
            $existing = $conn->table('tenant_roles')
                ->where('company_id', $companyId)
                ->where('legacy_role_id', (int) $legacyRole->id)
                ->first();

            if ($existing === null) {
                $tenantRoleId = (int) $conn->table('tenant_roles')->insertGetId([
                    'company_id' => $companyId,
                    'legacy_role_id' => (int) $legacyRole->id,
                    'name' => (string) ($legacyRole->role_name ?? 'Role '.$legacyRole->id),
                    'slug' => $slug,
                    'is_system' => false,
                    'grant_ceiling_version' => 1,
                    'del_status' => 'Live',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                $tenantRoleId = (int) $existing->id;
            }

            if (Schema::connection($connection)->hasTable('tbl_role_access')) {
                $accessRows = $conn->table('tbl_role_access')
                    ->where('role_id', (int) $legacyRole->id)
                    ->where('del_status', 'Live')
                    ->get(['access_parent_id', 'access_child_id']);

                foreach ($accessRows as $access) {
                    $permId = $conn->table('tenant_permissions')
                        ->where('legacy_parent_id', (int) $access->access_parent_id)
                        ->where('legacy_child_id', (int) $access->access_child_id)
                        ->value('id');

                    if ($permId !== null) {
                        $conn->table('tenant_role_permissions')->insertOrIgnore([
                            'company_id' => $companyId,
                            'role_id' => $tenantRoleId,
                            'permission_id' => (int) $permId,
                            'created_at' => now(),
                        ]);
                    }
                }
            }
        }
    }

    private function syncMembershipsForCompany(ConnectionInterface $conn, ?string $connection, int $companyId, int $adminRoleId): void
    {
        $users = $conn->table('tbl_users')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('id')
            ->get();

        foreach ($users as $user) {
            $roleStr = (string) ($user->role ?? '');
            $desigStr = (string) ($user->designation ?? '');
            $isLegacySuperAdmin = $roleStr === 'Super Admin' || $desigStr === 'Super Admin';
            $isCompanyAdmin = ! $isLegacySuperAdmin && $roleStr === 'Admin';

            $state = 'active';
            if ($isLegacySuperAdmin) {
                $state = 'quarantined';
            } elseif (($user->active_status ?? 'Active') !== 'Active' || ($user->will_login ?? 'Yes') !== 'Yes') {
                $state = 'suspended';
            }

            $outlets = array_values(array_filter(
                array_map('intval', explode(',', (string) ($user->outlets ?? ''))),
                static fn (int $id): bool => $id > 0
            ));
            if ($user->outlet_id !== null && (int) $user->outlet_id > 0) {
                $outlets[] = (int) $user->outlet_id;
            }

            $this->provisionUserMembership(
                $companyId,
                (int) $user->id,
                $user->role_id !== null ? (int) $user->role_id : null,
                array_values(array_unique($outlets)),
                $isCompanyAdmin,
                $isCompanyAdmin,
                $state,
                $connection,
            );
        }
    }
}
