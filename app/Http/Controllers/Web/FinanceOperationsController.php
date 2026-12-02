<?php

namespace App\Http\Controllers\Web;

use App\Domain\Finance\Actions\RecordCustomerDueAction;
use App\Domain\Finance\Actions\RecordExpenseAction;
use App\Domain\Finance\Actions\RecordSupplierPaymentAction;
use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use App\Domain\Identity\Services\RbacService;
use App\Domain\Identity\Services\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Web screens & mutations for Customers, Customer Due Receives,
 * Supplier Payments, Expenses/Categories, Payment Methods & Currencies.
 */
final class FinanceOperationsController extends Controller
{
    public function __construct(
        private readonly TenantResourcePolicy $policy,
        private readonly TenantContext $context,
        private readonly RbacService $rbac,
        private readonly RecordCustomerDueAction $customerDueAction,
        private readonly RecordSupplierPaymentAction $supplierPaymentAction,
        private readonly RecordExpenseAction $expenseAction,
    ) {}

    public function customers(Request $request): View
    {
        $actor = $this->authorizeModule($request, 249, 'view');
        $companyId = $this->context->requireCompanyId();

        return view('customers.index', [
            'customers' => DB::table('tbl_customers')
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->orderByDesc('id')
                ->limit(150)
                ->get(['id', 'name', 'phone', 'email', 'address', 'default_discount']),
            'canAdd' => $this->policy->accessModule($actor, 249, 'add'),
        ]);
    }

    public function storeCustomer(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 249, 'add');
        $companyId = $this->context->requireCompanyId();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'phone' => ['required', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:100'],
            'address' => ['nullable', 'string', 'max:300'],
        ]);

        DB::transaction(function () use ($validated, $actor, $companyId): void {
            DB::table('tbl_customers')->insert(array_merge($validated, [
                'user_id' => $actor->id,
                'company_id' => $companyId,
                'del_status' => 'Live',
                'default_discount' => '0',
            ]));
            $this->rbac->recordAudit($actor->id, 'Customer Created', $validated['name'], $this->context->outletId());
        });

        return to_route('customers.index')->with('status', 'Customer saved successfully.');
    }

    public function customerDues(Request $request): InertiaResponse
    {
        $actor = $this->authorizeModule($request, 151, 'view');
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        $dues = DB::table('tbl_customer_due_receives as cdr')
            ->leftJoin('tbl_customers as c', function ($join) use ($companyId): void {
                $join->on('c.id', '=', 'cdr.customer_id')->where('c.company_id', '=', $companyId);
            })
            ->where('cdr.company_id', $companyId)
            ->where('cdr.outlet_id', $outletId)
            ->where('cdr.del_status', 'Live')
            ->orderByDesc('cdr.id')
            ->limit(100)
            ->get(['cdr.id', 'cdr.reference_no', 'cdr.only_date', 'cdr.amount', 'cdr.note', 'c.name as customer_name']);

        $customerOptions = DB::table('tbl_customers')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(static fn (object $row): array => ['id' => (string) $row->id, 'name' => (string) $row->name])
            ->values()
            ->all();

        $paymentOptions = collect($this->paymentMethodOptions($companyId))
            ->map(static fn (string $name, int $id): array => ['id' => (string) $id, 'name' => $name])
            ->values()
            ->all();

        $currency = (string) (DB::table('tbl_companies')->where('id', $companyId)->value('currency') ?? '$');

        return Inertia::render('Finance/CustomerDues', [
            'title' => 'Customer Due Receive',
            'dues' => $dues->values()->all(),
            'customerOptions' => $customerOptions,
            'paymentOptions' => $paymentOptions,
            'canAdd' => $this->policy->accessModule($actor, 151, 'add'),
            'currency' => $currency,
        ]);
    }

    public function storeCustomerDue(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 151, 'add');
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        $validated = $request->validate([
            'customer_id' => ['required', 'integer'],
            'payment_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        $this->customerDueAction->execute($companyId, $outletId, $actor->id, $validated);

        return to_route('finance.customer-dues.index')->with('status', 'Customer due receipt recorded.');
    }

    public function supplierPayments(Request $request): View
    {
        $actor = $this->authorizeModule($request, 147, 'view');
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        $payments = DB::table('tbl_supplier_payments as sp')
            ->join('tbl_outlets as o', 'o.id', '=', 'sp.outlet_id')
            ->leftJoin('tbl_suppliers as s', function ($join) use ($companyId): void {
                $join->on('s.id', '=', 'sp.supplier_id')->where('s.company_id', '=', $companyId);
            })
            ->where('o.company_id', $companyId)
            ->where('sp.outlet_id', $outletId)
            ->where('sp.del_status', 'Live')
            ->orderByDesc('sp.id')
            ->limit(100)
            ->get(['sp.id', 'sp.date', 'sp.amount', 'sp.note', 's.name as supplier_name']);

        return view('finance.supplier-payments', [
            'payments' => $payments,
            'supplierOptions' => DB::table('tbl_suppliers')->where('company_id', $companyId)->where('del_status', 'Live')->orderBy('name')->pluck('name', 'id')->all(),
            'paymentOptions' => $this->paymentMethodOptions($companyId),
            'canAdd' => $this->policy->accessModule($actor, 147, 'add'),
        ]);
    }

    public function storeSupplierPayment(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 147, 'add');
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        $validated = $request->validate([
            'supplier_id' => ['required', 'integer'],
            'payment_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        $this->supplierPaymentAction->execute($companyId, $outletId, $actor->id, $validated);

        return to_route('finance.supplier-payments.index')->with('status', 'Supplier payment recorded.');
    }

    public function expenses(Request $request): View
    {
        $actor = $this->authorizeModule($request, 142, 'view');
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        $expenses = DB::table('tbl_expenses as e')
            ->join('tbl_outlets as o', 'o.id', '=', 'e.outlet_id')
            ->leftJoin('tbl_expense_items as ei', function ($join) use ($companyId): void {
                $join->on('ei.id', '=', 'e.category_id')->where('ei.company_id', '=', $companyId);
            })
            ->where('o.company_id', $companyId)
            ->where('e.outlet_id', $outletId)
            ->where('e.del_status', 'Live')
            ->orderByDesc('e.id')
            ->limit(100)
            ->get(['e.id', 'e.date', 'e.amount', 'e.note', 'ei.name as category_name']);

        return view('expenses.index', [
            'expenses' => $expenses,
            'categories' => DB::table('tbl_expense_items')->where('company_id', $companyId)->where('del_status', 'Live')->orderBy('name')->pluck('name', 'id')->all(),
            'paymentMethods' => $this->paymentMethodOptions($companyId),
            'canAdd' => $this->policy->accessModule($actor, 142, 'add'),
        ]);
    }

    public function storeExpense(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 142, 'add');
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        $validated = $request->validate([
            'category_id' => ['required', 'integer', Rule::exists('tbl_expense_items', 'id')->where('company_id', $companyId)->where('del_status', 'Live')],
            'payment_id' => ['required', 'integer', Rule::exists('tbl_payment_methods', 'id')->where('company_id', $companyId)->where('del_status', 'Live')],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        $this->expenseAction->execute($companyId, $outletId, $actor->id, $validated);

        return to_route('expenses.index')->with('status', 'Expense recorded successfully.');
    }

    public function storeExpenseCategory(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 142, 'add');
        $companyId = $this->context->requireCompanyId();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:50'],
        ]);

        DB::table('tbl_expense_items')->insert([
            'name' => $validated['name'],
            'description' => (string) ($validated['description'] ?? ''),
            'user_id' => $actor->id,
            'company_id' => $companyId,
            'del_status' => 'Live',
        ]);

        return to_route('expenses.index')->with('status', 'Expense category created.');
    }

    public function currencies(Request $request): View
    {
        $actor = $this->authorizeModule($request, 55, 'view');
        $companyId = $this->context->requireCompanyId();

        return view('finance.currencies', [
            'currencies' => DB::table('tbl_multiple_currencies')->where('company_id', $companyId)->where('del_status', 'Live')->get(),
            'paymentMethods' => DB::table('tbl_payment_methods')->where('company_id', $companyId)->where('del_status', 'Live')->orderBy('order_by')->get(),
            'canAdd' => $this->policy->accessModule($actor, 55, 'add'),
        ]);
    }

    public function storeCurrency(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 55, 'add');
        $companyId = $this->context->requireCompanyId();

        $validated = $request->validate([
            'currency' => ['required', 'string', 'max:10'],
            'conversion_rate' => ['required', 'numeric', 'min:0.0001'],
        ]);

        DB::table('tbl_multiple_currencies')->insert([
            'currency' => $validated['currency'],
            'conversion_rate' => (float) $validated['conversion_rate'],
            'company_id' => $companyId,
            'del_status' => 'Live',
        ]);
        $this->rbac->recordAudit($actor->id, 'Currency Added', $validated['currency'], $this->context->outletId());

        return to_route('finance.currencies.index')->with('status', 'Currency added.');
    }

    /**
     * @return array<int, string>
     */
    private function paymentMethodOptions(int $companyId): array
    {
        return DB::table('tbl_payment_methods')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('order_by')
            ->pluck('name', 'id')
            ->all();
    }

    private function authorizeModule(Request $request, int $moduleId, string $action): ZoloUser
    {
        $actor = $request->user();
        abort_unless($actor instanceof ZoloUser && $this->policy->accessModule($actor, $moduleId, $action), 403);

        return $actor;
    }
}
