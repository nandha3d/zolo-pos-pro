<?php

namespace App\Http\Controllers\Outlet;

use App\Domain\Billing\Services\EntitlementService;
use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use App\Domain\Identity\Services\RbacService;
use App\Domain\Identity\Services\TenantContext;
use App\Domain\Outlet\Models\Counter;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

final class CounterController extends Controller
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
        if (! $this->policy->accessModule($actor, 353, 'view')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $query = Counter::query()->live();
        if ($this->tenantContext->outletId() !== null) {
            $query->where('outlet_id', (string) $this->tenantContext->outletId());
        }

        return response()->json(['data' => $query->orderBy('id')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 353, 'add')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:55'],
            'outlet_id' => ['required', 'integer'],
            'invoice_printer_id' => ['nullable', 'integer'],
            'bill_printer_id' => ['nullable', 'integer'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        if (! $this->rbac->canAccessOutlet($actor, (int) $validated['outlet_id'])) {
            return response()->json(['message' => 'Outlet access denied.'], 403);
        }

        $companyId = $this->tenantContext->requireCompanyId();

        try {
            $counter = $this->entitlements->runWithQuotaSlot($companyId, 'registers', fn (): Counter => Counter::query()->create([
                'name' => $validated['name'],
                'outlet_id' => (string) $validated['outlet_id'],
                'invoice_printer_id' => (int) ($validated['invoice_printer_id'] ?? 0),
                'bill_printer_id' => (int) ($validated['bill_printer_id'] ?? 0),
                'description' => $validated['description'] ?? null,
                'added_date' => now()->format('Y-m-d'),
                'user_id' => $actor->id,
                'company_id' => $companyId,
                'del_status' => 'Live',
            ]));
        } catch (RuntimeException $e) {
            $code = in_array((int) $e->getCode(), [402, 403], true) ? (int) $e->getCode() : 402;

            return response()->json(['message' => $e->getMessage()], $code);
        }

        return response()->json(['data' => $counter], 201);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        /** @var Counter|null $counter */
        $counter = Counter::query()->live()->find($id);
        if ($counter === null) {
            return response()->json(['message' => 'Counter not found.'], 404);
        }

        if (! $this->policy->accessModule($actor, 353, 'delete', $counter)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $counter->del_status = 'Deleted';
        $counter->save();

        return response()->json(['message' => 'Counter deleted.']);
    }
}
