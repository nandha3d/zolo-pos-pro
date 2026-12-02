<?php

namespace App\Domain\Inventory\Repositories;

use App\Domain\Identity\Services\TenantContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class PurchaseRepository
{
    public function __construct(private readonly TenantContext $context) {}

    public function purchases(): Builder
    {
        $companyId = $this->context->requireCompanyId();

        return DB::table('tbl_purchase as p')
            ->join('tbl_outlets as o', 'o.id', '=', 'p.outlet_id')
            ->leftJoin('tbl_suppliers as s', function (JoinClause $join): void {
                $join->on('s.id', '=', 'p.supplier_id')->on('s.company_id', '=', 'o.company_id');
            })
            ->where('o.company_id', $companyId)
            ->where('p.outlet_id', $this->context->requireOutletId())
            ->where('p.del_status', 'Live')
            ->select('p.id', 'p.reference_no', 'p.date', 'p.supplier_id', 's.name as supplier_name',
                'p.subtotal', 'p.other', 'p.grand_total', 'p.paid', 'p.due', 'p.note', 'p.payment_id');
    }

    public function items(int $id): Collection
    {
        $companyId = $this->context->requireCompanyId();

        return DB::query()->fromSub($this->purchases()->where('p.id', $id), 'p')
            ->join('tbl_purchase_ingredients as pi', 'pi.purchase_id', '=', 'p.id')
            ->leftJoin('tbl_ingredients as i', function (JoinClause $join) use ($companyId): void {
                $join->on('i.id', '=', 'pi.ingredient_id')->where('i.company_id', $companyId);
            })
            ->where('pi.outlet_id', $this->context->requireOutletId())
            ->where('pi.del_status', 'Live')
            ->orderBy('pi.id')
            ->get(['pi.ingredient_id', 'i.name as ingredient_name', 'pi.quantity_amount', 'pi.unit_price', 'pi.total']);
    }
}
