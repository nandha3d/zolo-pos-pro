<?php

namespace App\Http\Controllers\Web;

use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use App\Domain\Identity\Services\RbacService;
use App\Domain\Identity\Services\TenantContext;
use App\Domain\Orders\Actions\GetPosCatalogAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Web screens & validated CRUD workflows for Food Menus, Categories,
 * Ingredients, Units, Modifiers, Pre-Made Foods, and Promotions.
 */
final class CatalogOperationsController extends Controller
{
    public function __construct(
        private readonly TenantResourcePolicy $policy,
        private readonly TenantContext $context,
        private readonly GetPosCatalogAction $posCatalog,
        private readonly RbacService $rbac,
    ) {}

    public function menus(Request $request): View
    {
        $actor = $this->authorizeModule($request, 234, 'view');
        abort_unless($this->policy->accessModule($actor, 229, 'view'), 403);
        $companyId = $this->context->requireCompanyId();

        $categories = DB::table('tbl_food_menu_categories')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('order_by')
            ->orderBy('category_name')
            ->get(['id', 'category_name']);

        $menus = DB::table('tbl_food_menus as fm')
            ->leftJoin('tbl_food_menu_categories as c', function ($join) use ($companyId): void {
                $join->on('c.id', '=', 'fm.category_id')
                    ->where('c.company_id', '=', $companyId);
            })
            ->where('fm.company_id', $companyId)
            ->where('fm.del_status', 'Live')
            ->orderBy('fm.name')
            ->limit(250)
            ->get(['fm.id', 'fm.code', 'fm.name', 'fm.sale_price', 'fm.product_type', 'fm.veg_item', 'fm.beverage_item', 'c.category_name']);

        return view('catalog.index', [
            'categories' => $categories,
            'categoryOptions' => $categories->pluck('category_name', 'id')->all(),
            'menus' => $menus,
            'canAdd' => $this->policy->accessModule($actor, 234, 'add'),
            'canDelete' => $this->policy->accessModule($actor, 234, 'delete'),
        ]);
    }

    public function storeMenu(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 234, 'add');
        $companyId = $this->context->requireCompanyId();

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:250'],
            'category_id' => ['required', 'integer'],
            'sale_price' => ['required', 'numeric', 'min:0'],
            'product_type' => ['nullable', 'integer', 'in:1,2,3'],
            'veg_item' => ['nullable', 'in:Veg No,Veg Yes'],
            'beverage_item' => ['nullable', 'in:Beverage No,Beverage Yes'],
            'description' => ['nullable', 'string', 'max:200'],
        ]);

        $catExists = DB::table('tbl_food_menu_categories')
            ->where('id', (int) $validated['category_id'])
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->exists();
        abort_unless($catExists, 422);

        DB::transaction(function () use ($validated, $companyId, $actor): void {
            DB::table('tbl_food_menus')->insert([
                'code' => $validated['code'],
                'name' => $validated['name'],
                'category_id' => (int) $validated['category_id'],
                'sale_price' => (float) $validated['sale_price'],
                'sale_price_take_away' => (float) $validated['sale_price'],
                'sale_price_delivery' => (float) $validated['sale_price'],
                'product_type' => (int) ($validated['product_type'] ?? 1),
                'veg_item' => (string) ($validated['veg_item'] ?? 'Veg No'),
                'beverage_item' => (string) ($validated['beverage_item'] ?? 'Beverage No'),
                'description' => (string) ($validated['description'] ?? ''),
                'user_id' => $actor->id,
                'company_id' => $companyId,
                'del_status' => 'Live',
            ]);
            $this->rbac->recordAudit($actor->id, 'Food Menu Created', $validated['name'], $this->context->outletId());
        });

        if ($this->context->outletId() !== null) {
            $this->posCatalog->invalidate($companyId, $this->context->outletId());
        }

        return to_route('catalog')->with('status', 'Food menu item saved.');
    }

    public function archiveMenu(Request $request, int $menu): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 234, 'delete');
        $companyId = $this->context->requireCompanyId();

        $updated = DB::table('tbl_food_menus')
            ->where('id', $menu)
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->update(['del_status' => 'Deleted']);
        abort_if($updated === 0, 404);

        if ($this->context->outletId() !== null) {
            $this->posCatalog->invalidate($companyId, $this->context->outletId());
        }
        $this->rbac->recordAudit($actor->id, 'Food Menu Archived', "Menu #{$menu}", $this->context->outletId());

        return to_route('catalog')->with('status', 'Food menu archived.');
    }

    public function categories(Request $request): View
    {
        $actor = $this->authorizeModule($request, 229, 'view');
        $companyId = $this->context->requireCompanyId();

        $categories = DB::table('tbl_food_menu_categories')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('order_by')
            ->orderBy('id')
            ->get(['id', 'category_name', 'description', 'order_by']);

        return view('catalog.categories', [
            'categories' => $categories,
            'canAdd' => $this->policy->accessModule($actor, 229, 'add'),
        ]);
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 229, 'add');
        $companyId = $this->context->requireCompanyId();

        $validated = $request->validate([
            'category_name' => ['required', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:50'],
            'order_by' => ['nullable', 'integer', 'min:0'],
        ]);

        DB::transaction(function () use ($validated, $companyId, $actor): void {
            DB::table('tbl_food_menu_categories')->insert([
                'category_name' => $validated['category_name'],
                'description' => (string) ($validated['description'] ?? ''),
                'order_by' => (int) ($validated['order_by'] ?? 0),
                'user_id' => $actor->id,
                'company_id' => $companyId,
                'del_status' => 'Live',
            ]);
            $this->rbac->recordAudit($actor->id, 'Menu Category Created', $validated['category_name'], $this->context->outletId());
        });

        if ($this->context->outletId() !== null) {
            $this->posCatalog->invalidate($companyId, $this->context->outletId());
        }

        return to_route('catalog.categories.index')->with('status', 'Category created.');
    }

    public function ingredients(Request $request): View
    {
        $actor = $this->authorizeModule($request, 217, 'view');
        $companyId = $this->context->requireCompanyId();

        $ingredients = DB::table('tbl_ingredients as i')
            ->leftJoin('tbl_ingredient_categories as c', function ($join) use ($companyId): void {
                $join->on('c.id', '=', 'i.category_id')->where('c.company_id', '=', $companyId);
            })
            ->leftJoin('tbl_units as u', function ($join) use ($companyId): void {
                $join->on('u.id', '=', 'i.unit_id')->where('u.company_id', '=', $companyId);
            })
            ->where('i.company_id', $companyId)
            ->where('i.del_status', 'Live')
            ->orderBy('i.name')
            ->limit(250)
            ->get(['i.id', 'i.code', 'i.name', 'i.purchase_price', 'i.alert_quantity', 'c.category_name', 'u.unit_name']);

        $categories = DB::table('tbl_ingredient_categories')
            ->where('company_id', $companyId)->where('del_status', 'Live')->orderBy('category_name')->pluck('category_name', 'id')->all();
        $units = DB::table('tbl_units')
            ->where('company_id', $companyId)->where('del_status', 'Live')->orderBy('unit_name')->pluck('unit_name', 'id')->all();

        return view('catalog.ingredients', [
            'ingredients' => $ingredients,
            'categoryOptions' => $categories,
            'unitOptions' => $units,
            'canAdd' => $this->policy->accessModule($actor, 217, 'add'),
        ]);
    }

    public function storeIngredient(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 217, 'add');
        $companyId = $this->context->requireCompanyId();

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:50'],
            'category_id' => ['nullable', 'integer', Rule::exists('tbl_ingredient_categories', 'id')->where('company_id', $companyId)->where('del_status', 'Live')],
            'unit_id' => ['required', 'integer', Rule::exists('tbl_units', 'id')->where('company_id', $companyId)->where('del_status', 'Live')],
            'purchase_price' => ['required', 'numeric', 'min:0'],
            'alert_quantity' => ['required', 'numeric', 'min:0'],
            'conversion_rate' => ['nullable', 'numeric', 'min:0.001'],
        ]);

        DB::transaction(function () use ($validated, $companyId, $actor): void {
            DB::table('tbl_ingredients')->insert([
                'code' => $validated['code'],
                'name' => $validated['name'],
                'category_id' => isset($validated['category_id']) ? (int) $validated['category_id'] : null,
                'unit_id' => (int) $validated['unit_id'],
                'purchase_unit_id' => (int) $validated['unit_id'],
                'purchase_price' => (float) $validated['purchase_price'],
                'alert_quantity' => (float) $validated['alert_quantity'],
                'conversion_rate' => (float) ($validated['conversion_rate'] ?? 1),
                'consumption_unit_cost' => (float) $validated['purchase_price'],
                'user_id' => $actor->id,
                'company_id' => $companyId,
                'del_status' => 'Live',
            ]);
            $this->rbac->recordAudit($actor->id, 'Ingredient Created', $validated['name'], $this->context->outletId());
        });

        return to_route('catalog.ingredients.index')->with('status', 'Ingredient created.');
    }

    public function units(Request $request): View
    {
        $actor = $this->authorizeModule($request, 212, 'view');
        $companyId = $this->context->requireCompanyId();

        $units = DB::table('tbl_units')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('unit_name')
            ->get(['id', 'unit_name', 'description']);

        return view('catalog.units', [
            'units' => $units,
            'canAdd' => $this->policy->accessModule($actor, 212, 'add'),
        ]);
    }

    public function storeUnit(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 212, 'add');
        $companyId = $this->context->requireCompanyId();

        $validated = $request->validate([
            'unit_name' => ['required', 'string', 'max:10'],
            'description' => ['nullable', 'string', 'max:50'],
        ]);

        DB::table('tbl_units')->insert([
            'unit_name' => $validated['unit_name'],
            'description' => (string) ($validated['description'] ?? ''),
            'company_id' => $companyId,
            'del_status' => 'Live',
        ]);
        $this->rbac->recordAudit($actor->id, 'Unit Created', $validated['unit_name'], $this->context->outletId());

        return to_route('catalog.units.index')->with('status', 'Unit created.');
    }

    public function modifiers(Request $request): View
    {
        $actor = $this->authorizeModule($request, 223, 'view');
        $companyId = $this->context->requireCompanyId();

        $modifiers = DB::table('tbl_modifiers')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('name')
            ->get(['id', 'name', 'price', 'description']);

        return view('catalog.modifiers', [
            'modifiers' => $modifiers,
            'canAdd' => $this->policy->accessModule($actor, 223, 'add'),
        ]);
    }

    public function storeModifier(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 223, 'add');
        $companyId = $this->context->requireCompanyId();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'price' => ['required', 'numeric', 'min:0'],
            'description' => ['nullable', 'string', 'max:300'],
        ]);

        DB::table('tbl_modifiers')->insert([
            'name' => $validated['name'],
            'price' => (float) $validated['price'],
            'description' => (string) ($validated['description'] ?? ''),
            'user_id' => $actor->id,
            'company_id' => $companyId,
            'del_status' => 'Live',
        ]);
        $this->rbac->recordAudit($actor->id, 'Modifier Created', $validated['name'], $this->context->outletId());

        return to_route('catalog.modifiers.index')->with('status', 'Modifier created.');
    }

    public function promotions(Request $request): View
    {
        $actor = $this->authorizeModule($request, 118, 'view');
        $companyId = $this->context->requireCompanyId();

        $promotions = DB::table('tbl_promotions')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderByDesc('id')
            ->get(['id', 'title', 'start_date', 'end_date', 'type', 'discount', 'status']);

        $menus = DB::table('tbl_food_menus')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();

        return view('promotions.index', [
            'promotions' => $promotions,
            'menuOptions' => $menus,
            'canAdd' => $this->policy->accessModule($actor, 118, 'add'),
        ]);
    }

    public function storePromotion(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 118, 'add');
        $companyId = $this->context->requireCompanyId();

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:250'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'type' => ['required', 'integer', 'in:1,2'],
            'food_menu_id' => ['nullable', 'string', 'max:11'],
            'discount' => ['nullable', 'string', 'max:10'],
        ]);

        DB::table('tbl_promotions')->insert(array_merge($validated, [
            'status' => 1,
            'outlet_id' => (int) ($this->context->outletId() ?? 0),
            'user_id' => $actor->id,
            'company_id' => $companyId,
            'del_status' => 'Live',
        ]));
        $this->rbac->recordAudit($actor->id, 'Promotion Created', $validated['title'], $this->context->outletId());

        return to_route('promotions.index')->with('status', 'Promotion saved.');
    }

    private function authorizeModule(Request $request, int $moduleId, string $action): ZoloUser
    {
        $actor = $request->user();
        abort_unless($actor instanceof ZoloUser && $this->policy->accessModule($actor, $moduleId, $action), 403);

        return $actor;
    }
}
