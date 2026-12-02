<?php

namespace App\Http\Controllers\Identity;

use App\Domain\Identity\Actions\ProvisionTenantUserAction;
use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use App\Domain\Identity\Services\RbacService;
use App\Domain\Identity\Services\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class UserController extends Controller
{
    public function __construct(
        private readonly TenantResourcePolicy $policy,
        private readonly TenantContext $tenantContext,
        private readonly RbacService $rbac,
        private readonly ProvisionTenantUserAction $provisionUser,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 291, 'view')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $users = ZoloUser::query()
            ->live()
            ->orderByDesc('id')
            ->get();

        return response()->json(['data' => $users]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 291, 'add')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:25'],
            'phone' => ['required', 'string', 'max:50'],
            'email_address' => ['required', 'email', 'max:50'],
            'password' => ['required', 'string', 'min:8', 'max:255'],
            'designation' => ['required', 'string', 'max:100'],
            'will_login' => ['required', 'in:Yes,No'],
            'role_id' => ['nullable', 'integer'],
            'outlet_id' => ['required', 'integer'],
            'outlets' => ['nullable', 'string', 'max:100'],
            'login_pin' => ['nullable', 'string', 'min:4', 'max:12'],
        ]);

        $companyId = $this->tenantContext->requireCompanyId();

        try {
            $user = $this->provisionUser->execute($actor, $companyId, (int) $validated['outlet_id'], $validated);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (ValidationException $e) {
            $firstMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();

            return response()->json(['message' => (string) $firstMessage, 'errors' => $e->errors()], 422);
        } catch (RuntimeException $e) {
            $code = in_array((int) $e->getCode(), [402, 403], true) ? (int) $e->getCode() : 402;

            return response()->json(['message' => $e->getMessage()], $code);
        }

        return response()->json(['data' => $user], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        /** @var ZoloUser|null $target */
        $target = ZoloUser::query()->live()->find($id);
        if ($target === null) {
            return response()->json(['message' => 'User not found.'], 404);
        }

        if (! $this->policy->accessModule($actor, 291, 'update', $target)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'full_name' => ['sometimes', 'string', 'max:25'],
            'phone' => ['sometimes', 'string', 'max:50'],
            'designation' => ['sometimes', 'string', 'max:100'],
            'will_login' => ['sometimes', 'in:Yes,No'],
            'role_id' => ['nullable', 'integer'],
            'outlets' => ['nullable', 'string', 'max:100'],
        ]);

        $companyId = $this->tenantContext->requireCompanyId();
        if (array_key_exists('role_id', $validated) && $validated['role_id'] !== null && ! $this->withinGrantCeiling($actor, $companyId, (int) $validated['role_id'])) {
            return response()->json(['message' => 'Cannot grant role exceeding your permissions.'], 403);
        }

        $target->fill($validated);
        $target->save();

        return response()->json(['data' => $target]);
    }

    public function setActiveStatus(Request $request, int $id, string $status): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        /** @var ZoloUser|null $target */
        $target = ZoloUser::query()->live()->find($id);
        if ($target === null) {
            return response()->json(['message' => 'User not found.'], 404);
        }

        $action = $status === 'Active' ? 'activate' : 'deactivate';
        if (! $this->policy->accessModule($actor, 291, $action, $target)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $target->active_status = $status;
        $target->save();

        DB::table('tenant_memberships')
            ->where('company_id', $this->tenantContext->requireCompanyId())
            ->where('user_id', $target->id)
            ->update([
                'state' => $status === 'Active' ? 'active' : 'suspended',
                'updated_at' => now(),
            ]);

        return response()->json(['data' => $target]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        /** @var ZoloUser|null $target */
        $target = ZoloUser::query()->live()->find($id);
        if ($target === null) {
            return response()->json(['message' => 'User not found.'], 404);
        }

        if (! $this->policy->accessModule($actor, 291, 'delete', $target)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $target->del_status = 'Deleted';
        $target->save();

        DB::table('tenant_memberships')
            ->where('company_id', $this->tenantContext->requireCompanyId())
            ->where('user_id', $target->id)
            ->update([
                'state' => 'revoked',
                'revoked_at' => now(),
                'updated_at' => now(),
            ]);

        return response()->json(['message' => 'User deleted.']);
    }

    private function withinGrantCeiling(ZoloUser $actor, int $companyId, int $legacyRoleId): bool
    {
        $tenantRoleId = DB::table('tenant_roles')
            ->where('company_id', $companyId)
            ->where('legacy_role_id', $legacyRoleId)
            ->where('del_status', 'Live')
            ->value('id');

        if ($tenantRoleId === null) {
            return false;
        }

        $targetPermIds = DB::table('tenant_role_permissions')
            ->where('company_id', $companyId)
            ->where('role_id', (int) $tenantRoleId)
            ->pluck('permission_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $actorPermIds = $this->rbac->userPermissionIds($actor);

        return array_diff($targetPermIds, $actorPermIds) === [];
    }
}
