<?php

namespace App\Http\Controllers\Web;

use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use App\Domain\Identity\Services\RbacService;
use App\Domain\Identity\Services\TenantContext;
use App\Domain\Inventory\Services\InventoryStockService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Web screens & mutations for Inventory Stock, Adjustments, Wastes,
 * Inter-Outlet Transfers, and Pre-Made Productions.
 */
final class InventoryOperationsController extends Controller
{
    public function __construct(
        private readonly TenantResourcePolicy $policy,
        private readonly TenantContext $context,
        private readonly InventoryStockService $stock,
        private readonly RbacService $rbac,
    ) {}

    public function index(Request $request): View
    {
        $this->authorizeModule($request, 129, 'view');
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        $stockRows = $this->stock->getStockReport($companyId, $outletId);

        return view('inventory.index', [
            'stockRows' => $stockRows,
            'ingredients' => DB::table('tbl_ingredients')
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->orderBy('name')
                ->limit(150)
                ->get(['id', 'code', 'name', 'purchase_price', 'alert_quantity']),
        ]);
    }

    public function adjustments(Request $request): View
    {
        $actor = $this->authorizeModule($request, 131, 'view');
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        $rows = DB::table('tbl_inventory_adjustment')
            ->where('outlet_id', $outletId)
            ->where('del_status', 'Live')
            ->orderByDesc('id')
            ->limit(100)
            ->get(['id', 'reference_no', 'date', 'note']);

        return view('inventory.adjustments', [
            'adjustments' => $rows,
            'ingredientOptions' => $this->ingredientOptions($companyId),
            'canAdd' => $this->policy->accessModule($actor, 131, 'add'),
        ]);
    }

    public function storeAdjustment(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 131, 'add');
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        $validated = $request->validate([
            'ingredient_id' => ['required', 'integer'],
            'consumption_amount' => ['required', 'numeric', 'min:0.001'],
            'consumption_status' => ['required', 'in:Plus,Minus'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        $this->stock->createAdjustment($companyId, $outletId, $actor->id, [
            'note' => $validated['note'] ?? '',
            'items' => [[
                'ingredient_id' => (int) $validated['ingredient_id'],
                'consumption_amount' => (float) $validated['consumption_amount'],
                'consumption_status' => $validated['consumption_status'],
            ]],
        ]);
        $this->rbac->recordAudit($actor->id, 'Inventory Adjustment', 'Adjusted stock', $outletId);

        return to_route('inventory.adjustments.index')->with('status', 'Stock adjustment saved.');
    }

    public function wastes(Request $request): View
    {
        $actor = $this->authorizeModule($request, 137, 'view');
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        $rows = DB::table('tbl_wastes')
            ->where('outlet_id', $outletId)
            ->where('del_status', 'Live')
            ->orderByDesc('id')
            ->limit(100)
            ->get(['id', 'reference_no', 'date', 'total_loss', 'note']);

        return view('inventory.wastes', [
            'wastes' => $rows,
            'ingredientOptions' => $this->ingredientOptions($companyId),
            'canAdd' => $this->policy->accessModule($actor, 137, 'add'),
        ]);
    }

    public function storeWaste(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 137, 'add');
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        $validated = $request->validate([
            'ingredient_id' => ['required', 'integer'],
            'waste_amount' => ['required', 'numeric', 'min:0.001'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        $this->stock->createWaste($companyId, $outletId, $actor->id, [
            'note' => $validated['note'] ?? '',
            'items' => [[
                'ingredient_id' => (int) $validated['ingredient_id'],
                'waste_amount' => (float) $validated['waste_amount'],
            ]],
        ]);
        $this->rbac->recordAudit($actor->id, 'Waste Recorded', 'Recorded stock waste', $outletId);

        return to_route('inventory.wastes.index')->with('status', 'Waste recorded.');
    }

    public function transfers(Request $request): View
    {
        $actor = $this->authorizeModule($request, 112, 'view');
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        $transfers = DB::table('tbl_transfer as t')
            ->leftJoin('tbl_outlets as fo', 'fo.id', '=', 't.from_outlet_id')
            ->leftJoin('tbl_outlets as to', 'to.id', '=', 't.to_outlet_id')
            ->where(function ($q) use ($outletId): void {
                $q->where('t.from_outlet_id', $outletId)->orWhere('t.to_outlet_id', $outletId);
            })
            ->where('t.del_status', 'Live')
            ->orderByDesc('t.id')
            ->limit(100)
            ->get(['t.id', 't.reference_no', 't.date', 't.status', 't.to_outlet_id', 'fo.outlet_name as from_outlet', 'to.outlet_name as to_outlet']);

        $outlets = DB::table('tbl_outlets')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->pluck('outlet_name', 'id')
            ->all();

        return view('inventory.transfers', [
            'transfers' => $transfers,
            'outletId' => $outletId,
            'outletOptions' => $outlets,
            'ingredientOptions' => $this->ingredientOptions($companyId),
            'canAdd' => $this->policy->accessModule($actor, 112, 'add'),
        ]);
    }

    public function storeTransfer(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 112, 'add');
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        $validated = $request->validate([
            'to_outlet_id' => ['required', 'integer'],
            'ingredient_id' => ['required', 'integer'],
            'quantity_amount' => ['required', 'numeric', 'min:0.001'],
            'note' => ['nullable', 'string', 'max:300'],
        ]);

        $this->stock->dispatchTransfer($companyId, $outletId, $actor->id, [
            'to_outlet_id' => (int) $validated['to_outlet_id'],
            'note' => $validated['note'] ?? '',
            'items' => [[
                'ingredient_id' => (int) $validated['ingredient_id'],
                'quantity_amount' => (float) $validated['quantity_amount'],
            ]],
        ]);
        $this->rbac->recordAudit($actor->id, 'Transfer Dispatched', 'Dispatched stock transfer', $outletId);

        return to_route('inventory.transfers.index')->with('status', 'Transfer dispatched.');
    }

    public function receiveTransfer(Request $request, int $transfer): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 112, 'update');
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        $validated = $request->validate(['decision' => ['required', 'in:accept,reject']]);
        $this->stock->receiveTransfer($companyId, $outletId, $transfer, $validated['decision']);
        $this->rbac->recordAudit($actor->id, 'Transfer Finalized', "Transfer #{$transfer} {$validated['decision']}", $outletId);

        return to_route('inventory.transfers.index')->with('status', 'Transfer updated.');
    }

    public function productions(Request $request): View
    {
        $actor = $this->authorizeModule($request, 340, 'view');
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        $rows = DB::table('tbl_production')
            ->where('outlet_id', $outletId)
            ->where('del_status', 'Live')
            ->orderByDesc('id')
            ->limit(100)
            ->get(['id', 'reference_no', 'date', 'status']);

        return view('inventory.productions', [
            'productions' => $rows,
            'ingredientOptions' => $this->ingredientOptions($companyId),
            'canAdd' => $this->policy->accessModule($actor, 340, 'add'),
        ]);
    }

    public function storeProduction(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 340, 'add');
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        $validated = $request->validate([
            'ingredient_id' => ['required', 'integer'],
            'quantity_amount' => ['required', 'numeric', 'min:0.001'],
        ]);

        $this->stock->createProduction($companyId, $outletId, $actor->id, [
            'items' => [[
                'ingredient_id' => (int) $validated['ingredient_id'],
                'quantity_amount' => (float) $validated['quantity_amount'],
            ]],
        ]);
        $this->rbac->recordAudit($actor->id, 'Production Created', 'Recorded pre-made production', $outletId);

        return to_route('inventory.productions.index')->with('status', 'Production saved.');
    }

    /**
     * @return array<int, string>
     */
    private function ingredientOptions(int $companyId): array
    {
        return DB::table('tbl_ingredients')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    private function authorizeModule(Request $request, int $moduleId, string $action): ZoloUser
    {
        $actor = $request->user();
        abort_unless($actor instanceof ZoloUser && $this->policy->accessModule($actor, $moduleId, $action), 403);

        return $actor;
    }
}
