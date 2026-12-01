<?php

namespace App\Http\Controllers\Outlet;

use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use App\Domain\Identity\Services\RbacService;
use App\Domain\Identity\Services\TenantContext;
use App\Domain\Outlet\Models\DiningTable;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class TableController extends Controller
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
        if (! $this->policy->accessModule($actor, 280, 'view')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $query = DiningTable::query()->forCompany((int) $this->tenantContext->companyId())->live();
        if ($this->tenantContext->outletId() !== null) {
            $query->where('outlet_id', $this->tenantContext->outletId());
        }

        return response()->json(['data' => $query->orderBy('id')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 280, 'add')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'area' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:50'],
            'sit_capacity' => ['required', 'string', 'max:50'],
            'position' => ['nullable', 'string', 'max:50'],
            'outlet_id' => ['required', 'integer'],
            'table_type' => ['nullable', 'string', 'max:50'],
        ]);

        if (! $this->rbac->canAccessOutlet($actor, (int) $validated['outlet_id'])) {
            return response()->json(['message' => 'Outlet access denied.'], 403);
        }

        $table = DiningTable::query()->create(array_merge($validated, [
            'user_id' => $actor->id,
            'company_id' => (int) $this->tenantContext->companyId(),
            'del_status' => 'Live',
        ]));

        return response()->json(['data' => $table], 201);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        /** @var DiningTable|null $table */
        $table = DiningTable::query()->withoutGlobalScope('tenant_company')->live()->find($id);
        if ($table === null) {
            return response()->json(['message' => 'Table not found.'], 404);
        }

        if (! $this->policy->accessModule($actor, 280, 'delete', $table)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $table->del_status = 'Deleted';
        $table->save();

        return response()->json(['message' => 'Table deleted.']);
    }
}
