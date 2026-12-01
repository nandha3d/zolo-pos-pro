<?php

namespace App\Http\Controllers\Outlet;

use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use App\Domain\Identity\Services\RbacService;
use App\Domain\Identity\Services\TenantContext;
use App\Domain\Outlet\Models\Area;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AreaController extends Controller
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
        if (! $this->policy->accessModule($actor, 275, 'view')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $query = Area::query()->forCompany((int) $this->tenantContext->companyId())->live();
        if ($this->tenantContext->outletId() !== null) {
            $query->where('outlet_id', $this->tenantContext->outletId());
        }

        return response()->json(['data' => $query->orderBy('id')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 275, 'add')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'area_name' => ['required', 'string', 'max:250'],
            'outlet_id' => ['required', 'integer'],
            'description' => ['nullable', 'string', 'max:100'],
        ]);

        if (! $this->rbac->canAccessOutlet($actor, (int) $validated['outlet_id'])) {
            return response()->json(['message' => 'Outlet access denied.'], 403);
        }

        $area = Area::query()->create(array_merge($validated, [
            'company_id' => (int) $this->tenantContext->companyId(),
            'del_status' => 'Live',
        ]));

        return response()->json(['data' => $area], 201);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        /** @var Area|null $area */
        $area = Area::query()->withoutGlobalScope('tenant_company')->live()->find($id);
        if ($area === null) {
            return response()->json(['message' => 'Area not found.'], 404);
        }

        if (! $this->policy->accessModule($actor, 275, 'delete', $area)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $area->del_status = 'Deleted';
        $area->save();

        return response()->json(['message' => 'Area deleted.']);
    }
}
