<?php

namespace App\Http\Controllers\Outlet;

use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use App\Domain\Identity\Services\RbacService;
use App\Domain\Identity\Services\TenantContext;
use App\Domain\Outlet\Models\Outlet;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class OutletController extends Controller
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
        if (! $this->policy->accessModule($actor, 67, 'view')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $query = Outlet::query()->forCompany((int) $this->tenantContext->companyId())->live();
        if (! $actor->isAdmin()) {
            $query->whereIn('id', $actor->assignedOutletIds());
        }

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

        $outlet = Outlet::query()->create(array_merge($validated, [
            'company_id' => (int) $this->tenantContext->companyId(),
            'active_status' => 'active',
            'del_status' => 'Live',
        ]));

        $this->rbac->recordAudit($actor->id, 'Outlet Created', "Created outlet {$outlet->id}", $outlet->id);

        return response()->json(['data' => $outlet], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        /** @var Outlet|null $outlet */
        $outlet = Outlet::query()->withoutGlobalScope('tenant_company')->live()->find($id);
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
        $outlet = Outlet::query()->withoutGlobalScope('tenant_company')->live()->find($id);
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
