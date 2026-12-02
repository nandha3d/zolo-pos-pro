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
