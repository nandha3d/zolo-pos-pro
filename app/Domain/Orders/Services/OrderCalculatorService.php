<?php

namespace App\Domain\Orders\Services;

use App\Domain\Finance\Support\Money;
use App\Domain\Identity\Models\Company;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Authoritative server-side decimal pricing, discount, GST/VAT, charge, and rounding engine.
 * Rejects tampered client-submitted totals.
 */
final class OrderCalculatorService
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function calculate(int $companyId, int $outletId, array $payload): array
    {
        /** @var Company $company */
        $company = Company::query()->live()->findOrFail($companyId);
        $precision = $company->decimalPrecision();
        $orderType = (int) ($payload['order_type'] ?? 1); // 1=dine-in, 2=takeaway, 3=delivery
        $collectTax = $company->collect_tax === 'Yes';
        $taxType = (int) ($company->tax_type ?? 1); // 1=exclusive, 2=inclusive
        $roundingEnabled = (int) ($company->is_rounding_enable ?? 0) === 1;

        $itemsInput = $payload['items'] ?? [];
        if (! is_array($itemsInput) || $itemsInput === []) {
            throw ValidationException::withMessages(['items' => ['Order must contain at least one item.']]);
        }

        $menuIds = array_values(array_unique(array_map(static fn (array $i): int => (int) ($i['food_menu_id'] ?? 0), $itemsInput)));
        $menus = DB::table('tbl_food_menus')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->whereIn('id', $menuIds)
            ->get()
            ->keyBy('id');

        $outletRow = DB::table('tbl_outlets')->where('id', $outletId)->where('company_id', $companyId)->first();
        $outletPrices = $outletRow && $outletRow->food_menu_prices ? (json_decode((string) $outletRow->food_menu_prices, true) ?: []) : [];

        $modifierIds = [];
        foreach ($itemsInput as $item) {
            foreach ((array) ($item['modifiers'] ?? []) as $mod) {
                $modifierIds[] = is_array($mod) ? (int) ($mod['modifier_id'] ?? 0) : (int) $mod;
            }
        }
        $modifiers = $modifierIds !== []
            ? DB::table('tbl_modifiers')->where('company_id', $companyId)->where('del_status', 'Live')->whereIn('id', array_unique($modifierIds))->get()->keyBy('id')
            : collect();

        $calculatedItems = [];
        $subTotal = Money::normalize('0', $precision);
        $totalItemDiscount = Money::normalize('0', $precision);
        $totalTax = Money::normalize('0', $precision);
        $vatBuckets = [];
        $totalQty = 0;

        foreach ($itemsInput as $idx => $item) {
            $menuId = (int) ($item['food_menu_id'] ?? 0);
            $menu = $menus->get($menuId);
            if ($menu === null) {
                throw ValidationException::withMessages(["items.{$idx}.food_menu_id" => ['Invalid food menu item for this company.']]);
            }

            $qty = max(1, (int) ($item['qty'] ?? 1));
            $totalQty += $qty;

            $unitPrice = $this->resolveMenuPrice($menu, $orderType, $outletPrices);
            $modifierUnitSum = Money::normalize('0', $precision);
            $resolvedModifiers = [];

            foreach ((array) ($item['modifiers'] ?? []) as $mIdx => $modInput) {
                $modId = is_array($modInput) ? (int) ($modInput['modifier_id'] ?? 0) : (int) $modInput;
                $modRow = $modifiers->get($modId);
                if ($modRow === null) {
                    throw ValidationException::withMessages(["items.{$idx}.modifiers.{$mIdx}.modifier_id" => ['Invalid modifier for this company.']]);
                }
                $modPrice = Money::normalize((string) ($modRow->price ?? '0'), $precision);
                $modifierUnitSum = Money::add($modifierUnitSum, $modPrice, $precision);
                $resolvedModifiers[] = [
                    'modifier_id' => $modId,
                    'name' => (string) $modRow->name,
                    'price' => $modPrice,
                ];
            }

            $effectiveUnit = Money::add($unitPrice, $modifierUnitSum, $precision);
            $lineBeforeDiscount = Money::mul($effectiveUnit, $qty, $precision);

            [$lineDiscount, $discountType, $discountVal] = $this->computeDiscount(
                $lineBeforeDiscount,
                (string) ($item['menu_discount_value'] ?? '0'),
                (string) ($item['discount_type'] ?? 'plain'),
                $precision
            );

            $lineAfterDiscount = Money::sub($lineBeforeDiscount, $lineDiscount, $precision);
            if (Money::compare($lineAfterDiscount, '0', $precision) < 0) {
                $lineAfterDiscount = Money::normalize('0', $precision);
            }

            $itemTaxes = $collectTax ? $this->decodeTaxInfo($menu->tax_information ?? null) : [];
            $itemVatPct = '0';
            $lineTax = Money::normalize('0', $precision);
            $lineVatObjects = [];

            foreach ($itemTaxes as $taxDef) {
                $pct = (string) ($taxDef['tax_field_percentage'] ?? '0');
                if ((float) $pct <= 0) {
                    continue;
                }
                $itemVatPct = Money::add($itemVatPct, $pct, 2);
                $taxName = (string) ($taxDef['tax_field_name'] ?? 'TAX');
                $taxId = (int) ($taxDef['tax_field_id'] ?? 0);

                if ($taxType === 2) {
                    // Inclusive tax extraction: amount * pct / (100 + pct)
                    $taxAmount = Money::div(
                        Money::mul($lineAfterDiscount, $pct, 4),
                        Money::add('100', $pct, 4),
                        $precision
                    );
                } else {
                    $taxAmount = Money::percentage($lineAfterDiscount, $pct, $precision);
                }

                $lineTax = Money::add($lineTax, $taxAmount, $precision);
                $lineVatObjects[] = [
                    'tax_field_id' => $taxId,
                    'tax_field_type' => $taxName,
                    'tax_field_percentage' => $pct,
                    'tax_field_amount' => $taxAmount,
                ];

                $bucketKey = $taxId.':'.$taxName;
                if (! isset($vatBuckets[$bucketKey])) {
                    $vatBuckets[$bucketKey] = [
                        'tax_field_id' => $taxId,
                        'tax_field_type' => $taxName,
                        'tax_field_amount' => Money::normalize('0', $precision),
                    ];
                }
                $vatBuckets[$bucketKey]['tax_field_amount'] = Money::add($vatBuckets[$bucketKey]['tax_field_amount'], $taxAmount, $precision);
            }

            $subTotal = Money::add($subTotal, $lineBeforeDiscount, $precision);
            $totalItemDiscount = Money::add($totalItemDiscount, $lineDiscount, $precision);
            $totalTax = Money::add($totalTax, $lineTax, $precision);

            $calculatedItems[] = [
                'food_menu_id' => $menuId,
                'menu_name' => (string) $menu->name,
                'category_id' => (int) ($menu->category_id ?? 0),
                'product_type' => (int) ($menu->product_type ?? 1),
                'qty' => $qty,
                'menu_unit_price' => $unitPrice,
                'menu_price_without_discount' => $lineBeforeDiscount,
                'menu_price_with_discount' => $lineAfterDiscount,
                'menu_vat_percentage' => $itemVatPct,
                'menu_taxes' => $lineVatObjects,
                'menu_discount_value' => $discountVal,
                'discount_type' => $discountType,
                'discount_amount' => $lineDiscount,
                'menu_note' => (string) ($item['menu_note'] ?? ''),
                'discount_reason' => (string) ($item['discount_reason'] ?? ''),
                'is_free_item' => (int) ($item['is_free_item'] ?? 0),
                'loyalty_point_earn' => (float) ($menu->loyalty_point ?? 0) * $qty,
                'modifiers' => $resolvedModifiers,
            ];
        }

        $subTotalWithItemDiscount = Money::sub($subTotal, $totalItemDiscount, $precision);

        [$subTotalDiscountAmount, $subDiscType, $subDiscVal] = $this->computeDiscount(
            $subTotalWithItemDiscount,
            (string) ($payload['sub_total_discount_value'] ?? '0'),
            (string) ($payload['sub_total_discount_type'] ?? 'fixed'),
            $precision
        );

        $totalDiscount = Money::add($totalItemDiscount, $subTotalDiscountAmount, $precision);
        $taxableAfterSubDiscount = Money::sub($subTotalWithItemDiscount, $subTotalDiscountAmount, $precision);
        if (Money::compare($taxableAfterSubDiscount, '0', $precision) < 0) {
            $taxableAfterSubDiscount = Money::normalize('0', $precision);
        }

        $deliveryCharge = $this->resolvePercentageOrFixed(
            $taxableAfterSubDiscount,
            (string) ($payload['delivery_charge'] ?? '0'),
            $precision
        );
        $tipsAmount = Money::normalize((string) ($payload['tips_amount_actual_charge'] ?? ($payload['tips_amount'] ?? '0')), $precision);

        $baseBeforeTaxAdd = $taxType === 2
            ? $taxableAfterSubDiscount
            : Money::add($taxableAfterSubDiscount, $totalTax, $precision);

        $rawTotalPayable = Money::add(
            Money::add($baseBeforeTaxAdd, $deliveryCharge, $precision),
            $tipsAmount,
            $precision
        );

        $finalTotalPayable = $rawTotalPayable;
        $roundingAmount = Money::normalize('0', $precision);
        if ($roundingEnabled) {
            $rounded = Money::round($rawTotalPayable, 0);
            $finalTotalPayable = Money::normalize($rounded, $precision);
            $roundingAmount = Money::sub($finalTotalPayable, $rawTotalPayable, $precision);
        }

        if (isset($payload['client_total_payable']) && is_numeric($payload['client_total_payable'])) {
            $clientTotal = Money::normalize((string) $payload['client_total_payable'], $precision);
            $diff = Money::sub($clientTotal, $finalTotalPayable, $precision);
            if (str_starts_with($diff, '-')) {
                $diff = substr($diff, 1);
            }
            if (Money::compare($diff, '0.01', $precision) > 0) {
                throw ValidationException::withMessages([
                    'client_total_payable' => [
                        "Client total ({$clientTotal}) does not match authoritative server total ({$finalTotalPayable}).",
                    ],
                ]);
            }
        }

        return [
            'precision' => $precision,
            'total_items' => $totalQty,
            'sub_total' => $subTotal,
            'total_item_discount_amount' => $totalItemDiscount,
            'sub_total_with_discount' => $subTotalWithItemDiscount,
            'sub_total_discount_amount' => $subTotalDiscountAmount,
            'sub_total_discount_value' => $subDiscVal,
            'sub_total_discount_type' => $subDiscType,
            'total_discount_amount' => $totalDiscount,
            'vat' => $totalTax,
            'sale_vat_objects' => array_values($vatBuckets),
            'delivery_charge_actual_charge' => $deliveryCharge,
            'tips_amount_actual_charge' => $tipsAmount,
            'rounding_amount_hidden' => $roundingAmount,
            'total_payable' => $finalTotalPayable,
            'items' => $calculatedItems,
        ];
    }

    /**
     * @param  array<string, mixed>  $outletPrices
     */
    private function resolveMenuPrice(object $menu, int $orderType, array $outletPrices): string
    {
        $menuIdKey = 'tmp'.$menu->id;
        if (isset($outletPrices[$menuIdKey]) && is_numeric($outletPrices[$menuIdKey])) {
            return (string) $outletPrices[$menuIdKey];
        }

        return match ($orderType) {
            2 => (string) (($menu->sale_price_take_away ?? null) ?: ($menu->sale_price ?? '0')),
            3 => (string) (($menu->sale_price_delivery ?? null) ?: ($menu->sale_price ?? '0')),
            default => (string) ($menu->sale_price ?? '0'),
        };
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function computeDiscount(string $baseAmount, string $rawValue, string $type, int $precision): array
    {
        $trimmed = trim($rawValue);
        if ($trimmed === '' || $trimmed === '0') {
            return [Money::normalize('0', $precision), $type, '0'];
        }

        if (str_ends_with($trimmed, '%') || strtolower($type) === 'percentage') {
            $pct = rtrim($trimmed, '%');
            $pct = is_numeric($pct) ? $pct : '0';

            return [Money::percentage($baseAmount, $pct, $precision), 'percentage', $trimmed];
        }

        $fixed = is_numeric($trimmed) ? Money::normalize($trimmed, $precision) : Money::normalize('0', $precision);

        return [$fixed, 'fixed', $trimmed];
    }

    private function resolvePercentageOrFixed(string $baseAmount, string $raw, int $precision): string
    {
        $trimmed = trim($raw);
        if ($trimmed === '' || $trimmed === '0') {
            return Money::normalize('0', $precision);
        }

        if (str_ends_with($trimmed, '%')) {
            $pct = rtrim($trimmed, '%');

            return is_numeric($pct) ? Money::percentage($baseAmount, $pct, $precision) : Money::normalize('0', $precision);
        }

        return is_numeric($trimmed) ? Money::normalize($trimmed, $precision) : Money::normalize('0', $precision);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function decodeTaxInfo(?string $json): array
    {
        if ($json === null || trim($json) === '') {
            return [];
        }

        $decoded = json_decode($json, true);

        return is_array($decoded) ? $decoded : [];
    }
}
