<?php

namespace App\Http\Controllers\Orders;

use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use App\Domain\Identity\Services\QrTokenService;
use App\Domain\Identity\Services\TenantContext;
use App\Domain\Orders\Actions\FinalizeSaleAction;
use App\Domain\Orders\Actions\GetPosCatalogAction;
use App\Domain\Orders\Actions\RefundSaleAction;
use App\Domain\Orders\Actions\SaveRunningOrderAction;
use App\Domain\Orders\Services\OrderSyncService;
use App\Domain\Orders\Services\PrintJobService;
use App\Domain\Orders\Services\TableAndHoldService;
use App\Http\Controllers\Controller;
use App\Infrastructure\Legacy\ZatcaAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PosController extends Controller
{
    public function __construct(
        private readonly TenantResourcePolicy $policy,
        private readonly TenantContext $tenantContext,
        private readonly GetPosCatalogAction $catalog,
        private readonly SaveRunningOrderAction $saveRunningOrder,
        private readonly FinalizeSaleAction $finalizeSale,
        private readonly RefundSaleAction $refundSale,
        private readonly TableAndHoldService $tableHold,
        private readonly PrintJobService $printJobs,
        private readonly OrderSyncService $sync,
        private readonly ZatcaAdapter $zatca,
        private readonly QrTokenService $qrTokens,
    ) {}

    public function catalog(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 73, 'pos_1')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return response()->json([
            'data' => $this->catalog->execute((int) $this->tenantContext->companyId(), (int) $this->tenantContext->outletId()),
        ]);
    }

    public function saveRunningOrder(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 73, 'pos_1')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'kitchen_sale_id' => ['nullable', 'integer'],
            'expected_revision' => ['nullable', 'integer'],
            'customer_id' => ['nullable', 'integer'],
            'waiter_id' => ['nullable', 'integer'],
            'table_id' => ['nullable', 'integer'],
            'counter_id' => ['nullable', 'integer'],
            'order_type' => ['required', 'integer', 'in:1,2,3'],
            'sub_total_discount_value' => ['nullable', 'string', 'max:20'],
            'sub_total_discount_type' => ['nullable', 'in:fixed,percentage'],
            'delivery_charge' => ['nullable', 'string', 'max:20'],
            'tips_amount' => ['nullable', 'string', 'max:20'],
            'client_total_payable' => ['nullable', 'numeric'],
            'client_operation_id' => ['nullable', 'string', 'max:128'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.food_menu_id' => ['required', 'integer'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
            'items.*.menu_discount_value' => ['nullable', 'string', 'max:20'],
            'items.*.discount_type' => ['nullable', 'in:plain,fixed,percentage'],
            'items.*.menu_note' => ['nullable', 'string', 'max:150'],
            'items.*.modifiers' => ['nullable', 'array'],
        ]);

        $res = $this->saveRunningOrder->execute(
            (int) $this->tenantContext->companyId(),
            (int) $this->tenantContext->outletId(),
            $actor->id,
            $validated
        );

        return response()->json(['data' => $res], 201);
    }

    public function finalizeSale(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 73, 'pos_11')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'kitchen_sale_id' => ['nullable', 'integer'],
            'customer_id' => ['nullable', 'integer'],
            'waiter_id' => ['nullable', 'integer'],
            'table_id' => ['nullable', 'integer'],
            'counter_id' => ['nullable', 'integer'],
            'order_type' => ['required', 'integer', 'in:1,2,3'],
            'sub_total_discount_value' => ['nullable', 'string', 'max:20'],
            'sub_total_discount_type' => ['nullable', 'in:fixed,percentage'],
            'delivery_charge' => ['nullable', 'string', 'max:20'],
            'tips_amount' => ['nullable', 'string', 'max:20'],
            'given_amount' => ['nullable', 'numeric', 'min:0'],
            'client_total_payable' => ['nullable', 'numeric'],
            'require_open_register' => ['nullable', 'boolean'],
            'client_operation_id' => ['nullable', 'string', 'max:128'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.food_menu_id' => ['required', 'integer'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
            'items.*.menu_discount_value' => ['nullable', 'string', 'max:20'],
            'items.*.discount_type' => ['nullable', 'in:plain,fixed,percentage'],
            'items.*.modifiers' => ['nullable', 'array'],
            'payments' => ['nullable', 'array'],
            'payments.*.payment_id' => ['required_with:payments', 'integer'],
            'payments.*.payment_name' => ['nullable', 'string', 'max:100'],
            'payments.*.amount' => ['required_with:payments', 'numeric', 'min:0'],
        ]);

        $res = $this->finalizeSale->execute(
            (int) $this->tenantContext->companyId(),
            (int) $this->tenantContext->outletId(),
            $actor->id,
            $validated
        );

        return response()->json(['data' => $res], 201);
    }

    public function refund(Request $request, int $saleId): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 123, 'refund')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'payment_method_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'max:250'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sale_detail_id' => ['required', 'integer'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
        ]);

        $res = $this->refundSale->refund(
            (int) $this->tenantContext->companyId(),
            (int) $this->tenantContext->outletId(),
            $actor->id,
            $saleId,
            $validated['items'],
            (int) $validated['payment_method_id'],
            $validated['reason']
        );

        return response()->json(['data' => $res]);
    }

    public function voidSale(Request $request, int $saleId): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 123, 'delete')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate(['reason' => ['required', 'string', 'max:250']]);
        $this->refundSale->voidSale(
            (int) $this->tenantContext->companyId(),
            (int) $this->tenantContext->outletId(),
            $actor->id,
            $saleId,
            $validated['reason']
        );

        return response()->json(['message' => 'Sale voided.']);
    }

    public function createHold(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 73, 'pos_1')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'customer_id' => ['nullable', 'integer'],
            'table_id' => ['nullable', 'integer'],
            'order_type' => ['required', 'integer', 'in:1,2,3'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.food_menu_id' => ['required', 'integer'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
        ]);

        return response()->json([
            'data' => $this->tableHold->createHold((int) $this->tenantContext->companyId(), (int) $this->tenantContext->outletId(), $actor->id, $validated),
        ], 201);
    }

    public function moveTable(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 73, 'pos_3')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'kitchen_sale_id' => ['required', 'integer'],
            'target_table_id' => ['required', 'integer'],
        ]);

        $this->tableHold->moveTable(
            (int) $this->tenantContext->companyId(),
            (int) $this->tenantContext->outletId(),
            (int) $validated['kitchen_sale_id'],
            (int) $validated['target_table_id']
        );

        return response()->json(['message' => 'Table moved.']);
    }

    public function mergeOrders(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 73, 'pos_3')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'target_order_id' => ['required', 'integer'],
            'source_order_ids' => ['required', 'array', 'min:1'],
            'source_order_ids.*' => ['integer'],
        ]);

        $merged = $this->tableHold->mergeOrders(
            (int) $this->tenantContext->companyId(),
            (int) $this->tenantContext->outletId(),
            $actor->id,
            (int) $validated['target_order_id'],
            $validated['source_order_ids']
        );

        return response()->json(['data' => $merged]);
    }

    public function splitOrder(Request $request, int $sourceOrderId): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 73, 'pos_3')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'detail_ids' => ['required', 'array', 'min:1'],
            'detail_ids.*' => ['integer'],
        ]);

        $newId = $this->tableHold->splitOrder(
            (int) $this->tenantContext->companyId(),
            (int) $this->tenantContext->outletId(),
            $actor->id,
            $sourceOrderId,
            $validated['detail_ids']
        );

        return response()->json(['data' => ['new_kitchen_sale_id' => $newId]], 201);
    }

    public function invoice(Request $request, int $saleId): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 123, 'view_invoice')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $payload = $this->printJobs->buildInvoicePayload((int) $this->tenantContext->companyId(), $saleId);
        if ($payload === []) {
            return response()->json(['message' => 'Sale not found.'], 404);
        }

        return response()->json(['data' => $payload]);
    }

    public function reprint(Request $request, int $saleId): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 73, 'pos_12')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate(['reason' => ['required', 'string', 'max:250']]);
        $companyId = (int) $this->tenantContext->companyId();
        $outletId = (int) $this->tenantContext->outletId();

        $payload = $this->printJobs->buildInvoicePayload($companyId, $saleId);
        if ($payload === []) {
            return response()->json(['message' => 'Sale not found.'], 404);
        }

        $jobId = $this->printJobs->enqueue($companyId, $outletId, 'invoice', $saleId, null, 1, $payload, $actor->id, $validated['reason']);

        return response()->json(['data' => ['print_job_id' => $jobId]], 201);
    }

    public function pullRunningOrders(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 73, 'pos_1')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return response()->json([
            'data' => $this->sync->pullRunningOrders((int) $this->tenantContext->companyId(), (int) $this->tenantContext->outletId()),
        ]);
    }

    public function offlineSyncBatch(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 73, 'pos_11')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'device_id' => ['required', 'string', 'max:64'],
            'operations' => ['required', 'array', 'min:1', 'max:50'],
            'operations.*.operation_id' => ['required', 'string', 'max:128'],
            'operations.*.action' => ['required', 'in:finalize_sale,save_running_order'],
            'operations.*.payload' => ['required', 'array'],
        ]);
        if (in_array('save_running_order', array_column($validated['operations'], 'action'), true)) {
            abort_unless($this->policy->accessModule($actor, 73, 'pos_1'), 403);
        }

        $results = $this->sync->replayOfflineBatch(
            (int) $this->tenantContext->companyId(),
            (int) $this->tenantContext->outletId(),
            $actor->id,
            $validated['device_id'],
            $validated['operations']
        );

        return response()->json(['results' => $results]);
    }

    public function submitZatca(Request $request, int $saleId): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 123, 'view_invoice')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return response()->json([
            'data' => $this->zatca->submitToZatca($saleId, (int) $this->tenantContext->companyId()),
        ]);
    }

    public function listReservations(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 73, 'pos_1')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $rows = $this->tableHold->listReservations(
            $this->tenantContext->requireCompanyId(),
            $this->tenantContext->requireOutletId()
        );

        return response()->json(['data' => $rows]);
    }

    public function issueQrToken(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 73, 'pos_1')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'scope_type' => ['required', 'in:self_order,invoice,display,reservation'],
            'table_id' => ['nullable', 'integer', 'min:1'],
            'sale_id' => ['nullable', 'integer', 'min:1'],
            'ttl_minutes' => ['nullable', 'integer', 'min:1', 'max:10080'],
        ]);

        $token = $this->qrTokens->issue(
            $validated['scope_type'],
            $this->tenantContext->requireCompanyId(),
            $this->tenantContext->requireOutletId(),
            $validated['table_id'] ?? null,
            $validated['sale_id'] ?? null,
            $validated['ttl_minutes'] ?? null
        );

        return response()->json(['data' => ['token' => $token, 'scope_type' => $validated['scope_type']]], 201);
    }

    public function revokeQrToken(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 73, 'pos_1')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'token' => ['required', 'string', 'min:16', 'max:128'],
        ]);

        $this->qrTokens->revoke($validated['token']);

        return response()->json(['message' => 'Token revoked.']);
    }
}
