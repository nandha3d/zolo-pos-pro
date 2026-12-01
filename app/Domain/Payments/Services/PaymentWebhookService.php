<?php

namespace App\Domain\Payments\Services;

use App\Domain\Finance\Support\Money;
use App\Domain\Payments\Adapters\PayPalGatewayAdapter;
use App\Domain\Payments\Adapters\RazorpayGatewayAdapter;
use App\Domain\Payments\Adapters\StripeGatewayAdapter;
use App\Domain\Payments\Contracts\PaymentGatewayInterface;
use App\Domain\Payments\Exceptions\InvalidPaymentSignatureException;
use App\Domain\Settings\Services\TenantSettingsResolver;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Cryptographically verifies payment webhooks, prevents duplicate event replay,
 * enforces strict amount/currency/tenant matching, and updates order or SaaS ledgers.
 */
final class PaymentWebhookService
{
    public function __construct(
        private readonly TenantSettingsResolver $settings,
        private readonly StripeGatewayAdapter $stripe,
        private readonly PayPalGatewayAdapter $paypal,
        private readonly RazorpayGatewayAdapter $razorpay,
    ) {}

    public function gateway(string $provider): PaymentGatewayInterface
    {
        return match (strtolower($provider)) {
            'stripe' => $this->stripe,
            'paypal' => $this->paypal,
            'razorpay' => $this->razorpay,
            default => throw new NotFoundHttpException("Unsupported payment provider: {$provider}"),
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function resolveProviderCredentials(int $companyId, string $provider): array
    {
        $company = DB::table('tbl_companies')->where('id', $companyId)->where('del_status', 'Live')->first();
        if ($company === null) {
            throw new NotFoundHttpException('Company not found.');
        }

        $decoded = $this->settings->decryptSecretPayload($company->payment_settings ?? null);
        $providerKey = strtolower($provider);
        $creds = is_array($decoded[$providerKey] ?? null) ? $decoded[$providerKey] : [];
        $creds['_company_currency'] = $this->normalizeIsoCurrency(
            (string) ($creds['currency'] ?? $decoded['currency'] ?? $company->currency ?? 'USD')
        );

        return $creds;
    }

    /**
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    public function handleWebhook(int $companyId, string $provider, string $rawPayload, array $headers): array
    {
        $gateway = $this->gateway($provider);
        $creds = $this->resolveProviderCredentials($companyId, $provider);

        $event = $gateway->verifyWebhookSignature($rawPayload, $headers, $creds);

        $eventId = trim((string) ($event['event_id'] ?? ''));
        if ($eventId === '') {
            throw new InvalidPaymentSignatureException('Webhook event is missing event_id.');
        }

        if ($event['company_id'] !== null && (int) $event['company_id'] !== $companyId) {
            throw ValidationException::withMessages([
                'company_id' => ['Webhook tenant mismatch: event does not belong to target company.'],
            ]);
        }

        $referenceType = (string) ($event['reference_type'] ?? 'sale');
        $referenceId = (int) ($event['reference_id'] ?? 0);
        if ($referenceId <= 0) {
            throw ValidationException::withMessages([
                'reference_id' => ['Webhook event is missing valid reference_id.'],
            ]);
        }

        $expectedCurrency = (string) ($creds['_company_currency'] ?? 'USD');
        $eventCurrency = strtoupper((string) ($event['currency'] ?? ''));
        $eventAmount = Money::normalize((string) ($event['amount'] ?? '0'), 2);

        if ($eventCurrency === '' || $eventCurrency !== $expectedCurrency) {
            throw ValidationException::withMessages([
                'currency' => ["Currency mismatch: expected {$expectedCurrency}, got {$eventCurrency}."],
            ]);
        }

        return DB::transaction(function () use (
            $companyId,
            $gateway,
            $eventId,
            $referenceType,
            $referenceId,
            $eventAmount,
            $eventCurrency,
            $event
        ): array {
            $existing = DB::table('zolo_payment_webhook_events')
                ->where('provider', $gateway->provider())
                ->where('provider_event_id', $eventId)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                return [
                    'status' => 'already_processed',
                    'idempotent' => true,
                    'event_id' => $eventId,
                    'reference_type' => $referenceType,
                    'reference_id' => $referenceId,
                ];
            }

            if ($referenceType === 'saas_plan') {
                $this->assertSaasAmountMatches($referenceId, $eventAmount, $event);
            } else {
                $this->assertSaleAmountMatches($companyId, $referenceId, $eventAmount);
            }

            try {
                DB::table('zolo_payment_webhook_events')->insert([
                    'provider' => $gateway->provider(),
                    'provider_event_id' => $eventId,
                    'company_id' => $companyId,
                    'outlet_id' => $event['outlet_id'] ?? null,
                    'reference_type' => $referenceType,
                    'reference_id' => $referenceId,
                    'amount' => (float) $eventAmount,
                    'currency' => $eventCurrency,
                    'status' => 'processed',
                    'payload' => json_encode($event['raw'], JSON_THROW_ON_ERROR),
                    'processed_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } catch (QueryException $e) {
                if ((string) $e->getCode() === '23000') {
                    return [
                        'status' => 'already_processed',
                        'idempotent' => true,
                        'event_id' => $eventId,
                        'reference_type' => $referenceType,
                        'reference_id' => $referenceId,
                    ];
                }

                throw $e;
            }

            if ($referenceType === 'saas_plan') {
                $this->applySaasPlanPayment($companyId, $referenceId, $gateway->provider(), $eventAmount, $event);
            } else {
                $this->applySalePayment($companyId, $referenceId, $gateway->provider(), $eventAmount, $event);
            }

            return [
                'status' => 'processed',
                'idempotent' => false,
                'event_id' => $eventId,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'amount' => $eventAmount,
                'currency' => $eventCurrency,
            ];
        });
    }

    public function normalizeIsoCurrency(string $raw): string
    {
        $trimmed = strtoupper(trim($raw));

        return match ($trimmed) {
            '$', 'US$', 'USD' => 'USD',
            '€', 'EUR' => 'EUR',
            '£', 'GBP' => 'GBP',
            '₹', 'RS', 'INR' => 'INR',
            'SAR', 'SR', '﷼' => 'SAR',
            'AED' => 'AED',
            default => strlen($trimmed) === 3 ? $trimmed : 'USD',
        };
    }

    private function assertSaleAmountMatches(int $companyId, int $saleId, string $eventAmount): void
    {
        $sale = DB::table('tbl_sales')
            ->where('id', $saleId)
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->lockForUpdate()
            ->first();

        if ($sale === null) {
            throw ValidationException::withMessages(['reference_id' => ['Target sale not found for tenant.']]);
        }

        $due = Money::normalize((string) ($sale->due_amount ?? '0'), 2);
        $expected = Money::compare($due, '0.00', 2) > 0
            ? $due
            : Money::normalize((string) ($sale->total_payable ?? '0'), 2);

        if (! Money::equals($eventAmount, $expected, 2)) {
            throw ValidationException::withMessages([
                'amount' => ["Amount mismatch for sale {$saleId}: expected {$expected}, got {$eventAmount}."],
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function assertSaasAmountMatches(int $planId, string $eventAmount, array $event): void
    {
        $plan = DB::table('tbl_pricing_plans')->where('id', $planId)->where('del_status', 'Live')->first();
        if ($plan === null) {
            throw ValidationException::withMessages(['reference_id' => ['Pricing plan not found.']]);
        }

        $monthly = Money::normalize((string) ($plan->monthly_cost ?? '0'), 2);
        $yearly = Money::normalize((string) ($plan->price_for_month2 ?? '0'), 2);

        if (! Money::equals($eventAmount, $monthly, 2) && (Money::compare($yearly, '0.00', 2) <= 0 || ! Money::equals($eventAmount, $yearly, 2))) {
            throw ValidationException::withMessages([
                'amount' => ["Amount mismatch for SaaS plan {$planId}: got {$eventAmount}, expected {$monthly}."],
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function applySalePayment(int $companyId, int $saleId, string $provider, string $amount, array $event): void
    {
        $sale = DB::table('tbl_sales')->where('id', $saleId)->where('company_id', $companyId)->lockForUpdate()->first();
        if ($sale === null) {
            throw new RuntimeException('Sale disappeared inside transaction.');
        }

        $pm = DB::table('tbl_payment_methods')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderByDesc('id')
            ->first();

        DB::table('tbl_sale_payments')->insert([
            'payment_id' => (int) ($pm->id ?? 1),
            'payment_name' => ucfirst($provider).' Online',
            'amount' => (float) $amount,
            'sale_id' => $saleId,
            'del_status' => 'Live',
            'counter_id' => (int) ($sale->counter_id ?? 0),
            'user_id' => (int) ($sale->user_id ?? 0),
            'outlet_id' => (int) ($sale->outlet_id ?? 0),
        ]);

        $newPaid = Money::add((string) ($sale->paid_amount ?? '0'), $amount, 2);
        $totalPayable = Money::normalize((string) ($sale->total_payable ?? '0'), 2);
        $newDue = Money::compare($totalPayable, $newPaid, 2) > 0
            ? Money::sub($totalPayable, $newPaid, 2)
            : '0.00';

        DB::table('tbl_sales')->where('id', $saleId)->update([
            'paid_amount' => (float) $newPaid,
            'due_amount' => (float) $newDue,
        ]);

        DB::table('zolo_outbox_events')->insert([
            'company_id' => $companyId,
            'outlet_id' => (int) ($sale->outlet_id ?? 0),
            'aggregate_type' => 'sale_payment',
            'aggregate_id' => $saleId,
            'event_type' => "payment.{$provider}.captured",
            'payload' => json_encode([
                'sale_id' => $saleId,
                'amount' => $amount,
                'transaction_id' => $event['transaction_id'] ?? '',
            ], JSON_THROW_ON_ERROR),
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function applySaasPlanPayment(int $companyId, int $planId, string $provider, string $amount, array $event): void
    {
        $plan = DB::table('tbl_pricing_plans')->where('id', $planId)->first();
        if ($plan === null) {
            throw new RuntimeException('Pricing plan disappeared inside transaction.');
        }

        $transId = (string) ($event['transaction_id'] ?? $event['event_id']);
        $isYearly = Money::compare((string) ($plan->price_for_month2 ?? '0'), '0.00', 2) > 0
            && Money::equals($amount, Money::normalize((string) $plan->price_for_month2, 2), 2);
        $accessDays = $isYearly ? '365' : '30';

        DB::table('tbl_payment_histories')->insert([
            'payment_type' => ucfirst($provider),
            'company_id' => $companyId,
            'payment_date' => now()->format('Y-m-d'),
            'amount' => (float) $amount,
            'trans_id' => substr($transId, 0, 100),
            'json_details' => json_encode([
                'plan_id' => $planId,
                'provider' => $provider,
                'event_id' => $event['event_id'] ?? '',
            ], JSON_THROW_ON_ERROR),
            'del_status' => 'Live',
        ]);

        DB::table('tbl_companies')->where('id', $companyId)->update([
            'plan_id' => $planId,
            'monthly_cost' => (float) $amount,
            'number_of_maximum_users' => (string) ($plan->number_of_maximum_users ?? '100'),
            'number_of_maximum_outlets' => (string) ($plan->number_of_maximum_outlets ?? '10'),
            'number_of_maximum_invoices' => (string) ($plan->number_of_maximum_invoices ?? '10000'),
            'access_day' => $accessDays,
            'payment_clear' => 'Yes',
            'is_block_all_user' => 'No',
            'is_active' => 1,
        ]);

        DB::table('zolo_outbox_events')->insert([
            'company_id' => $companyId,
            'outlet_id' => null,
            'aggregate_type' => 'saas_subscription',
            'aggregate_id' => $planId,
            'event_type' => "saas.{$provider}.renewed",
            'payload' => json_encode([
                'company_id' => $companyId,
                'plan_id' => $planId,
                'amount' => $amount,
                'access_day' => $accessDays,
            ], JSON_THROW_ON_ERROR),
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
