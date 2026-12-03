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
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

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

    public function index(Request $request): InertiaResponse
    {
        $actor = $this->authorizeModule($request, 129, 'view');
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        $stockRows = $this->stock->getStockReport($companyId, $outletId);
        $categories = DB::table('tbl_ingredient_categories')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('category_name')
            ->pluck('category_name')
            ->all();

        return Inertia::render('Inventory/StockOverview', [
            'heading' => 'Inventory',
            'stockRows' => $stockRows,
            'categories' => $categories,
            'canPurchase' => $this->policy->accessModule($actor, 106, 'add'),
            'canAdjust' => $this->policy->accessModule($actor, 131, 'add'),
        ]);
    }

    public function adjustments(Request $request): InertiaResponse
    {
        $actor = $this->authorizeModule($request, 131, 'view');
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        $rows = DB::table('tbl_inventory_adjustment')
            ->where('outlet_id', $outletId)
            ->where('del_status', 'Live')
            ->orderByDesc('id')
            ->limit(150)
            ->get(['id', 'reference_no', 'date', 'note']);

        $ids = $rows->pluck('id')->all();
        $linesById = [];
        if ($ids !== []) {
            $lines = DB::table('tbl_inventory_adjustment_ingredients as ai')
                ->join('tbl_ingredients as i', function ($join) use ($companyId): void {
                    $join->on('i.id', '=', 'ai.ingredient_id')->where('i.company_id', '=', $companyId);
                })
                ->whereIn('ai.inventory_adjustment_id', $ids)
                ->where('ai.outlet_id', $outletId)
                ->where('ai.del_status', 'Live')
                ->get(['ai.inventory_adjustment_id', 'ai.ingredient_id', 'ai.consumption_amount', 'ai.consumption_status', 'i.name as ingredient_name']);

            foreach ($lines as $line) {
                $linesById[(int) $line->inventory_adjustment_id][] = [
                    'ingredient_id' => (int) $line->ingredient_id,
                    'ingredient_name' => (string) $line->ingredient_name,
                    'consumption_amount' => (float) $line->consumption_amount,
                    'consumption_status' => (string) $line->consumption_status,
                ];
            }
        }

        return Inertia::render('Inventory/Adjustments', [
            'heading' => 'Stock Adjustments',
            'adjustments' => $rows->values()->all(),
            'linesById' => $linesById,
            'ingredientOptions' => $this->ingredientOptions($companyId),
            'canAdd' => $this->policy->accessModule($actor, 131, 'add'),
            'canDelete' => $this->policy->accessModule($actor, 131, 'delete'),
        ]);
    }

    public function storeAdjustment(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 131, 'add');
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        if (is_array($request->input('items'))) {
            $validated = $request->validate([
                'date' => ['nullable', 'date'],
                'note' => ['nullable', 'string', 'max:200'],
                'items' => ['required', 'array', 'min:1'],
                'items.*.ingredient_id' => ['required', 'integer'],
                'items.*.consumption_amount' => ['required', 'numeric', 'min:0.001'],
                'items.*.consumption_status' => ['required', 'in:Plus,Minus'],
            ]);
            $items = array_map(static fn (array $item): array => [
                'ingredient_id' => (int) $item['ingredient_id'],
                'consumption_amount' => (float) $item['consumption_amount'],
                'consumption_status' => (string) $item['consumption_status'],
            ], $validated['items']);
        } else {
            $validated = $request->validate([
                'date' => ['nullable', 'date'],
                'ingredient_id' => ['required', 'integer'],
                'consumption_amount' => ['required', 'numeric', 'min:0.001'],
                'consumption_status' => ['required', 'in:Plus,Minus'],
                'note' => ['nullable', 'string', 'max:200'],
            ]);
            $items = [[
                'ingredient_id' => (int) $validated['ingredient_id'],
                'consumption_amount' => (float) $validated['consumption_amount'],
                'consumption_status' => (string) $validated['consumption_status'],
            ]];
        }

        $this->stock->createAdjustment($companyId, $outletId, $actor->id, [
            'date' => $validated['date'] ?? now()->format('Y-m-d'),
            'note' => $validated['note'] ?? '',
            'items' => $items,
        ]);
        $this->rbac->recordAudit($actor->id, 'Inventory Adjustment', 'Adjusted stock', $outletId);

        return to_route('inventory.adjustments.index')->with('status', 'Stock adjustment saved.');
    }

    public function archiveAdjustment(Request $request, int $adjustment): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 131, 'delete');
        $this->stock->archiveAdjustment(
            $this->context->requireCompanyId(),
            $this->context->requireOutletId(),
            $actor->id,
            $adjustment
        );

        return to_route('inventory.adjustments.index')->with('status', 'Stock adjustment archived.');
    }

    public function wastes(Request $request): InertiaResponse
    {
        $actor = $this->authorizeModule($request, 137, 'view');
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        $rows = DB::table('tbl_wastes')
            ->where('outlet_id', $outletId)
            ->where('del_status', 'Live')
            ->orderByDesc('id')
            ->limit(150)
            ->get(['id', 'reference_no', 'date', 'total_loss', 'note']);

        $ids = $rows->pluck('id')->all();
        $linesById = [];
        if ($ids !== []) {
            $lines = DB::table('tbl_waste_ingredients as wi')
                ->join('tbl_ingredients as i', function ($join) use ($companyId): void {
                    $join->on('i.id', '=', 'wi.ingredient_id')->where('i.company_id', '=', $companyId);
                })
                ->whereIn('wi.waste_id', $ids)
                ->where('wi.outlet_id', $outletId)
                ->where('wi.del_status', 'Live')
                ->get(['wi.waste_id', 'wi.ingredient_id', 'wi.waste_amount', 'wi.loss_amount', 'i.name as ingredient_name']);

            foreach ($lines as $line) {
                $linesById[(int) $line->waste_id][] = [
                    'ingredient_id' => (int) $line->ingredient_id,
                    'ingredient_name' => (string) $line->ingredient_name,
                    'waste_amount' => (float) $line->waste_amount,
                    'loss_amount' => (float) $line->loss_amount,
                ];
            }
        }

        return Inertia::render('Inventory/Wastes', [
            'heading' => 'Waste Ledger',
            'wastes' => $rows->values()->all(),
            'linesById' => $linesById,
            'ingredientOptions' => $this->ingredientOptions($companyId),
            'canAdd' => $this->policy->accessModule($actor, 137, 'add'),
            'canDelete' => $this->policy->accessModule($actor, 137, 'delete'),
        ]);
    }

    public function storeWaste(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 137, 'add');
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        if (is_array($request->input('items'))) {
            $validated = $request->validate([
                'date' => ['nullable', 'date'],
                'note' => ['nullable', 'string', 'max:200'],
                'items' => ['required', 'array', 'min:1'],
                'items.*.ingredient_id' => ['required', 'integer'],
                'items.*.waste_amount' => ['required', 'numeric', 'min:0.001'],
            ]);
            $items = array_map(static fn (array $item): array => [
                'ingredient_id' => (int) $item['ingredient_id'],
                'waste_amount' => (float) $item['waste_amount'],
            ], $validated['items']);
        } else {
            $validated = $request->validate([
                'date' => ['nullable', 'date'],
                'ingredient_id' => ['required', 'integer'],
                'waste_amount' => ['required', 'numeric', 'min:0.001'],
                'note' => ['nullable', 'string', 'max:200'],
            ]);
            $items = [[
                'ingredient_id' => (int) $validated['ingredient_id'],
                'waste_amount' => (float) $validated['waste_amount'],
            ]];
        }

        $this->stock->createWaste($companyId, $outletId, $actor->id, [
            'date' => $validated['date'] ?? now()->format('Y-m-d'),
            'note' => $validated['note'] ?? '',
            'items' => $items,
        ]);
        $this->rbac->recordAudit($actor->id, 'Waste Recorded', 'Recorded stock waste', $outletId);

        return to_route('inventory.wastes.index')->with('status', 'Waste recorded.');
    }

    public function archiveWaste(Request $request, int $waste): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 137, 'delete');
        $this->stock->archiveWaste(
            $this->context->requireCompanyId(),
            $this->context->requireOutletId(),
            $actor->id,
            $waste
        );

        return to_route('inventory.wastes.index')->with('status', 'Waste entry archived.');
    }

    public function transfers(Request $request): InertiaResponse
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
            ->limit(150)
            ->get(['t.id', 't.reference_no', 't.date', 't.received_date', 't.status', 't.from_outlet_id', 't.to_outlet_id', 't.note_for_sender', 'fo.outlet_name as from_outlet', 'to.outlet_name as to_outlet']);

        $ids = $transfers->pluck('id')->all();
        $linesById = [];
        if ($ids !== []) {
            $lines = DB::table('tbl_transfer_ingredients as ti')
                ->join('tbl_ingredients as i', function ($join) use ($companyId): void {
                    $join->on('i.id', '=', 'ti.ingredient_id')->where('i.company_id', '=', $companyId);
                })
                ->whereIn('ti.transfer_id', $ids)
                ->where('ti.del_status', 'Live')
                ->get(['ti.transfer_id', 'ti.ingredient_id', 'ti.quantity_amount', 'ti.total_cost', 'i.name as ingredient_name']);

            foreach ($lines as $line) {
                $linesById[(int) $line->transfer_id][] = [
                    'ingredient_id' => (int) $line->ingredient_id,
                    'ingredient_name' => (string) $line->ingredient_name,
                    'quantity_amount' => (float) $line->quantity_amount,
                    'total_cost' => (float) $line->total_cost,
                ];
            }
        }

        $outlets = DB::table('tbl_outlets')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('outlet_name')
            ->get(['id', 'outlet_name'])
            ->map(static fn (object $row): array => ['id' => (string) $row->id, 'name' => (string) $row->outlet_name])
            ->values()
            ->all();

        return Inertia::render('Inventory/Transfers', [
            'heading' => 'Outlet Transfers',
            'transfers' => $transfers->values()->all(),
            'linesById' => $linesById,
            'outletId' => $outletId,
            'outletOptions' => $outlets,
            'ingredientOptions' => $this->ingredientOptions($companyId),
            'canAdd' => $this->policy->accessModule($actor, 112, 'add'),
            'canEdit' => $this->policy->accessModule($actor, 112, 'update'),
            'canDelete' => $this->policy->accessModule($actor, 112, 'delete'),
        ]);
    }

    public function storeTransfer(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 112, 'add');
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        if (is_array($request->input('items'))) {
            $validated = $request->validate([
                'date' => ['nullable', 'date'],
                'to_outlet_id' => ['required', 'integer'],
                'note' => ['nullable', 'string', 'max:300'],
                'items' => ['required', 'array', 'min:1'],
                'items.*.ingredient_id' => ['required', 'integer'],
                'items.*.quantity_amount' => ['required', 'numeric', 'min:0.001'],
            ]);
            $items = array_map(static fn (array $item): array => [
                'ingredient_id' => (int) $item['ingredient_id'],
                'quantity_amount' => (float) $item['quantity_amount'],
            ], $validated['items']);
        } else {
            $validated = $request->validate([
                'date' => ['nullable', 'date'],
                'to_outlet_id' => ['required', 'integer'],
                'ingredient_id' => ['required', 'integer'],
                'quantity_amount' => ['required', 'numeric', 'min:0.001'],
                'note' => ['nullable', 'string', 'max:300'],
            ]);
            $items = [[
                'ingredient_id' => (int) $validated['ingredient_id'],
                'quantity_amount' => (float) $validated['quantity_amount'],
            ]];
        }

        $this->stock->dispatchTransfer($companyId, $outletId, $actor->id, [
            'date' => $validated['date'] ?? now()->format('Y-m-d'),
            'to_outlet_id' => (int) $validated['to_outlet_id'],
            'note' => $validated['note'] ?? '',
            'items' => $items,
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

    public function archiveTransfer(Request $request, int $transfer): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 112, 'delete');
        $this->stock->archiveTransfer(
            $this->context->requireCompanyId(),
            $this->context->requireOutletId(),
            $actor->id,
            $transfer
        );

        return to_route('inventory.transfers.index')->with('status', 'Transfer archived.');
    }

    public function productions(Request $request): InertiaResponse
    {
        $actor = $this->authorizeModule($request, 340, 'view');
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        $rows = DB::table('tbl_production')
            ->where('outlet_id', $outletId)
            ->where('del_status', 'Live')
            ->orderByDesc('id')
            ->limit(150)
            ->get(['id', 'reference_no', 'date', 'status']);

        $ids = $rows->pluck('id')->all();
        $linesById = [];
        if ($ids !== []) {
            $lines = DB::table('tbl_production_ingredients as pi')
                ->join('tbl_ingredients as i', function ($join) use ($companyId): void {
                    $join->on('i.id', '=', 'pi.ingredient_id')->where('i.company_id', '=', $companyId);
                })
                ->whereIn('pi.production_id', $ids)
                ->where('pi.outlet_id', $outletId)
                ->where('pi.del_status', 'Live')
                ->get(['pi.production_id', 'pi.ingredient_id', 'pi.quantity_amount', 'i.name as ingredient_name']);

            foreach ($lines as $line) {
                $linesById[(int) $line->production_id][] = [
                    'ingredient_id' => (int) $line->ingredient_id,
                    'ingredient_name' => (string) $line->ingredient_name,
                    'quantity_amount' => (float) $line->quantity_amount,
                ];
            }
        }

        return Inertia::render('Inventory/Productions', [
            'heading' => 'Pre-Made Productions',
            'productions' => $rows->values()->all(),
            'linesById' => $linesById,
            'ingredientOptions' => $this->ingredientOptions($companyId),
            'canAdd' => $this->policy->accessModule($actor, 340, 'add'),
            'canDelete' => $this->policy->accessModule($actor, 340, 'delete'),
        ]);
    }

    public function storeProduction(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 340, 'add');
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        if (is_array($request->input('items'))) {
            $validated = $request->validate([
                'date' => ['nullable', 'date'],
                'items' => ['required', 'array', 'min:1'],
                'items.*.ingredient_id' => ['required', 'integer'],
                'items.*.quantity_amount' => ['required', 'numeric', 'min:0.001'],
            ]);
            $items = array_map(static fn (array $item): array => [
                'ingredient_id' => (int) $item['ingredient_id'],
                'quantity_amount' => (float) $item['quantity_amount'],
            ], $validated['items']);
        } else {
            $validated = $request->validate([
                'date' => ['nullable', 'date'],
                'ingredient_id' => ['required', 'integer'],
                'quantity_amount' => ['required', 'numeric', 'min:0.001'],
            ]);
            $items = [[
                'ingredient_id' => (int) $validated['ingredient_id'],
                'quantity_amount' => (float) $validated['quantity_amount'],
            ]];
        }

        $this->stock->createProduction($companyId, $outletId, $actor->id, [
            'date' => $validated['date'] ?? now()->format('Y-m-d'),
            'items' => $items,
        ]);
        $this->rbac->recordAudit($actor->id, 'Production Created', 'Recorded pre-made production', $outletId);

        return to_route('inventory.productions.index')->with('status', 'Production saved.');
    }

    public function archiveProduction(Request $request, int $production): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 340, 'delete');
        $this->stock->archiveProduction(
            $this->context->requireCompanyId(),
            $this->context->requireOutletId(),
            $actor->id,
            $production
        );

        return to_route('inventory.productions.index')->with('status', 'Production batch archived.');
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    private function ingredientOptions(int $companyId): array
    {
        return DB::table('tbl_ingredients')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(static fn (object $row): array => ['id' => (string) $row->id, 'name' => (string) $row->name])
            ->values()
            ->all();
    }

    private function authorizeModule(Request $request, int $moduleId, string $action): ZoloUser
    {
        $actor = $request->user();
        abort_unless($actor instanceof ZoloUser && $this->policy->accessModule($actor, $moduleId, $action), 403);

        return $actor;
    }
}
