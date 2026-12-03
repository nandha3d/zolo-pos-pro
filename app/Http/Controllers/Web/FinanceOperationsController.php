<?php

namespace App\Http\Controllers\Web;

use App\Domain\Finance\Actions\RecordCustomerDueAction;
use App\Domain\Finance\Actions\RecordExpenseAction;
use App\Domain\Finance\Actions\RecordSupplierPaymentAction;
use App\Domain\Finance\Services\FinanceSetupService;
use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use App\Domain\Identity\Services\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Web screens & mutations for Customers, Customer Due Receives, Supplier Payments,
 * Expenses/Categories, Currencies, Payment Methods, Denominations, and Delivery Partners.
 */
final class FinanceOperationsController extends Controller
{
    public function __construct(
        private readonly TenantResourcePolicy $policy,
        private readonly TenantContext $context,
        private readonly FinanceSetupService $financeSetup,
        private readonly RecordCustomerDueAction $customerDueAction,
        private readonly RecordSupplierPaymentAction $supplierPaymentAction,
        private readonly RecordExpenseAction $expenseAction,
    ) {}

    public function customers(Request $request): InertiaResponse
    {
        $actor = $this->authorizeModule($request, 249, 'view');
        $companyId = $this->context->requireCompanyId();

        $customers = DB::table('tbl_customers as c')
            ->leftJoin('tbl_areas as a', function ($join) use ($companyId): void {
                $join->on('a.id', '=', 'c.area_id')->where('a.company_id', '=', $companyId);
            })
            ->where('c.company_id', $companyId)
            ->where('c.del_status', 'Live')
            ->orderByDesc('c.id')
            ->limit(250)
            ->get(['c.id', 'c.name', 'c.phone', 'c.email', 'c.address', 'c.gst_number', 'c.area_id', 'c.default_discount', 'c.date_of_birth', 'c.date_of_anniversary', 'a.area_name']);

        $areaOptions = DB::table('tbl_areas')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('area_name')
            ->get(['id', 'area_name'])
            ->map(static fn (object $row): array => ['id' => (string) $row->id, 'name' => (string) $row->area_name])
            ->values()
            ->all();

        return Inertia::render('Finance/Customers', [
            'heading' => 'Customer List',
            'customers' => $customers->values()->all(),
            'areaOptions' => $areaOptions,
            'canAdd' => $this->policy->accessModule($actor, 249, 'add'),
            'canEdit' => $this->policy->accessModule($actor, 249, 'update'),
            'canDelete' => $this->policy->accessModule($actor, 249, 'delete'),
        ]);
    }

    public function storeCustomer(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 249, 'add');
        $validated = $this->validateCustomerInput($request);
        $this->financeSetup->saveCustomer($this->context->requireCompanyId(), $this->context->outletId(), $actor->id, $validated);

        return to_route('customers.index')->with('status', 'Customer saved successfully.');
    }

    public function updateCustomer(Request $request, int $customer): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 249, 'update');
        $validated = $this->validateCustomerInput($request);
        $this->financeSetup->saveCustomer($this->context->requireCompanyId(), $this->context->outletId(), $actor->id, $validated, $customer);

        return to_route('customers.index')->with('status', 'Customer updated.');
    }

    public function archiveCustomer(Request $request, int $customer): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 249, 'delete');
        $this->financeSetup->archiveCustomer($this->context->requireCompanyId(), $this->context->outletId(), $actor->id, $customer);

        return to_route('customers.index')->with('status', 'Customer archived.');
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
            ->limit(150)
            ->get(['cdr.id', 'cdr.reference_no', 'cdr.only_date', 'cdr.amount', 'cdr.note', 'c.name as customer_name']);

        $customerOptions = DB::table('tbl_customers')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(static fn (object $row): array => ['id' => (string) $row->id, 'name' => (string) $row->name])
            ->values()
            ->all();

        $currency = (string) (DB::table('tbl_companies')->where('id', $companyId)->value('currency') ?? '$');

        return Inertia::render('Finance/CustomerDues', [
            'title' => 'Customer Due Receive',
            'dues' => $dues->values()->all(),
            'customerOptions' => $customerOptions,
            'paymentOptions' => $this->paymentMethodSelectOptions($companyId),
            'canAdd' => $this->policy->accessModule($actor, 151, 'add'),
            'canDelete' => $this->policy->accessModule($actor, 151, 'delete'),
            'currency' => $currency,
        ]);
    }

    public function storeCustomerDue(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 151, 'add');
        $validated = $request->validate([
            'customer_id' => ['required', 'integer'],
            'payment_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        $this->customerDueAction->execute(
            $this->context->requireCompanyId(),
            $this->context->requireOutletId(),
            $actor->id,
            $validated
        );

        return to_route('finance.customer-dues.index')->with('status', 'Customer due receipt recorded.');
    }

    public function reverseCustomerDue(Request $request, int $due): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 151, 'delete');
        $this->financeSetup->reverseCustomerDue(
            $this->context->requireCompanyId(),
            $this->context->requireOutletId(),
            $actor->id,
            $due
        );

        return to_route('finance.customer-dues.index')->with('status', 'Customer due receipt reversed.');
    }

    public function supplierPayments(Request $request): InertiaResponse
    {
        $actor = $this->authorizeModule($request, 147, 'view');
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        $payments = DB::table('tbl_supplier_payments as sp')
            ->join('tbl_outlets as o', 'o.id', '=', 'sp.outlet_id')
            ->leftJoin('tbl_suppliers as s', function ($join) use ($companyId): void {
                $join->on('s.id', '=', 'sp.supplier_id')->where('s.company_id', '=', $companyId);
            })
            ->leftJoin('tbl_payment_methods as pm', function ($join) use ($companyId): void {
                $join->on('pm.id', '=', 'sp.payment_id')->where('pm.company_id', '=', $companyId);
            })
            ->where('o.company_id', $companyId)
            ->where('sp.outlet_id', $outletId)
            ->where('sp.del_status', 'Live')
            ->orderByDesc('sp.id')
            ->limit(150)
            ->get(['sp.id', 'sp.date', 'sp.amount', 'sp.note', 's.name as supplier_name', 'pm.name as payment_name']);

        $supplierOptions = DB::table('tbl_suppliers')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(static fn (object $row): array => ['id' => (string) $row->id, 'name' => (string) $row->name])
            ->values()
            ->all();

        $currency = (string) (DB::table('tbl_companies')->where('id', $companyId)->value('currency') ?? '$');

        return Inertia::render('Finance/SupplierPayments', [
            'heading' => 'Supplier Due Payments',
            'currency' => $currency,
            'payments' => $payments->values()->all(),
            'supplierOptions' => $supplierOptions,
            'paymentOptions' => $this->paymentMethodSelectOptions($companyId),
            'canAdd' => $this->policy->accessModule($actor, 147, 'add'),
            'canDelete' => $this->policy->accessModule($actor, 147, 'delete'),
        ]);
    }

    public function storeSupplierPayment(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 147, 'add');
        $validated = $request->validate([
            'supplier_id' => ['required', 'integer'],
            'payment_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        $this->supplierPaymentAction->execute(
            $this->context->requireCompanyId(),
            $this->context->requireOutletId(),
            $actor->id,
            $validated
        );

        return to_route('finance.supplier-payments.index')->with('status', 'Supplier payment recorded.');
    }

    public function reverseSupplierPayment(Request $request, int $payment): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 147, 'delete');
        $this->financeSetup->reverseSupplierPayment(
            $this->context->requireCompanyId(),
            $this->context->requireOutletId(),
            $actor->id,
            $payment
        );

        return to_route('finance.supplier-payments.index')->with('status', 'Supplier payment reversed.');
    }

    public function expenses(Request $request): InertiaResponse
    {
        $actor = $this->authorizeModule($request, 142, 'view');
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        $expenses = DB::table('tbl_expenses as e')
            ->join('tbl_outlets as o', 'o.id', '=', 'e.outlet_id')
            ->leftJoin('tbl_expense_items as ei', function ($join) use ($companyId): void {
                $join->on('ei.id', '=', 'e.category_id')->where('ei.company_id', '=', $companyId);
            })
            ->leftJoin('tbl_payment_methods as pm', function ($join) use ($companyId): void {
                $join->on('pm.id', '=', 'e.payment_id')->where('pm.company_id', '=', $companyId);
            })
            ->where('o.company_id', $companyId)
            ->where('e.outlet_id', $outletId)
            ->where('e.del_status', 'Live')
            ->orderByDesc('e.id')
            ->limit(150)
            ->get(['e.id', 'e.date', 'e.amount', 'e.note', 'e.category_id', 'e.payment_id', 'ei.name as category_name', 'pm.name as payment_name']);

        $categories = DB::table('tbl_expense_items')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('name')
            ->get(['id', 'name', 'description']);

        $currency = (string) (DB::table('tbl_companies')->where('id', $companyId)->value('currency') ?? '$');

        return Inertia::render('Finance/Expenses', [
            'heading' => 'Expenses',
            'currency' => $currency,
            'expenses' => $expenses->values()->all(),
            'categories' => $categories->values()->all(),
            'categoryOptions' => $categories->map(static fn (object $row): array => ['id' => (string) $row->id, 'name' => (string) $row->name])->values()->all(),
            'paymentOptions' => $this->paymentMethodSelectOptions($companyId),
            'canAdd' => $this->policy->accessModule($actor, 142, 'add'),
            'canEdit' => $this->policy->accessModule($actor, 142, 'update'),
            'canDelete' => $this->policy->accessModule($actor, 142, 'delete'),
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

    public function updateExpense(Request $request, int $expense): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 142, 'update');
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        $validated = $request->validate([
            'date' => ['nullable', 'date'],
            'category_id' => ['required', 'integer', Rule::exists('tbl_expense_items', 'id')->where('company_id', $companyId)->where('del_status', 'Live')],
            'payment_id' => ['required', 'integer', Rule::exists('tbl_payment_methods', 'id')->where('company_id', $companyId)->where('del_status', 'Live')],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        $this->financeSetup->updateExpense($companyId, $outletId, $actor->id, $expense, $validated);

        return to_route('expenses.index')->with('status', 'Expense updated.');
    }

    public function archiveExpense(Request $request, int $expense): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 142, 'delete');
        $this->financeSetup->archiveExpense($this->context->requireCompanyId(), $this->context->requireOutletId(), $actor->id, $expense);

        return to_route('expenses.index')->with('status', 'Expense archived.');
    }

    public function storeExpenseCategory(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 142, 'add');
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:50'],
        ]);
        $this->financeSetup->saveExpenseCategory($this->context->requireCompanyId(), $this->context->outletId(), $actor->id, $validated);

        return to_route('expenses.index')->with('status', 'Expense category created.');
    }

    public function updateExpenseCategory(Request $request, int $category): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 142, 'update');
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:50'],
        ]);
        $this->financeSetup->saveExpenseCategory($this->context->requireCompanyId(), $this->context->outletId(), $actor->id, $validated, $category);

        return to_route('expenses.index')->with('status', 'Expense category updated.');
    }

    public function archiveExpenseCategory(Request $request, int $category): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 142, 'delete');
        $this->financeSetup->archiveExpenseCategory($this->context->requireCompanyId(), $this->context->outletId(), $actor->id, $category);

        return to_route('expenses.index')->with('status', 'Expense category archived.');
    }

    public function currencies(Request $request): InertiaResponse
    {
        $actor = $this->authorizeModule($request, 55, 'view');
        $companyId = $this->context->requireCompanyId();

        return Inertia::render('Finance/CurrenciesMethods', [
            'heading' => 'Currencies & Payment Methods',
            'currencies' => DB::table('tbl_multiple_currencies')->where('company_id', $companyId)->where('del_status', 'Live')->orderBy('currency')->get(['id', 'currency', 'conversion_rate'])->values()->all(),
            'paymentMethods' => DB::table('tbl_payment_methods')->where('company_id', $companyId)->where('del_status', 'Live')->orderBy('order_by')->orderBy('id')->get(['id', 'name', 'description', 'order_by'])->values()->all(),
            'denominations' => DB::table('tbl_denominations')->where('company_id', $companyId)->where('del_status', 'Live')->orderBy('amount')->get(['id', 'amount', 'description'])->values()->all(),
            'deliveryPartners' => DB::table('tbl_delivery_partners')->where('company_id', $companyId)->where('del_status', 'Live')->orderBy('name')->get(['id', 'name', 'aggregator_tran_code', 'description'])->values()->all(),
            'canAdd' => $this->policy->accessModule($actor, 55, 'add'),
            'canEdit' => $this->policy->accessModule($actor, 55, 'update'),
            'canDelete' => $this->policy->accessModule($actor, 55, 'delete'),
        ]);
    }

    public function storeCurrency(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 55, 'add');
        $validated = $request->validate([
            'currency' => ['required', 'string', 'max:10'],
            'conversion_rate' => ['required', 'numeric', 'min:0.0001'],
        ]);
        $this->financeSetup->saveCurrency($this->context->requireCompanyId(), $this->context->outletId(), $actor->id, $validated);

        return to_route('finance.currencies.index')->with('status', 'Currency added.');
    }

    public function updateCurrency(Request $request, int $currency): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 55, 'update');
        $validated = $request->validate([
            'currency' => ['required', 'string', 'max:10'],
            'conversion_rate' => ['required', 'numeric', 'min:0.0001'],
        ]);
        $this->financeSetup->saveCurrency($this->context->requireCompanyId(), $this->context->outletId(), $actor->id, $validated, $currency);

        return to_route('finance.currencies.index')->with('status', 'Currency updated.');
    }

    public function archiveCurrency(Request $request, int $currency): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 55, 'delete');
        $this->financeSetup->archiveCurrency($this->context->requireCompanyId(), $this->context->outletId(), $actor->id, $currency);

        return to_route('finance.currencies.index')->with('status', 'Currency archived.');
    }

    public function storePaymentMethod(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 55, 'add');
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:250'],
            'order_by' => ['nullable', 'integer', 'min:0'],
        ]);
        $this->financeSetup->savePaymentMethod($this->context->requireCompanyId(), $this->context->outletId(), $actor->id, $validated);

        return to_route('finance.currencies.index')->with('status', 'Payment method saved.');
    }

    public function updatePaymentMethod(Request $request, int $method): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 55, 'update');
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:250'],
            'order_by' => ['nullable', 'integer', 'min:0'],
        ]);
        $this->financeSetup->savePaymentMethod($this->context->requireCompanyId(), $this->context->outletId(), $actor->id, $validated, $method);

        return to_route('finance.currencies.index')->with('status', 'Payment method updated.');
    }

    public function archivePaymentMethod(Request $request, int $method): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 55, 'delete');
        $this->financeSetup->archivePaymentMethod($this->context->requireCompanyId(), $this->context->outletId(), $actor->id, $method);

        return to_route('finance.currencies.index')->with('status', 'Payment method archived.');
    }

    public function storeDenomination(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 55, 'add');
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'description' => ['nullable', 'string', 'max:50'],
        ]);
        $this->financeSetup->saveDenomination($this->context->requireCompanyId(), $this->context->outletId(), $actor->id, $validated);

        return to_route('finance.currencies.index')->with('status', 'Denomination saved.');
    }

    public function archiveDenomination(Request $request, int $denomination): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 55, 'delete');
        $this->financeSetup->archiveDenomination($this->context->requireCompanyId(), $this->context->outletId(), $actor->id, $denomination);

        return to_route('finance.currencies.index')->with('status', 'Denomination archived.');
    }

    public function storeDeliveryPartner(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 55, 'add');
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'aggregator_tran_code' => ['nullable', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:100'],
        ]);
        $this->financeSetup->saveDeliveryPartner($this->context->requireCompanyId(), $this->context->outletId(), $actor->id, $validated);

        return to_route('finance.currencies.index')->with('status', 'Delivery partner saved.');
    }

    public function archiveDeliveryPartner(Request $request, int $partner): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 55, 'delete');
        $this->financeSetup->archiveDeliveryPartner($this->context->requireCompanyId(), $this->context->outletId(), $actor->id, $partner);

        return to_route('finance.currencies.index')->with('status', 'Delivery partner archived.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateCustomerInput(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'phone' => ['required', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:100'],
            'address' => ['nullable', 'string', 'max:300'],
            'gst_number' => ['nullable', 'string', 'max:50'],
            'area_id' => ['nullable', 'integer'],
            'default_discount' => ['nullable', 'string', 'max:10'],
            'date_of_birth' => ['nullable', 'string', 'max:30'],
            'date_of_anniversary' => ['nullable', 'string', 'max:30'],
        ]);
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    private function paymentMethodSelectOptions(int $companyId): array
    {
        return DB::table('tbl_payment_methods')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('order_by')
            ->get(['id', 'name'])
            ->map(static fn (object $row): array => ['id' => (string) $row->id, 'name' => (string) $row->name])
            ->values()
            ->all();
    }

    private function authorizeModule(Request $request, int $moduleId, string $action): ZoloUser
    {
        $actor = $request->user();
        abort_unless($actor instanceof ZoloUser && $this->policy->accessModule($actor, $moduleId, $action), 403);

        return $actor;
    }
}
