<?php

namespace App\Domain\Finance\Services;

use App\Domain\Finance\Support\Money;
use App\Domain\Identity\Services\RbacService;
use App\Domain\Identity\Services\TenantContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SupplierService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly RbacService $audit,
    ) {}

    public function active(): Builder
    {
        return DB::table('tbl_suppliers')
            ->where('company_id', $this->context->requireCompanyId())
            ->where('del_status', 'Live');
    }

    public function find(int $id): object
    {
        $supplier = $this->active()->where('id', $id)->first();
        abort_if($supplier === null, 404);

        return $supplier;
    }

    public function save(int $actorId, array $fields, ?int $id = null): int
    {
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        return DB::transaction(function () use ($actorId, $fields, $id, $companyId, $outletId): int {
            $event = 'Supplier updated';
            if ($id === null) {
                $id = (int) DB::table('tbl_suppliers')->insertGetId($fields + [
                    'company_id' => $companyId,
                    'user_id' => $actorId,
                    'del_status' => 'Live',
                ]);
                $event = 'Supplier created';
            } else {
                $query = $this->active()->where('id', $id);
                abort_if((clone $query)->lockForUpdate()->first(['id']) === null, 404);
                $query->update($fields);
            }

            $this->audit->recordAudit($actorId, $event, "Supplier ID {$id}", $outletId);

            return $id;
        }, 3);
    }

    public function archive(int $actorId, int $id): void
    {
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        DB::transaction(function () use ($actorId, $id, $companyId, $outletId): void {
            $supplier = $this->active()->where('id', $id);
            abort_if((clone $supplier)->lockForUpdate()->first(['id']) === null, 404);

            $purchasesByOutlet = DB::table('tbl_purchase as p')
                ->join('tbl_outlets as o', 'o.id', '=', 'p.outlet_id')
                ->where('o.company_id', $companyId)
                ->where('p.supplier_id', $id)
                ->where('p.del_status', 'Live')
                ->groupBy('p.outlet_id')
                ->selectRaw('p.outlet_id, CAST(SUM(p.due) AS DECIMAL(20,2)) AS amount_due')
                ->get();
            $paymentsByOutlet = DB::table('tbl_supplier_payments as sp')
                ->join('tbl_outlets as o', 'o.id', '=', 'sp.outlet_id')
                ->where('o.company_id', $companyId)
                ->where('sp.supplier_id', $id)
                ->where('sp.del_status', 'Live')
                ->groupBy('sp.outlet_id')
                ->selectRaw('sp.outlet_id, CAST(SUM(sp.amount) AS DECIMAL(20,2)) AS amount_paid')
                ->pluck('amount_paid', 'outlet_id');

            foreach ($purchasesByOutlet as $purchase) {
                if (Money::compare((string) $purchase->amount_due, (string) ($paymentsByOutlet[$purchase->outlet_id] ?? '0')) > 0) {
                    throw ValidationException::withMessages(['supplier' => 'This supplier has an outstanding balance.']);
                }
            }

            $supplier->update(['del_status' => 'Deleted']);
            $this->audit->recordAudit($actorId, 'Supplier archived', "Supplier ID {$id}", $outletId);
        }, 3);
    }
}
