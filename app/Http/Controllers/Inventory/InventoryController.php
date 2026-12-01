<?php

namespace App\Http\Controllers\Inventory;

use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use App\Domain\Identity\Services\TenantContext;
use App\Domain\Inventory\Services\InventoryStockService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class InventoryController extends Controller
{
    public function __construct(
        private readonly TenantResourcePolicy $policy,
        private readonly TenantContext $tenantContext,
        private readonly InventoryStockService $stock,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 129, 'view')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $ingId = $request->query('ingredient_id');

        return response()->json([
            'data' => $this->stock->getStockReport(
                (int) $this->tenantContext->companyId(),
                (int) $this->tenantContext->outletId(),
                is_numeric($ingId) ? (int) $ingId : null
            ),
        ]);
    }

    public function storePurchase(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 106, 'add')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'supplier_id' => ['required', 'integer'],
            'date' => ['nullable', 'date'],
            'paid' => ['nullable', 'numeric', 'min:0'],
            'other' => ['nullable', 'numeric', 'min:0'],
            'note' => ['nullable', 'string', 'max:200'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.ingredient_id' => ['required', 'integer'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.quantity_amount' => ['required', 'numeric', 'min:0.001'],
        ]);

        $id = $this->stock->createPurchase(
            (int) $this->tenantContext->companyId(),
            (int) $this->tenantContext->outletId(),
            $actor->id,
            $validated
        );

        return response()->json(['data' => ['purchase_id' => $id]], 201);
    }

    public function storeProduction(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 340, 'add')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'date' => ['nullable', 'date'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.ingredient_id' => ['required', 'integer'],
            'items.*.quantity_amount' => ['required', 'numeric', 'min:0.001'],
        ]);

        $id = $this->stock->createProduction(
            (int) $this->tenantContext->companyId(),
            (int) $this->tenantContext->outletId(),
            $actor->id,
            $validated
        );

        return response()->json(['data' => ['production_id' => $id]], 201);
    }

    public function dispatchTransfer(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 112, 'add')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'to_outlet_id' => ['required', 'integer'],
            'date' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:300'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.ingredient_id' => ['required', 'integer'],
            'items.*.quantity_amount' => ['required', 'numeric', 'min:0.001'],
        ]);

        $id = $this->stock->dispatchTransfer(
            (int) $this->tenantContext->companyId(),
            (int) $this->tenantContext->outletId(),
            $actor->id,
            $validated
        );

        return response()->json(['data' => ['transfer_id' => $id]], 201);
    }

    public function receiveTransfer(Request $request, int $transferId): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 112, 'update')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'decision' => ['required', 'in:accept,reject'],
            'items' => ['nullable', 'array'],
            'items.*.ingredient_id' => ['required_with:items', 'integer'],
            'items.*.quantity_amount' => ['required_with:items', 'numeric', 'min:0'],
        ]);

        $transfer = $this->stock->receiveTransfer(
            (int) $this->tenantContext->companyId(),
            (int) $this->tenantContext->outletId(),
            $transferId,
            $validated['decision'],
            $validated['items'] ?? []
        );

        return response()->json(['data' => $transfer]);
    }

    public function storeWaste(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 137, 'add')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'date' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:200'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.ingredient_id' => ['required', 'integer'],
            'items.*.waste_amount' => ['required', 'numeric', 'min:0.001'],
        ]);

        $id = $this->stock->createWaste(
            (int) $this->tenantContext->companyId(),
            (int) $this->tenantContext->outletId(),
            $actor->id,
            $validated
        );

        return response()->json(['data' => ['waste_id' => $id]], 201);
    }

    public function storeAdjustment(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 131, 'add')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'date' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:200'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.ingredient_id' => ['required', 'integer'],
            'items.*.consumption_amount' => ['required', 'numeric', 'min:0.001'],
            'items.*.consumption_status' => ['required', 'in:Plus,Minus'],
        ]);

        $id = $this->stock->createAdjustment(
            (int) $this->tenantContext->companyId(),
            (int) $this->tenantContext->outletId(),
            $actor->id,
            $validated
        );

        return response()->json(['data' => ['adjustment_id' => $id]], 201);
    }
}
