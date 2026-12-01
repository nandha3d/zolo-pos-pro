<?php

namespace App\Http\Controllers\Kitchen;

use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use App\Domain\Identity\Services\TenantContext;
use App\Domain\Kitchen\Services\KitchenService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class KitchenController extends Controller
{
    public function __construct(
        private readonly TenantResourcePolicy $policy,
        private readonly TenantContext $tenantContext,
        private readonly KitchenService $kitchen,
    ) {}

    public function orders(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 98, 'view')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $kitchenId = $request->query('kitchen_id');

        return response()->json([
            'data' => $this->kitchen->getKitchenOrders(
                (int) $this->tenantContext->companyId(),
                (int) $this->tenantContext->outletId(),
                is_numeric($kitchenId) ? (int) $kitchenId : null
            ),
        ]);
    }

    public function updateItemStatus(Request $request, int $detailId): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 98, 'update')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'cooking_status' => ['required', 'in:New,In Progress,Done'],
        ]);

        $updated = $this->kitchen->updateItemCookingStatus(
            (int) $this->tenantContext->companyId(),
            (int) $this->tenantContext->outletId(),
            $detailId,
            $validated['cooking_status']
        );

        return response()->json(['data' => $updated]);
    }

    public function cancelOrder(Request $request, int $kitchenSaleId): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 73, 'pos_2')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate(['reason' => ['required', 'string', 'max:250']]);
        $this->kitchen->cancelRunningOrder(
            (int) $this->tenantContext->companyId(),
            (int) $this->tenantContext->outletId(),
            $actor->id,
            $kitchenSaleId,
            $validated['reason']
        );

        return response()->json(['message' => 'Order cancelled.']);
    }
}
