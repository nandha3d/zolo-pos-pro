<?php

namespace App\Http\Controllers\Identity;

use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\RoleAccess;
use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use App\Domain\Identity\Services\RbacService;
use App\Domain\Identity\Services\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class RoleController extends Controller
{
    public function __construct(
        private readonly TenantResourcePolicy $policy,
        private readonly TenantContext $tenantContext,
        private readonly RbacService $rbac,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 285, 'view')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $roles = Role::query()
            ->live()
            ->with('permissions')
            ->orderByDesc('id')
            ->get();

        return response()->json(['data' => $roles]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 285, 'add')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'role_name' => ['required', 'string', 'max:250'],
            'permissions' => ['array'],
            'permissions.*.parent_id' => ['required', 'integer'],
            'permissions.*.child_id' => ['required', 'integer'],
        ]);

        $companyId = $this->tenantContext->requireCompanyId();
        $requestedPermIds = $this->resolveAndAuthorizePermissions($actor, $validated['permissions'] ?? []);
        if ($requestedPermIds === null) {
            return response()->json(['message' => 'Cannot assign permissions outside grant ceiling.'], 403);
        }

        $role = DB::transaction(function () use ($validated, $companyId, $requestedPermIds): Role {
            $role = Role::query()->create([
                'role_name' => $validated['role_name'],
                'company_id' => $companyId,
                'del_status' => 'Live',
            ]);

            foreach ($validated['permissions'] ?? [] as $perm) {
                RoleAccess::query()->create([
                    'role_id' => $role->id,
                    'access_parent_id' => (int) $perm['parent_id'],
                    'access_child_id' => (int) $perm['child_id'],
                    'del_status' => 'Live',
                ]);
            }

            $tenantRoleId = (int) DB::table('tenant_roles')->insertGetId([
                'company_id' => $companyId,
                'legacy_role_id' => $role->id,
                'name' => $validated['role_name'],
                'slug' => substr(Str::slug($validated['role_name'], '_').'_'.$role->id, 0, 120),
                'is_system' => false,
                'grant_ceiling_version' => 1,
                'del_status' => 'Live',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($requestedPermIds as $permId) {
                DB::table('tenant_role_permissions')->insertOrIgnore([
                    'company_id' => $companyId,
                    'role_id' => $tenantRoleId,
                    'permission_id' => $permId,
                    'created_at' => now(),
                ]);
            }

            return $role->load('permissions');
        });

        return response()->json(['data' => $role], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        /** @var Role|null $role */
        $role = Role::query()->live()->find($id);
        if ($role === null) {
            return response()->json(['message' => 'Role not found.'], 404);
        }

        if (! $this->policy->accessModule($actor, 285, 'update', $role)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'role_name' => ['required', 'string', 'max:250'],
            'permissions' => ['array'],
            'permissions.*.parent_id' => ['required', 'integer'],
            'permissions.*.child_id' => ['required', 'integer'],
        ]);

        $requestedPermIds = null;
        if (array_key_exists('permissions', $validated)) {
            $requestedPermIds = $this->resolveAndAuthorizePermissions($actor, $validated['permissions'] ?? []);
            if ($requestedPermIds === null) {
                return response()->json(['message' => 'Cannot assign permissions outside grant ceiling.'], 403);
            }
        }

        $companyId = $this->tenantContext->requireCompanyId();
        DB::transaction(function () use ($role, $validated, $companyId, $requestedPermIds): void {
            $role->role_name = $validated['role_name'];
            $role->save();

            if (array_key_exists('permissions', $validated)) {
                RoleAccess::query()->where('role_id', $role->id)->delete();
                foreach ($validated['permissions'] as $perm) {
                    RoleAccess::query()->create([
                        'role_id' => $role->id,
                        'access_parent_id' => (int) $perm['parent_id'],
                        'access_child_id' => (int) $perm['child_id'],
                        'del_status' => 'Live',
                    ]);
                }

                $tenantRoleId = DB::table('tenant_roles')
                    ->where('company_id', $companyId)
                    ->where('legacy_role_id', $role->id)
                    ->value('id');
                if ($tenantRoleId !== null && $requestedPermIds !== null) {
                    DB::table('tenant_role_permissions')
                        ->where('company_id', $companyId)
                        ->where('role_id', (int) $tenantRoleId)
                        ->delete();
                    foreach ($requestedPermIds as $permId) {
                        DB::table('tenant_role_permissions')->insertOrIgnore([
                            'company_id' => $companyId,
                            'role_id' => (int) $tenantRoleId,
                            'permission_id' => $permId,
                            'created_at' => now(),
                        ]);
                    }
                }
            }
        });

        return response()->json(['data' => $role->fresh('permissions')]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        /** @var Role|null $role */
        $role = Role::query()->live()->find($id);
        if ($role === null) {
            return response()->json(['message' => 'Role not found.'], 404);
        }

        if (! $this->policy->accessModule($actor, 285, 'delete', $role)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $role->del_status = 'Deleted';
        $role->save();

        DB::table('tenant_roles')
            ->where('company_id', $this->tenantContext->requireCompanyId())
            ->where('legacy_role_id', $role->id)
            ->update(['del_status' => 'Deleted', 'updated_at' => now()]);

        return response()->json(['message' => 'Role deleted.']);
    }

    /**
     * @param  array<int, array<string, mixed>>  $permissions
     * @return array<int, int>|null
     */
    private function resolveAndAuthorizePermissions(ZoloUser $actor, array $permissions): ?array
    {
        $actorPerms = $this->rbac->userPermissionIds($actor);
        $resolved = [];
        foreach ($permissions as $perm) {
            $permId = DB::table('tenant_permissions')
                ->where('legacy_parent_id', (int) $perm['parent_id'])
                ->where('legacy_child_id', (int) $perm['child_id'])
                ->value('id');

            if ($permId === null || ! in_array((int) $permId, $actorPerms, true)) {
                return null;
            }
            $resolved[] = (int) $permId;
        }

        return array_values(array_unique($resolved));
    }
}
