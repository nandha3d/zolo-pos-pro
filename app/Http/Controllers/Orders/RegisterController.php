<?php

namespace App\Http\Controllers\Orders;

use App\Domain\Finance\Services\RegisterService;
use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use App\Domain\Identity\Services\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class RegisterController extends Controller
{
    public function __construct(
        private readonly TenantResourcePolicy $policy,
        private readonly TenantContext $tenantContext,
        private readonly RegisterService $registers,
    ) {}

    public function status(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();

        return response()->json([
            'data' => $this->registers->getRegisterSummary(
                (int) $this->tenantContext->companyId(),
                (int) $this->tenantContext->outletId(),
                $actor->id
            ),
        ]);
    }

    public function open(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 73, 'pos_1')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'counter_id' => ['required', 'integer', 'min:1'],
            'opening_balance' => ['required', 'numeric', 'min:0'],
            'opening_details' => ['nullable', 'array'],
        ]);

        $register = $this->registers->openRegister(
            (int) $this->tenantContext->companyId(),
            (int) $this->tenantContext->outletId(),
            $actor->id,
            (int) $validated['counter_id'],
            (string) $validated['opening_balance'],
            $validated['opening_details'] ?? []
        );

        return response()->json(['data' => $register], 201);
    }

    public function close(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 73, 'pos_21')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'closing_balance' => ['nullable', 'numeric', 'min:0'],
        ]);

        $closed = $this->registers->closeRegister(
            (int) $this->tenantContext->companyId(),
            (int) $this->tenantContext->outletId(),
            $actor->id,
            isset($validated['closing_balance']) ? (string) $validated['closing_balance'] : null
        );

        return response()->json(['data' => $closed]);
    }
}
