<?php

namespace App\Http\Controllers\Orders;

use App\Domain\Identity\Services\QrTokenService;
use App\Domain\Orders\Actions\GetPosCatalogAction;
use App\Domain\Orders\Actions\SaveRunningOrderAction;
use App\Domain\Orders\Services\PrintJobService;
use App\Domain\Orders\Services\TableAndHoldService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Handles purpose-bound QR self-order, online-order, invoice lookup, reservations,
 * and customer order-status screen with zero PII leakage and zero raw ID enumeration.
 */
final class PublicOrderController extends Controller
{
    public function __construct(
        private readonly QrTokenService $qrTokens,
        private readonly GetPosCatalogAction $catalog,
        private readonly SaveRunningOrderAction $saveRunningOrder,
        private readonly PrintJobService $printJobs,
        private readonly TableAndHoldService $tableHold,
    ) {}

    public function selfOrderEntry(string $token): JsonResponse
    {
        $qr = $this->qrTokens->resolve($token, 'self_order');
        if ($qr === null) {
            return response()->json(['message' => 'Invalid or expired self-order QR token.'], 403);
        }

        $companyId = (int) data_get($qr, 'company_id');
        $outletId = (int) data_get($qr, 'outlet_id');
        $tableId = data_get($qr, 'table_id');

        $catalog = $this->catalog->execute($companyId, $outletId);

        return response()->json([
            'company_id' => $companyId,
            'outlet_id' => $outletId,
            'table_id' => $tableId,
            'categories' => $catalog['categories'],
            'food_menus' => $catalog['food_menus'],
            'modifiers' => $catalog['modifiers'],
        ]);
    }

    public function placeSelfOrder(Request $request, string $token): JsonResponse
    {
        $qr = $this->qrTokens->resolve($token, 'self_order');
        if ($qr === null) {
            return response()->json(['message' => 'Invalid or expired self-order QR token.'], 403);
        }

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.food_menu_id' => ['required', 'integer'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
            'items.*.menu_note' => ['nullable', 'string', 'max:150'],
            'items.*.modifiers' => ['nullable', 'array'],
        ]);

        $validated['order_type'] = 1;
        $validated['table_id'] = (int) (data_get($qr, 'table_id') ?? 0);
        $validated['is_self_order'] = 'Yes';
        $validated['self_order_status'] = 'Pending';

        $res = $this->saveRunningOrder->execute(
            (int) data_get($qr, 'company_id'),
            (int) data_get($qr, 'outlet_id'),
            0,
            $validated
        );

        return response()->json(['data' => $res], 201);
    }

    public function qrInvoice(string $token): JsonResponse
    {
        $qr = $this->qrTokens->resolve($token, 'invoice');
        if ($qr === null) {
            return response()->json(['message' => 'Invalid or expired invoice link.'], 403);
        }

        $payload = $this->printJobs->buildInvoicePayload(
            (int) data_get($qr, 'company_id'),
            (int) data_get($qr, 'sale_id')
        );
        if ($payload === []) {
            return response()->json(['message' => 'Invoice not found.'], 404);
        }

        return response()->json(['data' => $payload]);
    }

    public function orderStatusScreenData(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'min:16', 'max:128'],
        ]);

        $qr = $this->qrTokens->resolve((string) $validated['token'], 'display');
        if ($qr === null) {
            return response()->json(['message' => 'Invalid or expired display token.'], 403);
        }

        $orders = $this->tableHold->getPublicOrderStatus(
            (int) data_get($qr, 'company_id'),
            (int) data_get($qr, 'outlet_id')
        );

        return response()->json(['data' => $orders]);
    }

    public function createReservation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'min:16', 'max:128'],
            'name' => ['required', 'string', 'max:250'],
            'phone' => ['required', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:100'],
            'number_of_guest' => ['required', 'integer', 'min:1', 'max:100'],
            'reservation_date' => ['required', 'date'],
            'reservation_time' => ['required', 'string', 'max:55'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $qr = $this->qrTokens->resolve((string) $validated['token'], 'reservation');
        if ($qr === null) {
            return response()->json(['message' => 'Invalid or expired reservation token.'], 403);
        }

        $id = $this->tableHold->createPublicReservation(
            (int) data_get($qr, 'company_id'),
            (int) data_get($qr, 'outlet_id'),
            $validated
        );

        if ($id === null) {
            return response()->json(['message' => 'Outlet is inactive or unavailable.'], 422);
        }

        return response()->json(['data' => ['reservation_id' => $id]], 201);
    }
}
