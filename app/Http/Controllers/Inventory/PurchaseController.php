<?php

namespace App\Http\Controllers\Inventory;

use App\Domain\Finance\Services\SupplierService;
use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use App\Domain\Identity\Services\TenantContext;
use App\Domain\Inventory\Repositories\PurchaseRepository;
use App\Domain\Inventory\Services\InventoryStockService;
use App\Http\Controllers\Controller;
use App\Http\Requests\CreatePurchaseRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

final class PurchaseController extends Controller
{
    public function __construct(
        private readonly TenantResourcePolicy $policy,
        private readonly TenantContext $context,
        private readonly PurchaseRepository $purchases,
        private readonly SupplierService $suppliers,
        private readonly InventoryStockService $stock,
    ) {}

    public function index(Request $request): View|JsonResponse
    {
        $actor = $this->authorizeAction($request, 'view');
        $purchases = $this->purchases->purchases()->orderByDesc('p.date')->orderByDesc('p.id')->paginate(25);

        return $request->is('api/*')
            ? response()->json($purchases)
            : view('purchases.index', [
                'purchases' => $purchases,
                'canAdd' => $this->policy->accessModule($actor, 106, 'add'),
                'canViewDetails' => $this->policy->accessModule($actor, 106, 'view_details'),
            ]);
    }

    public function create(Request $request): View
    {
        $this->authorizeAction($request, 'add');
        $companyId = $this->context->requireCompanyId();
        $oldItems = $request->old('items');
        $items = [];
        if (is_array($oldItems)) {
            foreach (array_slice($oldItems, 0, 250) as $item) {
                $items[] = is_array($item) ? array_filter($item, 'is_scalar') : [];
            }
        }

        return view('purchases.create', [
            'suppliers' => $this->suppliers->active()->orderBy('name')->pluck('name', 'id')->all(),
            'ingredients' => DB::table('tbl_ingredients')->where('company_id', $companyId)
                ->where('del_status', 'Live')->orderBy('name')->pluck('name', 'id')->all(),
            'paymentMethods' => DB::table('tbl_payment_methods')->where('company_id', $companyId)
                ->where('del_status', 'Live')->orderBy('order_by')->pluck('name', 'id')->all(),
            'operationId' => (string) Str::uuid(),
            'items' => $items ?: [[]],
        ]);
    }

    public function show(Request $request, int $purchase): View|JsonResponse
    {
        $this->authorizeAction($request, 'view_details');
        $record = $this->purchases->purchases()->where('p.id', $purchase)->first();
        abort_if($record === null, 404);

        $items = $this->purchases->items($purchase);

        return $request->is('api/*')
            ? response()->json(['data' => $record, 'items' => $items])
            : view('purchases.show', ['purchase' => $record, 'items' => $items]);
    }

    public function store(CreatePurchaseRequest $request): RedirectResponse|JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        $payload = $request->safe()->except('client_operation_id');
        $operation = $request->header('X-Idempotency-Key') ?? $request->input('client_operation_id');
        abort_unless(is_string($operation) && trim($operation) !== '', 422);
        $id = $this->stock->createPurchase(
            $this->context->requireCompanyId(),
            $this->context->requireOutletId(),
            $actor->id,
            $payload,
            substr(trim($operation), 0, 128),
        );

        if ($request->is('api/*')) {
            return response()->json(['data' => ['purchase_id' => $id]], 201);
        }

        if ($this->policy->accessModule($actor, 106, 'view_details')) {
            return to_route('purchases.show', $id)->with('status', 'Purchase recorded.');
        }

        return to_route('purchases.create')->with('status', 'Purchase recorded.');
    }

    private function authorizeAction(Request $request, string $action): ZoloUser
    {
        $actor = $request->user();
        abort_unless($actor instanceof ZoloUser && $this->policy->accessModule($actor, 106, $action), 403);

        return $actor;
    }
}
