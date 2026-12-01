<?php

namespace App\Http\Controllers\Identity;

use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\RoleAccess;
use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use App\Domain\Identity\Services\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class RoleController extends Controller
{
    public function __construct(
        private readonly TenantResourcePolicy $policy,
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 285, 'view')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $roles = Role::query()
            ->forCompany((int) $this->tenantContext->companyId())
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

        $companyId = (int) $this->tenantContext->companyId();
        $role = DB::transaction(function () use ($validated, $companyId): Role {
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

            return $role->load('permissions');
        });

        return response()->json(['data' => $role], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        /** @var Role|null $role */
        $role = Role::query()->withoutGlobalScope('tenant_company')->live()->find($id);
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

        DB::transaction(function () use ($role, $validated): void {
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
            }
        });

        return response()->json(['data' => $role->fresh('permissions')]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        /** @var Role|null $role */
        $role = Role::query()->withoutGlobalScope('tenant_company')->live()->find($id);
        if ($role === null) {
            return response()->json(['message' => 'Role not found.'], 404);
        }

        if (! $this->policy->accessModule($actor, 285, 'delete', $role)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $role->del_status = 'Deleted';
        $role->save();

        return response()->json(['message' => 'Role deleted.']);
    }
}
