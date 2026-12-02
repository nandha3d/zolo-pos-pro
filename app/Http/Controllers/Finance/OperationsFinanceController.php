<?php

namespace App\Http\Controllers\Finance;

use App\Domain\Finance\Actions\RecordCustomerDueAction;
use App\Domain\Finance\Actions\RecordExpenseAction;
use App\Domain\Finance\Actions\RecordSupplierPaymentAction;
use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use App\Domain\Identity\Services\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class OperationsFinanceController extends Controller
{
    public function __construct(
        private readonly TenantResourcePolicy $policy,
        private readonly TenantContext $tenantContext,
        private readonly RecordCustomerDueAction $customerDueAction,
        private readonly RecordSupplierPaymentAction $supplierPaymentAction,
        private readonly RecordExpenseAction $expenseAction,
    ) {}

    public function listCustomers(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 249, 'view')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return response()->json([
            'data' => DB::table('tbl_customers')
                ->where('company_id', (int) $this->tenantContext->companyId())
                ->where('del_status', 'Live')
                ->orderByDesc('id')
                ->get(['id', 'name', 'phone', 'email', 'address', 'gst_number', 'default_discount']),
        ]);
    }

    public function storeCustomer(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 249, 'add')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'phone' => ['required', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:100'],
            'address' => ['nullable', 'string', 'max:300'],
            'gst_number' => ['nullable', 'string', 'max:50'],
        ]);

        $id = (int) DB::table('tbl_customers')->insertGetId(array_merge($validated, [
            'user_id' => $actor->id,
            'company_id' => (int) $this->tenantContext->companyId(),
            'del_status' => 'Live',
            'default_discount' => '0',
        ]));

        return response()->json(['data' => DB::table('tbl_customers')->where('id', $id)->first()], 201);
    }

    public function receiveCustomerDue(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 151, 'add')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'customer_id' => ['required', 'integer'],
            'payment_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        $companyId = $this->tenantContext->requireCompanyId();
        $outletId = $this->tenantContext->requireOutletId();

        $result = $this->customerDueAction->execute($companyId, $outletId, $actor->id, $validated);

        return response()->json([
            'data' => [
                'customer_due_receive_id' => $result['id'],
                'reference_no' => $result['reference_no'],
                'amount' => $result['amount'],
            ],
        ], 201);
    }

    public function listSuppliers(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 244, 'view')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return response()->json([
            'data' => DB::table('tbl_suppliers')
                ->where('company_id', (int) $this->tenantContext->companyId())
                ->where('del_status', 'Live')
                ->get(),
        ]);
    }

    public function storeSupplierPayment(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 147, 'add')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'supplier_id' => ['required', 'integer'],
            'payment_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        $companyId = $this->tenantContext->requireCompanyId();
        $outletId = $this->tenantContext->requireOutletId();

        $result = $this->supplierPaymentAction->execute($companyId, $outletId, $actor->id, $validated);

        return response()->json([
            'data' => [
                'supplier_payment_id' => $result['id'],
                'amount' => $result['amount'],
            ],
        ], 201);
    }

    public function storeExpense(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 142, 'add')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'category_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'payment_id' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        $companyId = $this->tenantContext->requireCompanyId();
        $outletId = $this->tenantContext->requireOutletId();

        $result = $this->expenseAction->execute($companyId, $outletId, $actor->id, $validated);

        return response()->json([
            'data' => [
                'expense_id' => $result['id'],
                'amount' => $result['amount'],
            ],
        ], 201);
    }

    public function attendanceCheckInOut(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 310, 'check_in')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'action' => ['required', 'in:check_in,check_out'],
            'employee_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        $companyId = (int) $this->tenantContext->companyId();
        $employeeId = (int) ($validated['employee_id'] ?? $actor->id);
        $today = now()->format('Y-m-d');

        if ($validated['action'] === 'check_in') {
            $id = (int) DB::table('tbl_attendance')->insertGetId([
                'reference_no' => 'ATT-'.now()->format('YmdHis'),
                'employee_id' => $employeeId,
                'date' => $today,
                'in_time' => now()->format('H:i:s'),
                'note' => $validated['note'] ?? '',
                'user_id' => $actor->id,
                'company_id' => $companyId,
                'del_status' => 'Live',
                'is_closed' => 2,
            ]);

            return response()->json(['data' => DB::table('tbl_attendance')->where('id', $id)->first()], 201);
        }

        $open = DB::table('tbl_attendance')
            ->where('company_id', $companyId)
            ->where('employee_id', $employeeId)
            ->where('date', $today)
            ->where('is_closed', 2)
            ->orderByDesc('id')
            ->first();

        if ($open === null) {
            return response()->json(['message' => 'No active check-in found.'], 404);
        }

        DB::table('tbl_attendance')->where('id', $open->id)->update([
            'out_time' => now()->format('H:i:s'),
            'is_closed' => 1,
        ]);

        return response()->json(['data' => DB::table('tbl_attendance')->where('id', $open->id)->first()]);
    }

    public function listCurrencies(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 55, 'view')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return response()->json([
            'data' => DB::table('tbl_multiple_currencies')
                ->where('company_id', (int) $this->tenantContext->companyId())
                ->where('del_status', 'Live')
                ->get(),
        ]);
    }
}
