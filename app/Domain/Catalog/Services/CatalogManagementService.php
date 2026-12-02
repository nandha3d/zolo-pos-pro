<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Finance\Support\Money;
use App\Domain\Identity\Services\RbacService;
use App\Domain\Orders\Actions\GetPosCatalogAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Shared catalog write service enforcing company isolation, BCMath price
 * precision, separate dining channel prices, recipe updates without mutating
 * historical sales, and POS catalog cache invalidation across all company outlets.
 */
final class CatalogManagementService
{
    public function __construct(
        private readonly GetPosCatalogAction $posCatalog,
        private readonly RbacService $audit,
    ) {}

    public function invalidateCompanyOutlets(int $companyId): void
    {
        $outletIds = DB::table('tbl_outlets')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        foreach ($outletIds as $outletId) {
            $this->posCatalog->invalidate($companyId, $outletId);
        }
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function createMenuCategory(int $companyId, ?int $outletId, int $actorId, array $input): int
    {
        $id = DB::transaction(function () use ($companyId, $outletId, $actorId, $input): int {
            $catId = (int) DB::table('tbl_food_menu_categories')->insertGetId([
                'category_name' => trim((string) $input['category_name']),
                'description' => trim((string) ($input['description'] ?? '')),
                'order_by' => (int) ($input['order_by'] ?? 0),
                'user_id' => $actorId,
                'company_id' => $companyId,
                'del_status' => 'Live',
            ]);

            $this->audit->recordAudit($actorId, 'Menu Category Created', trim((string) $input['category_name']), $outletId);
            $this->recordOutbox($companyId, $outletId, 'food_menu_category', $catId, 'catalog.category.created', [
                'id' => $catId,
                'category_name' => trim((string) $input['category_name']),
            ]);

            return $catId;
        }, 3);

        $this->invalidateCompanyOutlets($companyId);

        return $id;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function updateMenuCategory(int $companyId, ?int $outletId, int $actorId, int $categoryId, array $input): void
    {
        DB::transaction(function () use ($companyId, $outletId, $actorId, $categoryId, $input): void {
            $updated = DB::table('tbl_food_menu_categories')
                ->where('id', $categoryId)
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->update([
                    'category_name' => trim((string) $input['category_name']),
                    'description' => trim((string) ($input['description'] ?? '')),
                    'order_by' => (int) ($input['order_by'] ?? 0),
                ]);
            abort_if($updated === 0, 404);
            $this->audit->recordAudit($actorId, 'Menu Category Updated', "Category #{$categoryId}", $outletId);
        }, 3);

        $this->invalidateCompanyOutlets($companyId);
    }

    public function archiveMenuCategory(int $companyId, ?int $outletId, int $actorId, int $categoryId): void
    {
        DB::transaction(function () use ($companyId, $outletId, $actorId, $categoryId): void {
            $updated = DB::table('tbl_food_menu_categories')
                ->where('id', $categoryId)
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->update(['del_status' => 'Deleted']);
            abort_if($updated === 0, 404);
            $this->audit->recordAudit($actorId, 'Menu Category Archived', "Category #{$categoryId}", $outletId);
        }, 3);

        $this->invalidateCompanyOutlets($companyId);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function createFoodMenu(int $companyId, ?int $outletId, int $actorId, array $input): int
    {
        $categoryId = (int) ($input['category_id'] ?? 0);
        $dineInPrice = Money::normalize((string) ($input['sale_price'] ?? '0'), 2);
        $takeAwayPrice = isset($input['sale_price_take_away']) && $input['sale_price_take_away'] !== ''
            ? Money::normalize((string) $input['sale_price_take_away'], 2)
            : $dineInPrice;
        $deliveryPrice = isset($input['sale_price_delivery']) && $input['sale_price_delivery'] !== ''
            ? Money::normalize((string) $input['sale_price_delivery'], 2)
            : $dineInPrice;

        $ingredients = is_array($input['ingredients'] ?? null) ? $input['ingredients'] : [];

        $menuId = DB::transaction(function () use (
            $companyId,
            $outletId,
            $actorId,
            $categoryId,
            $dineInPrice,
            $takeAwayPrice,
            $deliveryPrice,
            $ingredients,
            $input
        ): int {
            $categoryValid = DB::table('tbl_food_menu_categories')
                ->where('id', $categoryId)
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->exists();
            if (! $categoryValid) {
                throw ValidationException::withMessages(['category_id' => ['Menu category not found in company.']]);
            }

            $ingredientIds = array_values(array_unique(array_map(
                static fn (array $row): int => (int) $row['ingredient_id'],
                $ingredients
            )));
            if ($ingredientIds !== []) {
                $found = (int) DB::table('tbl_ingredients')
                    ->where('company_id', $companyId)
                    ->where('del_status', 'Live')
                    ->whereIn('id', $ingredientIds)
                    ->count();
                if ($found !== count($ingredientIds)) {
                    throw ValidationException::withMessages(['ingredients' => ['One or more ingredients do not belong to company.']]);
                }
            }

            $id = (int) DB::table('tbl_food_menus')->insertGetId([
                'code' => trim((string) $input['code']),
                'name' => trim((string) $input['name']),
                'alternative_name' => trim((string) ($input['alternative_name'] ?? '')),
                'category_id' => $categoryId,
                'sale_price' => $dineInPrice,
                'sale_price_take_away' => $takeAwayPrice,
                'sale_price_delivery' => $deliveryPrice,
                'product_type' => (int) ($input['product_type'] ?? 1),
                'veg_item' => (string) ($input['veg_item'] ?? 'Veg No'),
                'beverage_item' => (string) ($input['beverage_item'] ?? 'Beverage No'),
                'bar_item' => (string) ($input['bar_item'] ?? 'Bar No'),
                'description' => trim((string) ($input['description'] ?? '')),
                'user_id' => $actorId,
                'company_id' => $companyId,
                'del_status' => 'Live',
            ]);

            foreach ($ingredients as $ing) {
                DB::table('tbl_food_menus_ingredients')->insert([
                    'ingredient_id' => (int) $ing['ingredient_id'],
                    'consumption' => Money::normalize((string) $ing['consumption'], 3),
                    'food_menu_id' => $id,
                    'user_id' => $actorId,
                    'company_id' => $companyId,
                    'del_status' => 'Live',
                ]);
            }

            $this->audit->recordAudit($actorId, 'Food Menu Created', trim((string) $input['name']), $outletId);
            $this->recordOutbox($companyId, $outletId, 'food_menu', $id, 'catalog.menu.created', [
                'id' => $id,
                'code' => trim((string) $input['code']),
                'sale_price' => $dineInPrice,
                'sale_price_take_away' => $takeAwayPrice,
                'sale_price_delivery' => $deliveryPrice,
            ]);

            return $id;
        }, 3);

        $this->invalidateCompanyOutlets($companyId);

        return $menuId;
    }

    public function archiveFoodMenu(int $companyId, ?int $outletId, int $actorId, int $menuId): void
    {
        DB::transaction(function () use ($companyId, $outletId, $actorId, $menuId): void {
            $updated = DB::table('tbl_food_menus')
                ->where('id', $menuId)
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->update(['del_status' => 'Deleted']);

            abort_if($updated === 0, 404);

            $this->audit->recordAudit($actorId, 'Food Menu Archived', "Menu #{$menuId}", $outletId);
            $this->recordOutbox($companyId, $outletId, 'food_menu', $menuId, 'catalog.menu.archived', [
                'id' => $menuId,
                'actor_id' => $actorId,
            ]);
        }, 3);

        $this->invalidateCompanyOutlets($companyId);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function updateFoodMenu(int $companyId, ?int $outletId, int $actorId, int $menuId, array $input): void
    {
        $categoryId = (int) ($input['category_id'] ?? 0);
        $dineInPrice = Money::normalize((string) ($input['sale_price'] ?? '0'), 2);
        $takeAwayPrice = isset($input['sale_price_take_away']) && $input['sale_price_take_away'] !== ''
            ? Money::normalize((string) $input['sale_price_take_away'], 2)
            : $dineInPrice;
        $deliveryPrice = isset($input['sale_price_delivery']) && $input['sale_price_delivery'] !== ''
            ? Money::normalize((string) $input['sale_price_delivery'], 2)
            : $dineInPrice;

        DB::transaction(function () use ($companyId, $outletId, $actorId, $menuId, $categoryId, $dineInPrice, $takeAwayPrice, $deliveryPrice, $input): void {
            $menuExists = DB::table('tbl_food_menus')
                ->where('id', $menuId)
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->exists();
            abort_unless($menuExists, 404);

            $catExists = DB::table('tbl_food_menu_categories')
                ->where('id', $categoryId)
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->exists();
            if (! $catExists) {
                throw ValidationException::withMessages(['category_id' => ['Menu category not found in company.']]);
            }

            DB::table('tbl_food_menus')
                ->where('id', $menuId)
                ->where('company_id', $companyId)
                ->update([
                    'code' => trim((string) $input['code']),
                    'name' => trim((string) $input['name']),
                    'alternative_name' => trim((string) ($input['alternative_name'] ?? '')),
                    'category_id' => $categoryId,
                    'sale_price' => $dineInPrice,
                    'sale_price_take_away' => $takeAwayPrice,
                    'sale_price_delivery' => $deliveryPrice,
                    'product_type' => (int) ($input['product_type'] ?? 1),
                    'veg_item' => (string) ($input['veg_item'] ?? 'Veg No'),
                    'beverage_item' => (string) ($input['beverage_item'] ?? 'Beverage No'),
                    'bar_item' => (string) ($input['bar_item'] ?? 'Bar No'),
                    'description' => trim((string) ($input['description'] ?? '')),
                    'loyalty_point' => Money::normalize((string) ($input['loyalty_point'] ?? '0'), 2),
                ]);

            $this->audit->recordAudit($actorId, 'Food Menu Updated', trim((string) $input['name']), $outletId);
            $this->recordOutbox($companyId, $outletId, 'food_menu', $menuId, 'catalog.menu.updated', [
                'id' => $menuId,
                'sale_price' => $dineInPrice,
                'sale_price_take_away' => $takeAwayPrice,
                'sale_price_delivery' => $deliveryPrice,
            ]);
        }, 3);

        $this->invalidateCompanyOutlets($companyId);
    }

    /**
     * @param  array<int, int|string>  $modifierIds
     */
    public function syncMenuModifiers(int $companyId, int $outletId, int $actorId, int $menuId, array $modifierIds): void
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $modifierIds), static fn (int $id): bool => $id > 0)));

        DB::transaction(function () use ($companyId, $outletId, $actorId, $menuId, $cleanIds): void {
            $menuExists = DB::table('tbl_food_menus')
                ->where('id', $menuId)
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->exists();
            abort_unless($menuExists, 404);

            if ($cleanIds !== []) {
                $found = (int) DB::table('tbl_modifiers')
                    ->where('company_id', $companyId)
                    ->where('del_status', 'Live')
                    ->whereIn('id', $cleanIds)
                    ->count();
                if ($found !== count($cleanIds)) {
                    throw ValidationException::withMessages(['modifier_ids' => ['One or more modifiers do not belong to company.']]);
                }
            }

            DB::table('tbl_food_menus_modifiers')
                ->where('food_menu_id', $menuId)
                ->where('company_id', $companyId)
                ->update(['del_status' => 'Deleted']);

            foreach ($cleanIds as $modifierId) {
                DB::table('tbl_food_menus_modifiers')->insert([
                    'modifier_id' => $modifierId,
                    'food_menu_id' => $menuId,
                    'user_id' => $actorId,
                    'outlet_id' => $outletId,
                    'company_id' => $companyId,
                    'del_status' => 'Live',
                ]);
            }

            $this->audit->recordAudit($actorId, 'Food Menu Modifiers Updated', "Menu #{$menuId}", $outletId);
        }, 3);

        $this->invalidateCompanyOutlets($companyId);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function saveIngredientCategory(int $companyId, ?int $outletId, int $actorId, array $input, ?int $id = null): int
    {
        return DB::transaction(function () use ($companyId, $outletId, $actorId, $input, $id): int {
            $data = [
                'category_name' => trim((string) $input['category_name']),
                'description' => trim((string) ($input['description'] ?? '')),
            ];
            if ($id === null) {
                $id = (int) DB::table('tbl_ingredient_categories')->insertGetId($data + [
                    'user_id' => $actorId,
                    'company_id' => $companyId,
                    'del_status' => 'Live',
                ]);
                $this->audit->recordAudit($actorId, 'Ingredient Category Created', $data['category_name'], $outletId);
            } else {
                $updated = DB::table('tbl_ingredient_categories')
                    ->where('id', $id)->where('company_id', $companyId)->where('del_status', 'Live')->update($data);
                abort_if($updated === 0, 404);
                $this->audit->recordAudit($actorId, 'Ingredient Category Updated', "Category #{$id}", $outletId);
            }

            return $id;
        }, 3);
    }

    public function archiveIngredientCategory(int $companyId, ?int $outletId, int $actorId, int $id): void
    {
        $updated = DB::table('tbl_ingredient_categories')
            ->where('id', $id)->where('company_id', $companyId)->where('del_status', 'Live')
            ->update(['del_status' => 'Deleted']);
        abort_if($updated === 0, 404);
        $this->audit->recordAudit($actorId, 'Ingredient Category Archived', "Category #{$id}", $outletId);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function saveIngredient(int $companyId, ?int $outletId, int $actorId, array $input, ?int $id = null): int
    {
        $purchasePrice = Money::normalize((string) ($input['purchase_price'] ?? '0'), 2);
        $alertQty = Money::normalize((string) ($input['alert_quantity'] ?? '5'), 2);
        $convRate = isset($input['conversion_rate']) && (float) $input['conversion_rate'] > 0
            ? Money::normalize((string) $input['conversion_rate'], 4)
            : '1.0000';
        $unitCost = Money::div($purchasePrice, $convRate, 4);

        return DB::transaction(function () use ($companyId, $outletId, $actorId, $input, $id, $purchasePrice, $alertQty, $convRate, $unitCost): int {
            $categoryId = (int) $input['category_id'];
            $unitId = (int) $input['unit_id'];
            $purchaseUnitId = (int) ($input['purchase_unit_id'] ?? $unitId);

            $catOk = DB::table('tbl_ingredient_categories')->where('id', $categoryId)->where('company_id', $companyId)->where('del_status', 'Live')->exists();
            $unitOk = DB::table('tbl_units')->whereIn('id', array_unique([$unitId, $purchaseUnitId]))->where('company_id', $companyId)->where('del_status', 'Live')->count() === count(array_unique([$unitId, $purchaseUnitId]));
            if (! $catOk || ! $unitOk) {
                throw ValidationException::withMessages(['category_id' => ['Category or unit not found in company.']]);
            }

            $data = [
                'code' => trim((string) $input['code']),
                'name' => trim((string) $input['name']),
                'category_id' => $categoryId,
                'unit_id' => $unitId,
                'purchase_unit_id' => $purchaseUnitId,
                'conversion_rate' => $convRate,
                'purchase_price' => $purchasePrice,
                'consumption_unit_cost' => $unitCost,
                'alert_quantity' => $alertQty,
                'ing_type' => (string) ($input['ing_type'] ?? 'Plain Ingredient'),
            ];

            if ($id === null) {
                $id = (int) DB::table('tbl_ingredients')->insertGetId($data + [
                    'user_id' => $actorId,
                    'company_id' => $companyId,
                    'del_status' => 'Live',
                ]);
                $this->audit->recordAudit($actorId, 'Ingredient Created', $data['name'], $outletId);
            } else {
                $updated = DB::table('tbl_ingredients')
                    ->where('id', $id)->where('company_id', $companyId)->where('del_status', 'Live')->update($data);
                abort_if($updated === 0, 404);
                $this->audit->recordAudit($actorId, 'Ingredient Updated', "Ingredient #{$id}", $outletId);
            }

            return $id;
        }, 3);
    }

    public function archiveIngredient(int $companyId, ?int $outletId, int $actorId, int $id): void
    {
        $updated = DB::table('tbl_ingredients')
            ->where('id', $id)->where('company_id', $companyId)->where('del_status', 'Live')
            ->update(['del_status' => 'Deleted']);
        abort_if($updated === 0, 404);
        $this->audit->recordAudit($actorId, 'Ingredient Archived', "Ingredient #{$id}", $outletId);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function saveUnit(int $companyId, ?int $outletId, int $actorId, array $input, ?int $id = null): int
    {
        $data = [
            'unit_name' => trim((string) $input['unit_name']),
            'description' => trim((string) ($input['description'] ?? '')),
        ];
        if ($id === null) {
            $id = (int) DB::table('tbl_units')->insertGetId($data + ['company_id' => $companyId, 'del_status' => 'Live']);
            $this->audit->recordAudit($actorId, 'Unit Created', $data['unit_name'], $outletId);
        } else {
            $updated = DB::table('tbl_units')->where('id', $id)->where('company_id', $companyId)->where('del_status', 'Live')->update($data);
            abort_if($updated === 0, 404);
            $this->audit->recordAudit($actorId, 'Unit Updated', "Unit #{$id}", $outletId);
        }

        return $id;
    }

    public function archiveUnit(int $companyId, ?int $outletId, int $actorId, int $id): void
    {
        $updated = DB::table('tbl_units')->where('id', $id)->where('company_id', $companyId)->where('del_status', 'Live')->update(['del_status' => 'Deleted']);
        abort_if($updated === 0, 404);
        $this->audit->recordAudit($actorId, 'Unit Archived', "Unit #{$id}", $outletId);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function saveModifier(int $companyId, ?int $outletId, int $actorId, array $input, ?int $id = null): int
    {
        $data = [
            'name' => trim((string) $input['name']),
            'price' => Money::normalize((string) ($input['price'] ?? '0'), 2),
            'description' => trim((string) ($input['description'] ?? '')),
        ];

        $modId = DB::transaction(function () use ($companyId, $outletId, $actorId, $data, $id): int {
            if ($id === null) {
                $id = (int) DB::table('tbl_modifiers')->insertGetId($data + [
                    'user_id' => $actorId,
                    'company_id' => $companyId,
                    'del_status' => 'Live',
                ]);
                $this->audit->recordAudit($actorId, 'Modifier Created', $data['name'], $outletId);
            } else {
                $updated = DB::table('tbl_modifiers')->where('id', $id)->where('company_id', $companyId)->where('del_status', 'Live')->update($data);
                abort_if($updated === 0, 404);
                $this->audit->recordAudit($actorId, 'Modifier Updated', "Modifier #{$id}", $outletId);
            }

            return $id;
        }, 3);

        $this->invalidateCompanyOutlets($companyId);

        return $modId;
    }

    public function archiveModifier(int $companyId, ?int $outletId, int $actorId, int $id): void
    {
        $updated = DB::table('tbl_modifiers')->where('id', $id)->where('company_id', $companyId)->where('del_status', 'Live')->update(['del_status' => 'Deleted']);
        abort_if($updated === 0, 404);
        $this->audit->recordAudit($actorId, 'Modifier Archived', "Modifier #{$id}", $outletId);
        $this->invalidateCompanyOutlets($companyId);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function savePreMadeFood(int $companyId, ?int $outletId, int $actorId, array $input, ?int $id = null): int
    {
        $recipe = is_array($input['recipe'] ?? null) ? $input['recipe'] : [];

        return DB::transaction(function () use ($companyId, $outletId, $actorId, $input, $recipe, $id): int {
            $unitId = (int) $input['unit_id'];
            $catId = (int) $input['category_id'];
            $purchasePrice = Money::normalize((string) ($input['purchase_price'] ?? '0'), 2);

            $preMadeId = $this->saveIngredient($companyId, $outletId, $actorId, [
                'code' => $input['code'],
                'name' => $input['name'],
                'category_id' => $catId,
                'unit_id' => $unitId,
                'purchase_unit_id' => $unitId,
                'conversion_rate' => '1',
                'purchase_price' => $purchasePrice,
                'alert_quantity' => $input['alert_quantity'] ?? '5',
                'ing_type' => 'Pre-made',
            ], $id);

            DB::table('tbl_premade_ingredients')
                ->where('pre_made_id', $preMadeId)
                ->where('company_id', $companyId)
                ->update(['del_status' => 'Deleted']);

            foreach ($recipe as $line) {
                $ingId = (int) ($line['ingredient_id'] ?? 0);
                if ($ingId <= 0) {
                    continue;
                }
                $ingRow = DB::table('tbl_ingredients')->where('id', $ingId)->where('company_id', $companyId)->where('del_status', 'Live')->first(['consumption_unit_cost', 'purchase_price']);
                if ($ingRow === null) {
                    throw ValidationException::withMessages(['recipe' => ['Recipe ingredient not found in company.']]);
                }
                $consumption = Money::normalize((string) ($line['consumption'] ?? '0'), 3);
                $cost = Money::normalize((string) ($ingRow->consumption_unit_cost ?: $ingRow->purchase_price ?: '0'), 4);
                $total = Money::mul($consumption, $cost, 4);

                DB::table('tbl_premade_ingredients')->insert([
                    'ingredient_id' => $ingId,
                    'consumption' => $consumption,
                    'pre_made_id' => $preMadeId,
                    'user_id' => $actorId,
                    'company_id' => $companyId,
                    'cost' => $cost,
                    'total' => $total,
                    'del_status' => 'Live',
                ]);
            }

            $this->audit->recordAudit($actorId, $id === null ? 'Pre-Made Food Created' : 'Pre-Made Food Updated', trim((string) $input['name']), $outletId);

            return $preMadeId;
        }, 3);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function savePromotion(int $companyId, ?int $outletId, int $actorId, array $input, ?int $id = null): int
    {
        return DB::transaction(function () use ($companyId, $outletId, $actorId, $input, $id): int {
            $data = [
                'title' => trim((string) $input['title']),
                'start_date' => (string) $input['start_date'],
                'end_date' => (string) $input['end_date'],
                'type' => (int) $input['type'],
                'food_menu_id' => isset($input['food_menu_id']) && $input['food_menu_id'] !== '' ? (string) $input['food_menu_id'] : null,
                'qty' => isset($input['qty']) && $input['qty'] !== '' ? (int) $input['qty'] : null,
                'get_food_menu_id' => isset($input['get_food_menu_id']) && $input['get_food_menu_id'] !== '' ? (string) $input['get_food_menu_id'] : null,
                'get_qty' => isset($input['get_qty']) && $input['get_qty'] !== '' ? (int) $input['get_qty'] : null,
                'discount' => isset($input['discount']) ? trim((string) $input['discount']) : '',
                'promotion_code' => isset($input['promotion_code']) ? trim((string) $input['promotion_code']) : '',
                'status' => isset($input['status']) ? (int) $input['status'] : 1,
            ];

            if ($id === null) {
                $id = (int) DB::table('tbl_promotions')->insertGetId($data + [
                    'outlet_id' => (int) ($outletId ?? 0),
                    'user_id' => $actorId,
                    'company_id' => $companyId,
                    'del_status' => 'Live',
                ]);
                $this->audit->recordAudit($actorId, 'Promotion Created', $data['title'], $outletId);
            } else {
                $updated = DB::table('tbl_promotions')->where('id', $id)->where('company_id', $companyId)->where('del_status', 'Live')->update($data);
                abort_if($updated === 0, 404);
                $this->audit->recordAudit($actorId, 'Promotion Updated', "Promotion #{$id}", $outletId);
            }

            return $id;
        }, 3);
    }

    public function togglePromotionStatus(int $companyId, ?int $outletId, int $actorId, int $id): void
    {
        $row = DB::table('tbl_promotions')->where('id', $id)->where('company_id', $companyId)->where('del_status', 'Live')->first(['status']);
        abort_if($row === null, 404);
        $next = ((int) $row->status) === 1 ? 2 : 1;
        DB::table('tbl_promotions')->where('id', $id)->where('company_id', $companyId)->update(['status' => $next]);
        $this->audit->recordAudit($actorId, 'Promotion Status Toggled', "Promotion #{$id} status {$next}", $outletId);
    }

    public function archivePromotion(int $companyId, ?int $outletId, int $actorId, int $id): void
    {
        $updated = DB::table('tbl_promotions')->where('id', $id)->where('company_id', $companyId)->where('del_status', 'Live')->update(['del_status' => 'Deleted']);
        abort_if($updated === 0, 404);
        $this->audit->recordAudit($actorId, 'Promotion Archived', "Promotion #{$id}", $outletId);
    }

    /**
     * @param  array<int, array{ingredient_id: int|string, consumption: int|float|string}>  $ingredients
     */
    public function updateRecipe(int $companyId, ?int $outletId, int $actorId, int $menuId, array $ingredients): void
    {
        DB::transaction(function () use ($companyId, $outletId, $actorId, $menuId, $ingredients): void {
            $exists = DB::table('tbl_food_menus')
                ->where('id', $menuId)
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->exists();
            abort_unless($exists, 404);

            $ingredientIds = array_values(array_unique(array_map(
                static fn (array $row): int => (int) $row['ingredient_id'],
                $ingredients
            )));
            $found = (int) DB::table('tbl_ingredients')
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->whereIn('id', $ingredientIds)
                ->count();
            if ($found !== count($ingredientIds)) {
                throw ValidationException::withMessages(['ingredients' => ['One or more ingredients do not belong to company.']]);
            }

            DB::table('tbl_food_menus_ingredients')
                ->where('food_menu_id', $menuId)
                ->where('company_id', $companyId)
                ->update(['del_status' => 'Deleted']);

            foreach ($ingredients as $ing) {
                DB::table('tbl_food_menus_ingredients')->insert([
                    'ingredient_id' => (int) $ing['ingredient_id'],
                    'consumption' => Money::normalize((string) $ing['consumption'], 3),
                    'food_menu_id' => $menuId,
                    'user_id' => $actorId,
                    'company_id' => $companyId,
                    'del_status' => 'Live',
                ]);
            }

            $this->audit->recordAudit($actorId, 'Food Menu Recipe Updated', "Menu #{$menuId}", $outletId);
            $this->recordOutbox($companyId, $outletId, 'food_menu', $menuId, 'catalog.menu.recipe_updated', [
                'id' => $menuId,
                'ingredient_count' => count($ingredients),
            ]);
        }, 3);

        $this->invalidateCompanyOutlets($companyId);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function recordOutbox(int $companyId, ?int $outletId, string $aggregateType, int $aggregateId, string $eventType, array $payload): void
    {
        DB::table('zolo_outbox_events')->insert([
            'company_id' => $companyId,
            'outlet_id' => $outletId,
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId,
            'event_type' => $eventType,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'status' => 'pending',
            'attempts' => 0,
            'available_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
