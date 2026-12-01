<?php

namespace App\Http\Controllers\Payments;

use App\Domain\Finance\Support\Money;
use App\Domain\Identity\Services\RbacService;
use App\Domain\Identity\Services\TenantContext;
use App\Domain\Payments\Services\PaymentWebhookService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PaymentController extends Controller
{
    public function __construct(
        private readonly PaymentWebhookService $webhooks,
        private readonly TenantContext $context,
        private readonly RbacService $rbac,
    ) {}

    public function checkout(Request $request): JsonResponse
    {
        $user = $request->user();
        $companyId = (int) $this->context->companyId();
        $outletId = (int) $this->context->outletId();

        if (! $this->rbac->hasPermission($user, 'POS', 'add') && ! $this->rbac->hasPermission($user, 'Payment', 'add')) {
            return response()->json(['message' => 'Permission denied.'], 403);
        }

        $data = $request->validate([
            'provider' => ['required', 'in:stripe,paypal,razorpay'],
            'reference_type' => ['required', 'in:sale,saas_plan'],
            'reference_id' => ['required', 'integer', 'min:1'],
            'success_url' => ['required', 'url'],
            'cancel_url' => ['required', 'url'],
            'billing_cycle' => ['nullable', 'in:monthly,yearly'],
        ]);

        $creds = $this->webhooks->resolveProviderCredentials($companyId, $data['provider']);
        $currency = (string) ($creds['_company_currency'] ?? 'USD');

        if ($data['reference_type'] === 'sale') {
            $sale = DB::table('tbl_sales')
                ->where('id', (int) $data['reference_id'])
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->first();
            if ($sale === null) {
                return response()->json(['message' => 'Sale not found for tenant.'], 404);
            }
            $due = Money::normalize((string) ($sale->due_amount ?? '0'), 2);
            $amount = Money::compare($due, '0.00', 2) > 0
                ? $due
                : Money::normalize((string) ($sale->total_payable ?? '0'), 2);
            $desc = "Zolo POS Sale #{$sale->sale_no}";
        } else {
            $plan = DB::table('tbl_pricing_plans')
                ->where('id', (int) $data['reference_id'])
                ->where('del_status', 'Live')
                ->first();
            if ($plan === null) {
                return response()->json(['message' => 'Pricing plan not found.'], 404);
            }
            $amount = ($data['billing_cycle'] ?? 'monthly') === 'yearly' && (float) ($plan->price_for_month2 ?? 0) > 0
                ? Money::normalize((string) $plan->price_for_month2, 2)
                : Money::normalize((string) ($plan->monthly_cost ?? '0'), 2);
            $desc = "Zolo POS Plan: {$plan->plan_name}";
        }

        $session = $this->webhooks->gateway($data['provider'])->createCheckout($creds, [
            'company_id' => $companyId,
            'outlet_id' => $outletId,
            'reference_type' => $data['reference_type'],
            'reference_id' => (int) $data['reference_id'],
            'amount' => $amount,
            'currency' => $currency,
            'description' => $desc,
            'success_url' => $data['success_url'],
            'cancel_url' => $data['cancel_url'],
        ]);

        return response()->json(['data' => $session], 201);
    }

    /**
     * Redirect return check ONLY inspects authoritative database / verified gateway state.
     * Query-string status flags (e.g. ?status=paid) never mutate payment state.
     */
    public function handleReturn(Request $request): JsonResponse
    {
        $companyId = (int) $this->context->companyId();
        $data = $request->validate([
            'reference_type' => ['required', 'in:sale,saas_plan'],
            'reference_id' => ['required', 'integer', 'min:1'],
            'provider' => ['nullable', 'in:stripe,paypal,razorpay'],
            'session_id' => ['nullable', 'string', 'max:128'],
        ]);

        $verifiedWebhook = DB::table('zolo_payment_webhook_events')
            ->where('company_id', $companyId)
            ->where('reference_type', $data['reference_type'])
            ->where('reference_id', (int) $data['reference_id'])
            ->where('status', 'processed')
            ->orderByDesc('id')
            ->first();

        $paid = $verifiedWebhook !== null;
        if (! $paid && ! empty($data['provider']) && ! empty($data['session_id'])) {
            $creds = $this->webhooks->resolveProviderCredentials($companyId, $data['provider']);
            $gatewayCheck = $this->webhooks->gateway($data['provider'])->verifyTransactionStatus($creds, $data['session_id']);
            $paid = (bool) ($gatewayCheck['paid'] ?? false);
        }

        return response()->json([
            'data' => [
                'verified_paid' => $paid,
                'settlement_status' => $paid ? 'paid' : 'pending_webhook_verification',
                'reference_type' => $data['reference_type'],
                'reference_id' => (int) $data['reference_id'],
            ],
        ]);
    }

    public function refund(Request $request): JsonResponse
    {
        $user = $request->user();
        $companyId = (int) $this->context->companyId();
        if (! $this->rbac->hasPermission($user, 'Sale', 'delete') && ! $this->rbac->hasPermission($user, 'POS', 'add')) {
            return response()->json(['message' => 'Permission denied.'], 403);
        }

        $data = $request->validate([
            'provider' => ['required', 'in:stripe,paypal,razorpay'],
            'transaction_id' => ['required', 'string', 'max:128'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'currency' => ['nullable', 'string', 'size:3'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $creds = $this->webhooks->resolveProviderCredentials($companyId, $data['provider']);
        $currency = strtoupper((string) ($data['currency'] ?? $creds['_company_currency'] ?? 'USD'));
        $result = $this->webhooks->gateway($data['provider'])->refund(
            $creds,
            $data['transaction_id'],
            Money::normalize((string) $data['amount'], 2),
            $currency,
            $data['reason']
        );

        $this->rbac->recordAudit($user->id, 'payment_gateway_refund', json_encode([
            'provider' => $data['provider'],
            'transaction_id' => $data['transaction_id'],
            'refund_id' => $result['refund_id'] ?? '',
            'amount' => $data['amount'],
        ], JSON_THROW_ON_ERROR), $this->context->outletId());

        return response()->json(['data' => $result]);
    }

    public function saasPlans(): JsonResponse
    {
        $plans = DB::table('tbl_pricing_plans')
            ->where('del_status', 'Live')
            ->orderBy('id')
            ->get();

        return response()->json(['data' => $plans]);
    }

    public function saasHistory(): JsonResponse
    {
        $companyId = (int) $this->context->companyId();
        $rows = DB::table('tbl_payment_histories')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderByDesc('id')
            ->get();

        return response()->json(['data' => $rows]);
    }

    public function webhook(Request $request, string $provider, int $company): JsonResponse
    {
        $headers = [];
        foreach ($request->headers->all() as $key => $values) {
            $headers[strtolower($key)] = (string) ($values[0] ?? '');
        }

        try {
            $result = $this->webhooks->handleWebhook(
                $company,
                $provider,
                $request->getContent(),
                $headers
            );

            return response()->json(['data' => $result], 200);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        }
    }
}
