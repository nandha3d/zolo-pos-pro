<?php

namespace App\Http\Controllers\Catalog;

use App\Domain\Catalog\Services\ExcelImportService;
use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use App\Domain\Identity\Services\TenantContext;
use App\Domain\Orders\Actions\GetPosCatalogAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CatalogController extends Controller
{
    public function __construct(
        private readonly TenantResourcePolicy $policy,
        private readonly TenantContext $tenantContext,
        private readonly GetPosCatalogAction $posCatalog,
        private readonly ExcelImportService $excel,
    ) {}

    public function listFoodMenuCategories(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 229, 'view')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return response()->json([
            'data' => DB::table('tbl_food_menu_categories')
                ->where('company_id', (int) $this->tenantContext->companyId())
                ->where('del_status', 'Live')
                ->orderBy('order_by')
                ->get(),
        ]);
    }

    public function storeFoodMenuCategory(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 229, 'add')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'category_name' => ['required', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:50'],
            'order_by' => ['nullable', 'integer'],
        ]);

        $id = (int) DB::table('tbl_food_menu_categories')->insertGetId([
            'category_name' => $validated['category_name'],
            'description' => $validated['description'] ?? '',
            'order_by' => (int) ($validated['order_by'] ?? 0),
            'user_id' => $actor->id,
            'company_id' => (int) $this->tenantContext->companyId(),
            'del_status' => 'Live',
        ]);

        if ($this->tenantContext->outletId() !== null) {
            $this->posCatalog->invalidate((int) $this->tenantContext->companyId(), $this->tenantContext->outletId());
        }

        return response()->json(['data' => DB::table('tbl_food_menu_categories')->where('id', $id)->first()], 201);
    }

    public function listFoodMenus(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 234, 'view')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return response()->json([
            'data' => DB::table('tbl_food_menus')
                ->where('company_id', (int) $this->tenantContext->companyId())
                ->where('del_status', 'Live')
                ->orderByDesc('id')
                ->get(),
        ]);
    }

    public function storeFoodMenu(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 234, 'add')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:250'],
            'category_id' => ['required', 'integer'],
            'sale_price' => ['required', 'numeric', 'min:0'],
            'sale_price_take_away' => ['nullable', 'numeric', 'min:0'],
            'sale_price_delivery' => ['nullable', 'numeric', 'min:0'],
            'product_type' => ['nullable', 'integer', 'in:1,2,3'],
            'ingredients' => ['nullable', 'array'],
            'ingredients.*.ingredient_id' => ['required_with:ingredients', 'integer'],
            'ingredients.*.consumption' => ['required_with:ingredients', 'numeric', 'min:0.001'],
        ]);

        $companyId = (int) $this->tenantContext->companyId();
        $menuId = DB::transaction(function () use ($validated, $companyId, $actor): int {
            $id = (int) DB::table('tbl_food_menus')->insertGetId([
                'code' => $validated['code'],
                'name' => $validated['name'],
                'category_id' => (int) $validated['category_id'],
                'sale_price' => (float) $validated['sale_price'],
                'sale_price_take_away' => (float) ($validated['sale_price_take_away'] ?? $validated['sale_price']),
                'sale_price_delivery' => (float) ($validated['sale_price_delivery'] ?? $validated['sale_price']),
                'product_type' => (int) ($validated['product_type'] ?? 1),
                'user_id' => $actor->id,
                'company_id' => $companyId,
                'del_status' => 'Live',
            ]);

            foreach ($validated['ingredients'] ?? [] as $ing) {
                DB::table('tbl_food_menus_ingredients')->insert([
                    'ingredient_id' => (int) $ing['ingredient_id'],
                    'consumption' => (float) $ing['consumption'],
                    'food_menu_id' => $id,
                    'user_id' => $actor->id,
                    'company_id' => $companyId,
                    'del_status' => 'Live',
                ]);
            }

            return $id;
        });

        if ($this->tenantContext->outletId() !== null) {
            $this->posCatalog->invalidate($companyId, $this->tenantContext->outletId());
        }

        return response()->json(['data' => DB::table('tbl_food_menus')->where('id', $menuId)->first()], 201);
    }

    public function updateFoodMenuRecipe(Request $request, int $menuId): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 234, 'update')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $companyId = (int) $this->tenantContext->companyId();
        $menu = DB::table('tbl_food_menus')->where('id', $menuId)->where('company_id', $companyId)->where('del_status', 'Live')->first();
        if ($menu === null) {
            return response()->json(['message' => 'Food menu not found.'], 404);
        }

        $validated = $request->validate([
            'ingredients' => ['required', 'array', 'min:1'],
            'ingredients.*.ingredient_id' => ['required', 'integer'],
            'ingredients.*.consumption' => ['required', 'numeric', 'min:0.001'],
        ]);

        DB::transaction(function () use ($menuId, $companyId, $actor, $validated): void {
            DB::table('tbl_food_menus_ingredients')
                ->where('food_menu_id', $menuId)
                ->where('company_id', $companyId)
                ->update(['del_status' => 'Deleted']);

            foreach ($validated['ingredients'] as $ing) {
                DB::table('tbl_food_menus_ingredients')->insert([
                    'ingredient_id' => (int) $ing['ingredient_id'],
                    'consumption' => (float) $ing['consumption'],
                    'food_menu_id' => $menuId,
                    'user_id' => $actor->id,
                    'company_id' => $companyId,
                    'del_status' => 'Live',
                ]);
            }
        });

        return response()->json(['message' => 'Recipe updated without modifying historical consumptions.']);
    }

    public function listIngredients(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 217, 'view')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return response()->json([
            'data' => DB::table('tbl_ingredients')
                ->where('company_id', (int) $this->tenantContext->companyId())
                ->where('del_status', 'Live')
                ->orderBy('id')
                ->get(),
        ]);
    }

    public function importIngredients(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 217, 'upload_ingredient')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate(['file' => ['required', 'file']]);
        $result = $this->excel->importIngredients($validated['file'], (int) $this->tenantContext->companyId(), $actor->id);

        return response()->json(['data' => $result]);
    }

    public function listModifiers(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 223, 'view')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return response()->json([
            'data' => DB::table('tbl_modifiers')
                ->where('company_id', (int) $this->tenantContext->companyId())
                ->where('del_status', 'Live')
                ->get(),
        ]);
    }

    public function listUnits(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 212, 'view')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return response()->json([
            'data' => DB::table('tbl_units')
                ->where('company_id', (int) $this->tenantContext->companyId())
                ->where('del_status', 'Live')
                ->get(),
        ]);
    }

    public function listPromotions(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 118, 'view')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return response()->json([
            'data' => DB::table('tbl_promotions')
                ->where('company_id', (int) $this->tenantContext->companyId())
                ->where('del_status', 'Live')
                ->get(),
        ]);
    }

    public function storePromotion(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 118, 'add')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:250'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'type' => ['required', 'integer', 'in:1,2'],
            'food_menu_id' => ['nullable', 'string', 'max:11'],
            'discount' => ['nullable', 'string', 'max:10'],
        ]);

        $id = (int) DB::table('tbl_promotions')->insertGetId(array_merge($validated, [
            'status' => 1,
            'outlet_id' => (int) ($this->tenantContext->outletId() ?? 0),
            'user_id' => $actor->id,
            'company_id' => (int) $this->tenantContext->companyId(),
            'del_status' => 'Live',
        ]));

        return response()->json(['data' => DB::table('tbl_promotions')->where('id', $id)->first()], 201);
    }

    public function listDeliveryPartners(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 270, 'view')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return response()->json([
            'data' => DB::table('tbl_delivery_partners')
                ->where('company_id', (int) $this->tenantContext->companyId())
                ->where('del_status', 'Live')
                ->get(),
        ]);
    }

    public function listPaymentMethods(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 260, 'view')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return response()->json([
            'data' => DB::table('tbl_payment_methods')
                ->where('company_id', (int) $this->tenantContext->companyId())
                ->where('del_status', 'Live')
                ->orderBy('order_by')
                ->get(),
        ]);
    }
}
