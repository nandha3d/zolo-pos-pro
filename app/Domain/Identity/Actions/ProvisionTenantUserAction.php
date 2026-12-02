<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Billing\Services\EntitlementService;
use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Repositories\AuthIdentityRepository;
use App\Domain\Identity\Services\LegacyPasswordAdapter;
use App\Domain\Identity\Services\RbacService;
use App\Domain\Identity\Services\TenantBackfillService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Shared staff provisioning action enforcing outlet membership, grant-ceiling
 * checks, tenant-scoped role resolution, seat quota enforcement, Argon2id hashing,
 * and normalized membership creation across Web and API endpoints.
 */
final class ProvisionTenantUserAction
{
    public function __construct(
        private readonly RbacService $rbac,
        private readonly LegacyPasswordAdapter $passwords,
        private readonly AuthIdentityRepository $identities,
        private readonly TenantBackfillService $backfill,
        private readonly EntitlementService $entitlements,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function execute(ZoloUser $actor, int $companyId, int $primaryOutletId, array $input): ZoloUser
    {
        $outletIds = $this->resolveAndAuthorizeOutlets($actor, $companyId, $primaryOutletId, $input['outlets'] ?? null);

        $requestedRoleId = isset($input['role_id']) && $input['role_id'] !== '' ? (int) $input['role_id'] : null;
        $legacyRoleId = null;

        if ($requestedRoleId !== null) {
            $tenantRole = $this->resolveTenantRoleWithinGrantCeiling($actor, $companyId, $requestedRoleId);
            $legacyRoleId = $tenantRole['legacy_role_id'] ?? $tenantRole['id'];
        }

        $email = strtolower(trim((string) ($input['email_address'] ?? '')));
        if ($this->identities->findActiveByEmail($email) !== null) {
            throw ValidationException::withMessages(['email_address' => ['Email already exists.']]);
        }

        $willLogin = (string) ($input['will_login'] ?? 'Yes');
        $loginPin = isset($input['login_pin']) && trim((string) $input['login_pin']) !== ''
            ? trim((string) $input['login_pin'])
            : null;

        return $this->entitlements->runWithQuotaSlot($companyId, 'users', function () use (
            $actor,
            $companyId,
            $primaryOutletId,
            $outletIds,
            $legacyRoleId,
            $email,
            $willLogin,
            $loginPin,
            $input,
        ): ZoloUser {
            $user = ZoloUser::query()->create([
                'full_name' => trim((string) $input['full_name']),
                'phone' => trim((string) $input['phone']),
                'email_address' => $email,
                'password' => $this->passwords->hashPassword((string) $input['password']),
                'password_algo' => 'argon2id',
                'designation' => trim((string) $input['designation']),
                'will_login' => $willLogin,
                'role' => 'User',
                'role_id' => $legacyRoleId,
                'outlet_id' => $primaryOutletId,
                'outlets' => implode(',', $outletIds),
                'company_id' => $companyId,
                'active_status' => 'Active',
                'del_status' => 'Live',
                'login_pin_hash' => $loginPin !== null ? $this->passwords->hashPin($loginPin) : null,
                'created_id' => $actor->id,
            ]);

            $this->backfill->provisionUserMembership(
                $companyId,
                $user->id,
                $legacyRoleId,
                $outletIds,
                false,
                false,
                $willLogin === 'Yes' ? 'active' : 'suspended',
            );

            $this->rbac->recordAudit(
                $actor->id,
                'Staff User Created',
                "Provisioned user #{$user->id} ({$email})",
                $primaryOutletId
            );

            DB::table('zolo_outbox_events')->insert([
                'company_id' => $companyId,
                'outlet_id' => $primaryOutletId,
                'aggregate_type' => 'tenant_user',
                'aggregate_id' => $user->id,
                'event_type' => 'identity.user.provisioned',
                'payload' => json_encode([
                    'user_id' => $user->id,
                    'company_id' => $companyId,
                    'outlet_ids' => $outletIds,
                    'role_id' => $legacyRoleId,
                    'actor_id' => $actor->id,
                ], JSON_THROW_ON_ERROR),
                'status' => 'pending',
                'attempts' => 0,
                'available_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $user;
        });
    }

    /**
     * @return array<int, int>
     */
    private function resolveAndAuthorizeOutlets(ZoloUser $actor, int $companyId, int $primaryOutletId, mixed $rawOutlets): array
    {
        if ($primaryOutletId <= 0 || ! $this->rbac->canAccessOutlet($actor, $primaryOutletId)) {
            throw new AuthorizationException('Cross-outlet assignment denied.');
        }

        $parsed = [];
        if (is_array($rawOutlets)) {
            $parsed = array_map('intval', $rawOutlets);
        } elseif (is_string($rawOutlets) && trim($rawOutlets) !== '') {
            $parsed = array_map('intval', explode(',', $rawOutlets));
        }

        $outletIds = array_values(array_unique(array_filter($parsed, static fn (int $id): bool => $id > 0)));
        if (! in_array($primaryOutletId, $outletIds, true)) {
            array_unshift($outletIds, $primaryOutletId);
        }

        foreach ($outletIds as $oid) {
            if (! $this->rbac->canAccessOutlet($actor, $oid)) {
                throw new AuthorizationException('Cross-outlet assignment denied.');
            }
        }

        $validCount = (int) DB::table('tbl_outlets')
            ->where('company_id', $companyId)
            ->whereIn('id', $outletIds)
            ->where('del_status', 'Live')
            ->count();

        if ($validCount !== count($outletIds)) {
            throw new AuthorizationException('Cross-company outlet assignment denied.');
        }

        return $outletIds;
    }

    /**
     * @return array{id: int, legacy_role_id: ?int}
     */
    private function resolveTenantRoleWithinGrantCeiling(ZoloUser $actor, int $companyId, int $requestedRoleId): array
    {
        $tenantRole = DB::table('tenant_roles')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->where('legacy_role_id', $requestedRoleId)
            ->first(['id', 'legacy_role_id']);

        if ($tenantRole === null) {
            throw new AuthorizationException('Role does not belong to company.');
        }

        $tenantRoleId = (int) $tenantRole->id;
        $targetPermIds = DB::table('tenant_role_permissions')
            ->where('company_id', $companyId)
            ->where('role_id', $tenantRoleId)
            ->pluck('permission_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $actorPermIds = $this->rbac->userPermissionIds($actor);
        if (array_diff($targetPermIds, $actorPermIds) !== []) {
            throw new AuthorizationException('Cannot grant role exceeding your permissions.');
        }

        return [
            'id' => $tenantRoleId,
            'legacy_role_id' => $tenantRole->legacy_role_id !== null ? (int) $tenantRole->legacy_role_id : null,
        ];
    }
}
