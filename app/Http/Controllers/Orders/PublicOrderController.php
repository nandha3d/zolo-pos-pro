<?php

namespace App\Http\Controllers\Orders;

use App\Domain\Identity\Services\QrTokenService;
use App\Domain\Orders\Actions\GetPosCatalogAction;
use App\Domain\Orders\Actions\SaveRunningOrderAction;
use App\Domain\Orders\Services\PrintJobService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Handles scoped QR self-order, online-order, invoice lookup, reservations,
 * and customer order-status screen with zero PII leakage.
 */
final class PublicOrderController extends Controller
{
    public function __construct(
        private readonly QrTokenService $qrTokens,
        private readonly GetPosCatalogAction $catalog,
        private readonly SaveRunningOrderAction $saveRunningOrder,
        private readonly PrintJobService $printJobs,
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
            'company_id' => ['required', 'integer'],
            'outlet_id' => ['required', 'integer'],
        ]);

        $orders = DB::table('tbl_kitchen_sales')
            ->where('company_id', (int) $validated['company_id'])
            ->where('outlet_id', (int) $validated['outlet_id'])
            ->where('del_status', 'Live')
            ->orderByDesc('id')
            ->limit(30)
            ->get(['sale_no', 'token_number', 'status', 'order_status', 'order_type']);

        return response()->json(['data' => $orders]);
    }

    public function createReservation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'company_id' => ['required', 'integer', 'exists:tbl_companies,id'],
            'outlet_id' => ['required', 'integer', 'exists:tbl_outlets,id'],
            'name' => ['required', 'string', 'max:250'],
            'phone' => ['required', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:100'],
            'number_of_guest' => ['required', 'integer', 'min:1', 'max:100'],
            'reservation_date' => ['required', 'date'],
            'reservation_time' => ['required', 'string', 'max:55'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $outletValid = DB::table('tbl_outlets')
            ->where('id', (int) $validated['outlet_id'])
            ->where('company_id', (int) $validated['company_id'])
            ->where('del_status', 'Live')
            ->exists();

        if (! $outletValid) {
            return response()->json(['message' => 'Outlet does not belong to company.'], 422);
        }

        $id = (int) DB::table('tbl_reservations')->insertGetId([
            'company_id' => (int) $validated['company_id'],
            'outlet_id' => (int) $validated['outlet_id'],
            'name' => $validated['name'],
            'phone' => $validated['phone'],
            'email' => $validated['email'] ?? null,
            'number_of_guest' => (int) $validated['number_of_guest'],
            'reservation_date' => $validated['reservation_date'],
            'reservation_time' => $validated['reservation_time'],
            'notes' => $validated['notes'] ?? null,
            'status' => 'Pending',
            'del_status' => 'Live',
        ]);

        return response()->json(['data' => ['reservation_id' => $id]], 201);
    }
}
