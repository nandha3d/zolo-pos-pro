<?php

namespace App\Http\Controllers\Outlet;

use App\Domain\Billing\Services\EntitlementService;
use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use App\Domain\Identity\Services\RbacService;
use App\Domain\Identity\Services\TenantContext;
use App\Domain\Outlet\Models\Outlet;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class OutletController extends Controller
{
    public function __construct(
        private readonly TenantResourcePolicy $policy,
        private readonly TenantContext $tenantContext,
        private readonly RbacService $rbac,
        private readonly EntitlementService $entitlements,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 67, 'view')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $query = Outlet::query()->live()->whereIn('id', $actor->assignedOutletIds());

        return response()->json(['data' => $query->orderBy('id')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 67, 'add')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'outlet_name' => ['required', 'string', 'max:50'],
            'outlet_code' => ['nullable', 'string', 'max:10'],
            'address' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:50'],
            'has_kitchen' => ['nullable', 'in:Yes,No'],
        ]);

        $companyId = $this->tenantContext->requireCompanyId();
        try {
            $outlet = $this->entitlements->runWithQuotaSlot($companyId, 'outlets', function () use ($validated, $companyId, $actor): Outlet {
                $outlet = Outlet::query()->create(array_merge($validated, [
                    'public_id' => (string) Str::uuid(),
                    'company_id' => $companyId,
                    'active_status' => 'active',
                    'status' => 'active',
                    'del_status' => 'Live',
                ]));

                // Grant newly created outlet to company owner/admin memberships
                $adminMemberships = DB::table('tenant_memberships as tm')
                    ->leftJoin('tenant_roles as tr', function ($join): void {
                        $join->on('tr.id', '=', 'tm.role_id')
                            ->on('tr.company_id', '=', 'tm.company_id');
                    })
                    ->where('tm.company_id', $companyId)
                    ->where('tm.state', 'active')
                    ->where(function ($q): void {
                        $q->where('tm.is_owner', true)->orWhere('tr.slug', 'company_admin');
                    })
                    ->pluck('tm.id');

                foreach ($adminMemberships as $membershipId) {
                    DB::table('tenant_membership_outlets')->insertOrIgnore([
                        'company_id' => $companyId,
                        'membership_id' => (int) $membershipId,
                        'outlet_id' => $outlet->id,
                        'created_at' => now(),
                    ]);
                }

                if ($this->tenantContext->membershipId() !== null) {
                    DB::table('tenant_membership_outlets')->insertOrIgnore([
                        'company_id' => $companyId,
                        'membership_id' => $this->tenantContext->membershipId(),
                        'outlet_id' => $outlet->id,
                        'created_at' => now(),
                    ]);
                }

                $this->rbac->recordAudit($actor->id, 'Outlet Created', "Created outlet {$outlet->id}", $outlet->id);

                return $outlet;
            });
        } catch (RuntimeException $e) {
            $code = in_array((int) $e->getCode(), [402, 403], true) ? (int) $e->getCode() : 402;

            return response()->json(['message' => $e->getMessage()], $code);
        }

        return response()->json(['data' => $outlet], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        /** @var Outlet|null $outlet */
        $outlet = Outlet::query()->live()->find($id);
        if ($outlet === null) {
            return response()->json(['message' => 'Outlet not found.'], 404);
        }

        if (! $this->policy->accessModule($actor, 67, 'update', $outlet)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'outlet_name' => ['sometimes', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:50'],
            'has_kitchen' => ['sometimes', 'in:Yes,No'],
        ]);

        $outlet->fill($validated);
        $outlet->save();

        return response()->json(['data' => $outlet]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        /** @var Outlet|null $outlet */
        $outlet = Outlet::query()->live()->find($id);
        if ($outlet === null) {
            return response()->json(['message' => 'Outlet not found.'], 404);
        }

        if (! $this->policy->accessModule($actor, 67, 'delete', $outlet)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $outlet->del_status = 'Deleted';
        $outlet->save();

        return response()->json(['message' => 'Outlet deleted.']);
    }
}
