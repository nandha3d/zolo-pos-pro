<?php

namespace App\Http\Controllers\Kitchen;

use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Services\RbacService;
use App\Domain\Identity\Services\TenantContext;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Authenticated, outlet-scoped replacement for legacy unauthenticated IR_api endpoints.
 */
final class WaiterApiController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly RbacService $rbac,
    ) {}

    public function loginCheck(Request $request, AuthController $auth): JsonResponse
    {
        return $auth->login($request);
    }

    public function getNotifications(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        $outletId = (int) $this->tenantContext->outletId();

        $notifications = DB::table('tbl_notifications AS n')
            ->leftJoin('tbl_kitchen_sales AS s', 's.id', '=', 'n.sale_id')
            ->where('n.outlet_id', $outletId)
            ->when(! $actor->isAdmin(), fn ($q) => $q->where('n.waiter_id', $actor->id))
            ->orderBy('n.id')
            ->select('n.*', 's.sale_no')
            ->get();

        return response()->json($notifications);
    }

    public function collectNotification(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        $validated = $request->validate(['notification_id' => ['required', 'integer']]);

        $query = DB::table('tbl_notifications')
            ->where('id', (int) $validated['notification_id'])
            ->where('outlet_id', (int) $this->tenantContext->outletId());
        if (! $actor->isAdmin()) {
            $query->where('waiter_id', $actor->id);
        }
        $query->delete();

        return response()->json(['status' => 'Success']);
    }

    public function pushNotificationStatusChange(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        $validated = $request->validate(['notification_id' => ['required', 'integer']]);

        $query = DB::table('tbl_notifications')
            ->where('id', (int) $validated['notification_id'])
            ->where('outlet_id', (int) $this->tenantContext->outletId());
        if (! $actor->isAdmin()) {
            $query->where('waiter_id', $actor->id);
        }
        $query->update(['push_status' => 2]);

        return response()->json(['status' => 'Success']);
    }

    public function getOutletName(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        $validated = $request->validate(['outlet_id' => ['required', 'integer']]);
        $outletId = (int) $validated['outlet_id'];

        if (! $this->rbac->canAccessOutlet($actor, $outletId)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return response()->json(DB::table('tbl_outlets')->where('id', $outletId)->first());
    }
}
