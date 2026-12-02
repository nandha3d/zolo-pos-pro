<?php

namespace App\Http\Controllers\Finance;

use App\Domain\Finance\Services\SupplierService;
use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use App\Http\Controllers\Controller;
use App\Http\Requests\SaveSupplierRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final class SupplierController extends Controller
{
    public function __construct(
        private readonly SupplierService $suppliers,
        private readonly TenantResourcePolicy $policy,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        $actor = $this->authorizeAction($request, 'view');
        $paginator = $this->suppliers->active()->orderBy('name')->orderBy('id')->paginate(25);

        return Inertia::render('Suppliers/Index', [
            'suppliers' => $paginator->items(),
            'links' => $paginator->linkCollection()->all(),
            'canAdd' => $this->policy->accessModule($actor, 244, 'add'),
            'canEdit' => $this->policy->accessModule($actor, 244, 'update'),
        ]);
    }

    public function create(Request $request): InertiaResponse
    {
        $this->authorizeAction($request, 'add');

        return Inertia::render('Suppliers/Form', ['supplier' => null]);
    }

    public function show(Request $request, int $supplier): InertiaResponse|JsonResponse
    {
        $actor = $this->authorizeAction($request, 'view');
        $record = $this->suppliers->find($supplier);

        return $request->is('api/*')
            ? response()->json(['data' => $record])
            : Inertia::render('Suppliers/Show', [
                'supplier' => $record,
                'canEdit' => $this->policy->accessModule($actor, 244, 'update'),
                'canArchive' => $this->policy->accessModule($actor, 244, 'delete'),
            ]);
    }

    public function edit(Request $request, int $supplier): InertiaResponse
    {
        $this->authorizeAction($request, 'update');

        return Inertia::render('Suppliers/Form', ['supplier' => $this->suppliers->find($supplier)]);
    }

    public function store(SaveSupplierRequest $request): RedirectResponse|JsonResponse
    {
        $actor = $this->authorizeAction($request, 'add');
        $id = $this->suppliers->save($actor->id, $request->validated());

        return $request->is('api/*')
            ? response()->json(['data' => ['supplier_id' => $id]], 201)
            : to_route('suppliers.index')->with('status', 'Supplier created.');
    }

    public function update(SaveSupplierRequest $request, int $supplier): RedirectResponse|JsonResponse
    {
        $actor = $this->authorizeAction($request, 'update');
        $this->suppliers->save($actor->id, $request->validated(), $supplier);

        return $request->is('api/*')
            ? response()->json(['data' => ['supplier_id' => $supplier]])
            : to_route('suppliers.index')->with('status', 'Supplier updated.');
    }

    public function archive(Request $request, int $supplier): RedirectResponse|JsonResponse
    {
        $actor = $this->authorizeAction($request, 'delete');
        $this->suppliers->archive($actor->id, $supplier);

        return $request->is('api/*')
            ? response()->json(null, 204)
            : to_route('suppliers.index')->with('status', 'Supplier archived.');
    }

    private function authorizeAction(Request $request, string $action): ZoloUser
    {
        $actor = $request->user();
        abort_unless($actor instanceof ZoloUser && $this->policy->accessModule($actor, 244, $action), 403);

        return $actor;
    }
}
