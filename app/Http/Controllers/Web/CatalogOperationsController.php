<?php

namespace App\Http\Controllers\Web;

use App\Domain\Catalog\Services\CatalogManagementService;
use App\Domain\Catalog\Services\ExcelImportService;
use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use App\Domain\Identity\Services\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Inertia/React screens & shared-service CRUD workflows for Food Menus,
 * Categories, Ingredients, Ingredient Categories, Units, Modifiers,
 * Pre-Made Foods, and Promotions.
 */
final class CatalogOperationsController extends Controller
{
    public function __construct(
        private readonly TenantResourcePolicy $policy,
        private readonly TenantContext $context,
        private readonly CatalogManagementService $catalogService,
        private readonly ExcelImportService $excel,
    ) {}

    public function menus(Request $request): InertiaResponse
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
            ->get([
                'fm.id',
                'fm.code',
                'fm.name',
                'fm.alternative_name',
                'fm.category_id',
                'fm.sale_price',
                'fm.sale_price_take_away',
                'fm.sale_price_delivery',
                'fm.product_type',
                'fm.veg_item',
                'fm.beverage_item',
                'fm.bar_item',
                'fm.description',
                'fm.loyalty_point',
                'c.category_name',
            ]);

        $menuIds = $menus->pluck('id')->all();
        $recipesByMenu = [];
        $modifiersByMenu = [];
        if ($menuIds !== []) {
            $recipeRows = DB::table('tbl_food_menus_ingredients as fmi')
                ->join('tbl_ingredients as i', function ($join) use ($companyId): void {
                    $join->on('i.id', '=', 'fmi.ingredient_id')->where('i.company_id', '=', $companyId);
                })
                ->where('fmi.company_id', $companyId)
                ->where('fmi.del_status', 'Live')
                ->whereIn('fmi.food_menu_id', $menuIds)
                ->get(['fmi.food_menu_id', 'fmi.ingredient_id', 'fmi.consumption', 'i.name as ingredient_name']);

            foreach ($recipeRows as $r) {
                $recipesByMenu[(int) $r->food_menu_id][] = [
                    'ingredient_id' => (string) $r->ingredient_id,
                    'ingredient_name' => (string) $r->ingredient_name,
                    'consumption' => (string) $r->consumption,
                ];
            }

            $modRows = DB::table('tbl_food_menus_modifiers')
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->whereIn('food_menu_id', $menuIds)
                ->get(['food_menu_id', 'modifier_id']);

            foreach ($modRows as $m) {
                $modifiersByMenu[(int) $m->food_menu_id][] = (int) $m->modifier_id;
            }
        }

        $ingredients = DB::table('tbl_ingredients')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('name')
            ->get(['id', 'name', 'code'])
            ->map(static fn (object $row): array => ['id' => (string) $row->id, 'name' => "{$row->name} ({$row->code})"])
            ->values()->all();

        $modifiers = DB::table('tbl_modifiers')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('name')
            ->get(['id', 'name', 'price'])
            ->map(static fn (object $row): array => ['id' => (int) $row->id, 'name' => (string) $row->name, 'price' => (string) $row->price])
            ->values()->all();

        $currency = (string) (DB::table('tbl_companies')->where('id', $companyId)->value('currency') ?? '₹');

        return Inertia::render('Catalog/Menus', [
            'heading' => 'Food Menus',
            'currency' => $currency,
            'categories' => $categories->map(static fn (object $c): array => ['id' => (string) $c->id, 'name' => (string) $c->category_name])->values()->all(),
            'menus' => $menus->values()->all(),
            'recipesByMenu' => $recipesByMenu,
            'modifiersByMenu' => $modifiersByMenu,
            'ingredientOptions' => $ingredients,
            'modifierOptions' => $modifiers,
            'canAdd' => $this->policy->accessModule($actor, 234, 'add'),
            'canEdit' => $this->policy->accessModule($actor, 234, 'update'),
            'canDelete' => $this->policy->accessModule($actor, 234, 'delete'),
            'canUpload' => $this->policy->accessModule($actor, 234, 'upload_food_menu'),
        ]);
    }

    public function storeMenu(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 234, 'add');
        $companyId = $this->context->requireCompanyId();

        $validated = $this->validateMenuInput($request);
        $this->catalogService->createFoodMenu($companyId, $this->context->outletId(), $actor->id, $validated);

        return to_route('catalog')->with('status', 'Food menu item saved.');
    }

    public function updateMenu(Request $request, int $menu): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 234, 'update');
        $companyId = $this->context->requireCompanyId();

        $validated = $this->validateMenuInput($request);
        $this->catalogService->updateFoodMenu($companyId, $this->context->outletId(), $actor->id, $menu, $validated);

        return to_route('catalog')->with('status', 'Food menu item updated.');
    }

    public function updateMenuRecipe(Request $request, int $menu): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 234, 'update');
        $companyId = $this->context->requireCompanyId();

        $validated = $request->validate([
            'ingredients' => ['required', 'array', 'min:1'],
            'ingredients.*.ingredient_id' => ['required', 'integer'],
            'ingredients.*.consumption' => ['required', 'numeric', 'min:0.001'],
        ]);

        $this->catalogService->updateRecipe($companyId, $this->context->outletId(), $actor->id, $menu, $validated['ingredients']);

        return to_route('catalog')->with('status', 'Food menu recipe updated.');
    }

    public function syncMenuModifiers(Request $request, int $menu): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 234, 'assign_modifier');
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        $validated = $request->validate([
            'modifier_ids' => ['nullable', 'array'],
            'modifier_ids.*' => ['integer'],
        ]);

        $this->catalogService->syncMenuModifiers($companyId, $outletId, $actor->id, $menu, $validated['modifier_ids'] ?? []);

        return to_route('catalog')->with('status', 'Modifiers assigned.');
    }

    public function importMenus(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 234, 'upload_food_menu');
        $companyId = $this->context->requireCompanyId();

        $validated = $request->validate(['file' => ['required', 'file']]);
        $result = $this->excel->importFoodMenus($validated['file'], $companyId, $actor->id);
        $this->catalogService->invalidateCompanyOutlets($companyId);

        return to_route('catalog')->with('status', "Imported {$result['imported']} food menus.");
    }

    public function archiveMenu(Request $request, int $menu): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 234, 'delete');
        $companyId = $this->context->requireCompanyId();

        $this->catalogService->archiveFoodMenu($companyId, $this->context->outletId(), $actor->id, $menu);

        return to_route('catalog')->with('status', 'Food menu archived.');
    }

    public function categories(Request $request): InertiaResponse
    {
        $actor = $this->authorizeModule($request, 229, 'view');
        $companyId = $this->context->requireCompanyId();

        $categories = DB::table('tbl_food_menu_categories')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('order_by')
            ->orderBy('id')
            ->get(['id', 'category_name', 'description', 'order_by']);

        return Inertia::render('Catalog/Categories', [
            'heading' => 'Menu Categories',
            'categories' => $categories->values()->all(),
            'canAdd' => $this->policy->accessModule($actor, 229, 'add'),
            'canEdit' => $this->policy->accessModule($actor, 229, 'update'),
            'canDelete' => $this->policy->accessModule($actor, 229, 'delete'),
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

        $this->catalogService->createMenuCategory($companyId, $this->context->outletId(), $actor->id, $validated);

        return to_route('catalog.categories.index')->with('status', 'Category created.');
    }

    public function updateCategory(Request $request, int $category): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 229, 'update');
        $companyId = $this->context->requireCompanyId();

        $validated = $request->validate([
            'category_name' => ['required', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:50'],
            'order_by' => ['nullable', 'integer', 'min:0'],
        ]);

        $this->catalogService->updateMenuCategory($companyId, $this->context->outletId(), $actor->id, $category, $validated);

        return to_route('catalog.categories.index')->with('status', 'Category updated.');
    }

    public function archiveCategory(Request $request, int $category): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 229, 'delete');
        $companyId = $this->context->requireCompanyId();

        $this->catalogService->archiveMenuCategory($companyId, $this->context->outletId(), $actor->id, $category);

        return to_route('catalog.categories.index')->with('status', 'Category archived.');
    }

    public function ingredients(Request $request): InertiaResponse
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
            ->get([
                'i.id',
                'i.code',
                'i.name',
                'i.category_id',
                'i.unit_id',
                'i.purchase_unit_id',
                'i.conversion_rate',
                'i.purchase_price',
                'i.alert_quantity',
                'i.ing_type',
                'c.category_name',
                'u.unit_name',
            ]);

        $categories = DB::table('tbl_ingredient_categories')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('category_name')
            ->get(['id', 'category_name', 'description']);

        $units = DB::table('tbl_units')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('unit_name')
            ->get(['id', 'unit_name']);

        return Inertia::render('Catalog/Ingredients', [
            'heading' => 'Ingredients',
            'ingredients' => $ingredients->values()->all(),
            'ingredientCategories' => $categories->values()->all(),
            'categoryOptions' => $categories->map(static fn (object $c): array => ['id' => (string) $c->id, 'name' => (string) $c->category_name])->values()->all(),
            'unitOptions' => $units->map(static fn (object $u): array => ['id' => (string) $u->id, 'name' => (string) $u->unit_name])->values()->all(),
            'canAdd' => $this->policy->accessModule($actor, 217, 'add'),
            'canEdit' => $this->policy->accessModule($actor, 217, 'update'),
            'canDelete' => $this->policy->accessModule($actor, 217, 'delete'),
            'canManageCategories' => $this->policy->accessModule($actor, 207, 'add'),
            'canUpload' => $this->policy->accessModule($actor, 217, 'upload_ingredient'),
        ]);
    }

    public function storeIngredient(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 217, 'add');
        $companyId = $this->context->requireCompanyId();

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:50'],
            'category_id' => ['required', 'integer'],
            'unit_id' => ['required', 'integer'],
            'purchase_unit_id' => ['nullable', 'integer'],
            'conversion_rate' => ['nullable', 'numeric', 'min:0.001'],
            'purchase_price' => ['required', 'numeric', 'min:0'],
            'alert_quantity' => ['nullable', 'numeric', 'min:0'],
        ]);

        $this->catalogService->saveIngredient($companyId, $this->context->outletId(), $actor->id, $validated);

        return to_route('catalog.ingredients.index')->with('status', 'Ingredient saved.');
    }

    public function updateIngredient(Request $request, int $ingredient): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 217, 'update');
        $companyId = $this->context->requireCompanyId();

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:50'],
            'category_id' => ['required', 'integer'],
            'unit_id' => ['required', 'integer'],
            'purchase_unit_id' => ['nullable', 'integer'],
            'conversion_rate' => ['nullable', 'numeric', 'min:0.001'],
            'purchase_price' => ['required', 'numeric', 'min:0'],
            'alert_quantity' => ['nullable', 'numeric', 'min:0'],
        ]);

        $this->catalogService->saveIngredient($companyId, $this->context->outletId(), $actor->id, $validated, $ingredient);

        return to_route('catalog.ingredients.index')->with('status', 'Ingredient updated.');
    }

    public function archiveIngredient(Request $request, int $ingredient): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 217, 'delete');
        $this->catalogService->archiveIngredient($this->context->requireCompanyId(), $this->context->outletId(), $actor->id, $ingredient);

        return to_route('catalog.ingredients.index')->with('status', 'Ingredient archived.');
    }

    public function importIngredients(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 217, 'upload_ingredient');
        $validated = $request->validate(['file' => ['required', 'file']]);
        $result = $this->excel->importIngredients($validated['file'], $this->context->requireCompanyId(), $actor->id);

        return to_route('catalog.ingredients.index')->with('status', "Imported {$result['imported']} ingredients.");
    }

    public function storeIngredientCategory(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 207, 'add');
        $validated = $request->validate([
            'category_name' => ['required', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:50'],
        ]);
        $this->catalogService->saveIngredientCategory($this->context->requireCompanyId(), $this->context->outletId(), $actor->id, $validated);

        return to_route('catalog.ingredients.index')->with('status', 'Ingredient category saved.');
    }

    public function updateIngredientCategory(Request $request, int $category): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 207, 'update');
        $validated = $request->validate([
            'category_name' => ['required', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:50'],
        ]);
        $this->catalogService->saveIngredientCategory($this->context->requireCompanyId(), $this->context->outletId(), $actor->id, $validated, $category);

        return to_route('catalog.ingredients.index')->with('status', 'Ingredient category updated.');
    }

    public function archiveIngredientCategory(Request $request, int $category): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 207, 'delete');
        $this->catalogService->archiveIngredientCategory($this->context->requireCompanyId(), $this->context->outletId(), $actor->id, $category);

        return to_route('catalog.ingredients.index')->with('status', 'Ingredient category archived.');
    }

    public function units(Request $request): InertiaResponse
    {
        $actor = $this->authorizeModule($request, 212, 'view');
        $companyId = $this->context->requireCompanyId();

        $units = DB::table('tbl_units')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('unit_name')
            ->get(['id', 'unit_name', 'description']);

        return Inertia::render('Catalog/Units', [
            'heading' => 'Units',
            'units' => $units->values()->all(),
            'canAdd' => $this->policy->accessModule($actor, 212, 'add'),
            'canEdit' => $this->policy->accessModule($actor, 212, 'update'),
            'canDelete' => $this->policy->accessModule($actor, 212, 'delete'),
        ]);
    }

    public function storeUnit(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 212, 'add');
        $validated = $request->validate([
            'unit_name' => ['required', 'string', 'max:10'],
            'description' => ['nullable', 'string', 'max:50'],
        ]);
        $this->catalogService->saveUnit($this->context->requireCompanyId(), $this->context->outletId(), $actor->id, $validated);

        return to_route('catalog.units.index')->with('status', 'Unit created.');
    }

    public function updateUnit(Request $request, int $unit): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 212, 'update');
        $validated = $request->validate([
            'unit_name' => ['required', 'string', 'max:10'],
            'description' => ['nullable', 'string', 'max:50'],
        ]);
        $this->catalogService->saveUnit($this->context->requireCompanyId(), $this->context->outletId(), $actor->id, $validated, $unit);

        return to_route('catalog.units.index')->with('status', 'Unit updated.');
    }

    public function archiveUnit(Request $request, int $unit): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 212, 'delete');
        $this->catalogService->archiveUnit($this->context->requireCompanyId(), $this->context->outletId(), $actor->id, $unit);

        return to_route('catalog.units.index')->with('status', 'Unit archived.');
    }

    public function modifiers(Request $request): InertiaResponse
    {
        $actor = $this->authorizeModule($request, 223, 'view');
        $companyId = $this->context->requireCompanyId();

        $modifiers = DB::table('tbl_modifiers')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('name')
            ->get(['id', 'name', 'price', 'description']);

        return Inertia::render('Catalog/Modifiers', [
            'heading' => 'Modifiers',
            'modifiers' => $modifiers->values()->all(),
            'canAdd' => $this->policy->accessModule($actor, 223, 'add'),
            'canEdit' => $this->policy->accessModule($actor, 223, 'update'),
            'canDelete' => $this->policy->accessModule($actor, 223, 'delete'),
        ]);
    }

    public function storeModifier(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 223, 'add');
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'price' => ['required', 'numeric', 'min:0'],
            'description' => ['nullable', 'string', 'max:300'],
        ]);
        $this->catalogService->saveModifier($this->context->requireCompanyId(), $this->context->outletId(), $actor->id, $validated);

        return to_route('catalog.modifiers.index')->with('status', 'Modifier created.');
    }

    public function updateModifier(Request $request, int $modifier): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 223, 'update');
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'price' => ['required', 'numeric', 'min:0'],
            'description' => ['nullable', 'string', 'max:300'],
        ]);
        $this->catalogService->saveModifier($this->context->requireCompanyId(), $this->context->outletId(), $actor->id, $validated, $modifier);

        return to_route('catalog.modifiers.index')->with('status', 'Modifier updated.');
    }

    public function archiveModifier(Request $request, int $modifier): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 223, 'delete');
        $this->catalogService->archiveModifier($this->context->requireCompanyId(), $this->context->outletId(), $actor->id, $modifier);

        return to_route('catalog.modifiers.index')->with('status', 'Modifier archived.');
    }

    public function preMadeFoods(Request $request): InertiaResponse
    {
        $actor = $this->authorizeModule($request, 325, 'view');
        $companyId = $this->context->requireCompanyId();

        $foods = DB::table('tbl_ingredients as i')
            ->leftJoin('tbl_ingredient_categories as c', function ($join) use ($companyId): void {
                $join->on('c.id', '=', 'i.category_id')->where('c.company_id', '=', $companyId);
            })
            ->leftJoin('tbl_units as u', function ($join) use ($companyId): void {
                $join->on('u.id', '=', 'i.unit_id')->where('u.company_id', '=', $companyId);
            })
            ->where('i.company_id', $companyId)
            ->where('i.ing_type', 'Pre-made')
            ->where('i.del_status', 'Live')
            ->orderBy('i.name')
            ->get(['i.id', 'i.code', 'i.name', 'i.category_id', 'i.unit_id', 'i.purchase_price', 'i.alert_quantity', 'c.category_name', 'u.unit_name']);

        $ids = $foods->pluck('id')->all();
        $recipes = [];
        if ($ids !== []) {
            $lines = DB::table('tbl_premade_ingredients as pi')
                ->join('tbl_ingredients as ing', function ($join) use ($companyId): void {
                    $join->on('ing.id', '=', 'pi.ingredient_id')->where('ing.company_id', '=', $companyId);
                })
                ->where('pi.company_id', $companyId)
                ->where('pi.del_status', 'Live')
                ->whereIn('pi.pre_made_id', $ids)
                ->get(['pi.pre_made_id', 'pi.ingredient_id', 'pi.consumption', 'ing.name as ingredient_name']);

            foreach ($lines as $line) {
                $recipes[(int) $line->pre_made_id][] = [
                    'ingredient_id' => (string) $line->ingredient_id,
                    'ingredient_name' => (string) $line->ingredient_name,
                    'consumption' => (string) $line->consumption,
                ];
            }
        }

        return Inertia::render('Catalog/PreMadeFoods', [
            'heading' => 'Pre-Made Foods',
            'foods' => $foods->values()->all(),
            'recipesByFood' => $recipes,
            'categoryOptions' => DB::table('tbl_ingredient_categories')->where('company_id', $companyId)->where('del_status', 'Live')->orderBy('category_name')->get(['id', 'category_name'])->map(static fn (object $r): array => ['id' => (string) $r->id, 'name' => (string) $r->category_name])->values()->all(),
            'unitOptions' => DB::table('tbl_units')->where('company_id', $companyId)->where('del_status', 'Live')->orderBy('unit_name')->get(['id', 'unit_name'])->map(static fn (object $r): array => ['id' => (string) $r->id, 'name' => (string) $r->unit_name])->values()->all(),
            'ingredientOptions' => DB::table('tbl_ingredients')->where('company_id', $companyId)->where('del_status', 'Live')->where('ing_type', '!=', 'Pre-made')->orderBy('name')->get(['id', 'name'])->map(static fn (object $r): array => ['id' => (string) $r->id, 'name' => (string) $r->name])->values()->all(),
            'canAdd' => $this->policy->accessModule($actor, 325, 'add'),
            'canEdit' => $this->policy->accessModule($actor, 325, 'update'),
            'canDelete' => $this->policy->accessModule($actor, 325, 'delete'),
        ]);
    }

    public function storePreMadeFood(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 325, 'add');
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:50'],
            'category_id' => ['required', 'integer'],
            'unit_id' => ['required', 'integer'],
            'purchase_price' => ['required', 'numeric', 'min:0'],
            'alert_quantity' => ['nullable', 'numeric', 'min:0'],
            'recipe' => ['nullable', 'array'],
            'recipe.*.ingredient_id' => ['required_with:recipe', 'integer'],
            'recipe.*.consumption' => ['required_with:recipe', 'numeric', 'min:0.001'],
        ]);

        $this->catalogService->savePreMadeFood($this->context->requireCompanyId(), $this->context->outletId(), $actor->id, $validated);

        return to_route('catalog.pre-made-foods.index')->with('status', 'Pre-made food saved.');
    }

    public function updatePreMadeFood(Request $request, int $food): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 325, 'update');
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:50'],
            'category_id' => ['required', 'integer'],
            'unit_id' => ['required', 'integer'],
            'purchase_price' => ['required', 'numeric', 'min:0'],
            'alert_quantity' => ['nullable', 'numeric', 'min:0'],
            'recipe' => ['nullable', 'array'],
            'recipe.*.ingredient_id' => ['required_with:recipe', 'integer'],
            'recipe.*.consumption' => ['required_with:recipe', 'numeric', 'min:0.001'],
        ]);

        $this->catalogService->savePreMadeFood($this->context->requireCompanyId(), $this->context->outletId(), $actor->id, $validated, $food);

        return to_route('catalog.pre-made-foods.index')->with('status', 'Pre-made food updated.');
    }

    public function archivePreMadeFood(Request $request, int $food): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 325, 'delete');
        $this->catalogService->archiveIngredient($this->context->requireCompanyId(), $this->context->outletId(), $actor->id, $food);

        return to_route('catalog.pre-made-foods.index')->with('status', 'Pre-made food archived.');
    }

    public function promotions(Request $request): InertiaResponse
    {
        $actor = $this->authorizeModule($request, 118, 'view');
        $companyId = $this->context->requireCompanyId();

        $promotions = DB::table('tbl_promotions')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderByDesc('id')
            ->get(['id', 'title', 'start_date', 'end_date', 'type', 'food_menu_id', 'qty', 'get_food_menu_id', 'get_qty', 'discount', 'promotion_code', 'status']);

        $menus = DB::table('tbl_food_menus')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(static fn (object $m): array => ['id' => (string) $m->id, 'name' => (string) $m->name])
            ->values()->all();

        return Inertia::render('Catalog/Promotions', [
            'heading' => 'Promotions',
            'promotions' => $promotions->values()->all(),
            'menuOptions' => $menus,
            'canAdd' => $this->policy->accessModule($actor, 118, 'add'),
            'canEdit' => $this->policy->accessModule($actor, 118, 'update'),
            'canDelete' => $this->policy->accessModule($actor, 118, 'delete'),
        ]);
    }

    public function storePromotion(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 118, 'add');
        $validated = $this->validatePromotionInput($request);
        $this->catalogService->savePromotion($this->context->requireCompanyId(), $this->context->outletId(), $actor->id, $validated);

        return to_route('promotions.index')->with('status', 'Promotion saved.');
    }

    public function updatePromotion(Request $request, int $promotion): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 118, 'update');
        $validated = $this->validatePromotionInput($request);
        $this->catalogService->savePromotion($this->context->requireCompanyId(), $this->context->outletId(), $actor->id, $validated, $promotion);

        return to_route('promotions.index')->with('status', 'Promotion updated.');
    }

    public function togglePromotion(Request $request, int $promotion): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 118, 'update');
        $this->catalogService->togglePromotionStatus($this->context->requireCompanyId(), $this->context->outletId(), $actor->id, $promotion);

        return to_route('promotions.index')->with('status', 'Promotion status updated.');
    }

    public function archivePromotion(Request $request, int $promotion): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 118, 'delete');
        $this->catalogService->archivePromotion($this->context->requireCompanyId(), $this->context->outletId(), $actor->id, $promotion);

        return to_route('promotions.index')->with('status', 'Promotion archived.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateMenuInput(Request $request): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:250'],
            'alternative_name' => ['nullable', 'string', 'max:100'],
            'category_id' => ['required', 'integer'],
            'sale_price' => ['required', 'numeric', 'min:0'],
            'sale_price_take_away' => ['nullable', 'numeric', 'min:0'],
            'sale_price_delivery' => ['nullable', 'numeric', 'min:0'],
            'product_type' => ['nullable', 'integer', 'in:1,2,3'],
            'veg_item' => ['nullable', 'in:Veg No,Veg Yes'],
            'beverage_item' => ['nullable', 'in:Beverage No,Beverage Yes'],
            'bar_item' => ['nullable', 'in:Bar No,Bar Yes'],
            'loyalty_point' => ['nullable', 'numeric', 'min:0'],
            'description' => ['nullable', 'string', 'max:200'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePromotionInput(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:250'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'type' => ['required', 'integer', 'in:1,2'],
            'food_menu_id' => ['nullable', 'string', 'max:11'],
            'qty' => ['nullable', 'integer', 'min:1'],
            'get_food_menu_id' => ['nullable', 'string', 'max:11'],
            'get_qty' => ['nullable', 'integer', 'min:1'],
            'discount' => ['nullable', 'string', 'max:10'],
            'promotion_code' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', 'integer', 'in:1,2'],
        ]);
    }

    private function authorizeModule(Request $request, int $moduleId, string $action): ZoloUser
    {
        $actor = $request->user();
        abort_unless($actor instanceof ZoloUser && $this->policy->accessModule($actor, $moduleId, $action), 403);

        return $actor;
    }
}
