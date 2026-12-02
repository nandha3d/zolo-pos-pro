<?php

namespace App\Http\Controllers\Identity;

use App\Domain\Billing\Services\EntitlementService;
use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use App\Domain\Identity\Repositories\AuthIdentityRepository;
use App\Domain\Identity\Services\LegacyPasswordAdapter;
use App\Domain\Identity\Services\RbacService;
use App\Domain\Identity\Services\TenantBackfillService;
use App\Domain\Identity\Services\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class UserController extends Controller
{
    public function __construct(
        private readonly TenantResourcePolicy $policy,
        private readonly TenantContext $tenantContext,
        private readonly LegacyPasswordAdapter $passwords,
        private readonly RbacService $rbac,
        private readonly AuthIdentityRepository $identities,
        private readonly TenantBackfillService $backfill,
        private readonly EntitlementService $entitlements,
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

        if (! $this->rbac->canAccessOutlet($actor, (int) $validated['outlet_id'])) {
            return response()->json(['message' => 'Cross-outlet assignment denied.'], 403);
        }

        $companyId = $this->tenantContext->requireCompanyId();
        $outletIds = array_values(array_unique(array_filter(
            array_map('intval', explode(',', (string) ($validated['outlets'] ?? $validated['outlet_id']))),
            static fn (int $id): bool => $id > 0
        )));
        if (! in_array((int) $validated['outlet_id'], $outletIds, true)) {
            $outletIds[] = (int) $validated['outlet_id'];
        }
        foreach ($outletIds as $oid) {
            if (! $this->rbac->canAccessOutlet($actor, $oid)) {
                return response()->json(['message' => 'Cross-outlet assignment denied.'], 403);
            }
        }

        $roleId = isset($validated['role_id']) ? (int) $validated['role_id'] : null;
        if ($roleId !== null && ! $this->withinGrantCeiling($actor, $companyId, $roleId)) {
            return response()->json(['message' => 'Cannot grant role exceeding your permissions.'], 403);
        }

        if ($this->identities->findActiveByEmail($validated['email_address']) !== null) {
            return response()->json(['message' => 'Email already exists.'], 422);
        }

        try {
            $user = $this->entitlements->runWithQuotaSlot($companyId, 'users', function () use ($validated, $companyId, $outletIds, $roleId, $actor): ZoloUser {
                $user = ZoloUser::query()->create([
                    'full_name' => $validated['full_name'],
                    'phone' => $validated['phone'],
                    'email_address' => strtolower(trim($validated['email_address'])),
                    'password' => $this->passwords->hashPassword($validated['password']),
                    'password_algo' => 'argon2id',
                    'designation' => $validated['designation'],
                    'will_login' => $validated['will_login'],
                    'role' => 'User',
                    'role_id' => $roleId,
                    'outlet_id' => (int) $validated['outlet_id'],
                    'outlets' => implode(',', $outletIds),
                    'company_id' => $companyId,
                    'active_status' => 'Active',
                    'del_status' => 'Live',
                    'login_pin_hash' => isset($validated['login_pin']) ? $this->passwords->hashPin($validated['login_pin']) : null,
                    'created_id' => $actor->id,
                ]);

                $this->backfill->provisionUserMembership(
                    $companyId,
                    $user->id,
                    $roleId,
                    $outletIds,
                    false,
                    false,
                    $validated['will_login'] === 'Yes' ? 'active' : 'suspended',
                );

                return $user;
            });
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
