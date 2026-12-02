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
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final class PurchaseController extends Controller
{
    public function __construct(
        private readonly TenantResourcePolicy $policy,
        private readonly TenantContext $context,
        private readonly PurchaseRepository $purchases,
        private readonly SupplierService $suppliers,
        private readonly InventoryStockService $stock,
    ) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        $actor = $this->authorizeAction($request, 'view');
        $purchases = $this->purchases->purchases()->orderByDesc('p.date')->orderByDesc('p.id')->paginate(25);

        return $request->is('api/*')
            ? response()->json($purchases)
            : Inertia::render('Purchases/Index', [
                'sectionHeading' => 'Purchase History',
                'purchases' => array_values($purchases->items()),
                'links' => $purchases->linkCollection()->all(),
                'canAdd' => $this->policy->accessModule($actor, 106, 'add'),
                'canViewDetails' => $this->policy->accessModule($actor, 106, 'view_details'),
            ]);
    }

    public function create(Request $request): InertiaResponse
    {
        $this->authorizeAction($request, 'add');
        $companyId = $this->context->requireCompanyId();
        $oldItems = $request->old('items');
        $items = [];
        if (is_array($oldItems)) {
            foreach (array_slice($oldItems, 0, 250) as $item) {
                if (is_array($item)) {
                    $items[] = [
                        'ingredient_id' => (string) ($item['ingredient_id'] ?? ''),
                        'quantity_amount' => (string) ($item['quantity_amount'] ?? ''),
                        'unit_price' => (string) ($item['unit_price'] ?? ''),
                    ];
                }
            }
        }

        return Inertia::render('Purchases/Create', [
            'heading' => 'Record purchase',
            'suppliers' => $this->suppliers->active()->orderBy('name')->get(['id', 'name'])
                ->map(static fn (object $row): array => ['id' => (string) $row->id, 'name' => (string) $row->name])
                ->values()->all(),
            'ingredients' => DB::table('tbl_ingredients')->where('company_id', $companyId)
                ->where('del_status', 'Live')->orderBy('name')->get(['id', 'name'])
                ->map(static fn (object $row): array => ['id' => (string) $row->id, 'name' => (string) $row->name])
                ->values()->all(),
            'paymentMethods' => DB::table('tbl_payment_methods')->where('company_id', $companyId)
                ->where('del_status', 'Live')->orderBy('order_by')->get(['id', 'name'])
                ->map(static fn (object $row): array => ['id' => (string) $row->id, 'name' => (string) $row->name])
                ->values()->all(),
            'operationId' => (string) Str::uuid(),
            'initialItems' => $items !== [] ? $items : [['ingredient_id' => '', 'quantity_amount' => '', 'unit_price' => '']],
        ]);
    }

    public function show(Request $request, int $purchase): InertiaResponse|JsonResponse
    {
        $this->authorizeAction($request, 'view_details');
        $record = $this->purchases->purchases()->where('p.id', $purchase)->first();
        abort_if($record === null, 404);

        $items = $this->purchases->items($purchase);

        return $request->is('api/*')
            ? response()->json(['data' => $record, 'items' => $items])
            : Inertia::render('Purchases/Show', [
                'purchase' => $record,
                'items' => $items->values()->all(),
            ]);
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
