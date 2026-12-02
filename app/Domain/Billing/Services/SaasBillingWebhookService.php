<?php

namespace App\Domain\Billing\Services;

use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Isolated SaaS platform billing webhook processor.
 * Uses strictly separate platform billing credentials (`config('zolo.saas_billing')`),
 * never merchant POS gateway secrets.
 */
final class SaasBillingWebhookService
{
    public function __construct(
        private readonly EntitlementService $entitlements,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(string $provider, Request $request): array
    {
        $rawBody = $request->getContent();
        $this->verifySignature($provider, $request, $rawBody);

        /** @var array<string, mixed>|null $payload */
        $payload = json_decode($rawBody, true);
        if (! is_array($payload)) {
            throw new RuntimeException('Malformed JSON webhook payload.', 400);
        }

        $providerAccount = (string) ($payload['provider_account'] ?? 'default');
        $environment = (string) ($payload['environment'] ?? 'live');
        $eventId = trim((string) ($payload['event_id'] ?? $payload['id'] ?? ''));
        $eventType = trim((string) ($payload['event_type'] ?? $payload['type'] ?? ''));

        if ($eventId === '' || $eventType === '') {
            throw new RuntimeException('Missing provider event_id or event_type.', 422);
        }

        $invoiceNumber = trim((string) ($payload['invoice_number'] ?? ''));
        $providerPaymentId = isset($payload['payment_id']) && trim((string) $payload['payment_id']) !== ''
            ? trim((string) $payload['payment_id'])
            : null;
        $currency = strtoupper(trim((string) ($payload['currency'] ?? '')));
        $amountMinor = isset($payload['amount_minor']) ? (int) $payload['amount_minor'] : -1;
        $companyId = isset($payload['company_id']) ? (int) $payload['company_id'] : 0;

        if ($invoiceNumber === '' || $currency === '' || $amountMinor < 0 || $companyId <= 0) {
            throw new RuntimeException('Webhook payload missing invoice_number, currency, amount_minor, or company_id.', 422);
        }

        return DB::transaction(function () use (
            $provider,
            $providerAccount,
            $environment,
            $eventId,
            $eventType,
            $rawBody,
            $invoiceNumber,
            $providerPaymentId,
            $currency,
            $amountMinor,
            $companyId,
            $payload,
        ): array {
            $now = now();

            try {
                DB::table('saas_provider_events')->insert([
                    'provider' => $provider,
                    'provider_account' => $providerAccount,
                    'environment' => $environment,
                    'event_id' => $eventId,
                    'event_type' => $eventType,
                    'payload_hash' => hash('sha256', $rawBody),
                    'status' => 'processed',
                    'processed_at' => $now,
                ]);
            } catch (QueryException) {
                return ['duplicate' => true, 'event_id' => $eventId];
            }

            $invoice = DB::table('saas_invoices')
                ->where('invoice_number', $invoiceNumber)
                ->where('company_id', $companyId)
                ->lockForUpdate()
                ->first();

            if ($invoice === null) {
                throw new RuntimeException('Referenced SaaS invoice not found for tenant.', 404);
            }

            if (strtoupper((string) $invoice->currency_code) !== $currency) {
                throw new RuntimeException("Currency mismatch on invoice {$invoiceNumber}.", 422);
            }

            $sub = DB::table('saas_subscriptions')
                ->where('id', $invoice->subscription_id)
                ->where('company_id', $companyId)
                ->lockForUpdate()
                ->first();

            if ($sub === null) {
                throw new RuntimeException('Referenced SaaS subscription not found.', 404);
            }

            if ($eventType === 'payment.captured') {
                return $this->applyCapturedPayment($provider, $providerAccount, $environment, $providerPaymentId, $amountMinor, $currency, $invoice, $sub);
            }

            if ($eventType === 'payment.failed') {
                DB::table('saas_payment_attempts')->insert([
                    'invoice_id' => $invoice->id,
                    'company_id' => $companyId,
                    'provider' => $provider,
                    'provider_account' => $providerAccount,
                    'environment' => $environment,
                    'provider_payment_id' => $providerPaymentId,
                    'amount_minor' => $amountMinor,
                    'currency_code' => $currency,
                    'status' => 'failed',
                    'failure_reason' => substr((string) ($payload['failure_reason'] ?? 'payment_failed'), 0, 255),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $graceDays = (int) config('zolo.saas_billing.grace_period_days', 7);
                DB::table('saas_subscriptions')
                    ->where('id', $sub->id)
                    ->update([
                        'status' => 'grace',
                        'grace_ends_at' => $now->copy()->addDays($graceDays),
                        'updated_at' => $now,
                    ]);

                DB::table('saas_subscription_events')->insert([
                    'company_id' => $companyId,
                    'subscription_id' => $sub->id,
                    'event_type' => 'saas.payment.failed',
                    'from_status' => (string) $sub->status,
                    'to_status' => 'grace',
                    'payload_json' => json_encode(['invoice_number' => $invoiceNumber], JSON_UNESCAPED_SLASHES),
                    'created_at' => $now,
                ]);

                return ['status' => 'grace', 'invoice_number' => $invoiceNumber];
            }

            if (in_array($eventType, ['payment.refunded', 'payment.disputed'], true)) {
                $isDispute = $eventType === 'payment.disputed';
                $targetInvoiceStatus = $isDispute ? 'disputed' : 'refunded';
                $targetSubStatus = $isDispute ? 'suspended' : 'restricted';

                DB::table('saas_payment_attempts')->insert([
                    'invoice_id' => $invoice->id,
                    'company_id' => $companyId,
                    'provider' => $provider,
                    'provider_account' => $providerAccount,
                    'environment' => $environment,
                    'provider_payment_id' => $providerPaymentId,
                    'amount_minor' => $amountMinor,
                    'currency_code' => $currency,
                    'status' => $isDispute ? 'disputed' : 'refunded',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                DB::table('saas_invoices')->where('id', $invoice->id)->update([
                    'status' => $targetInvoiceStatus,
                    'updated_at' => $now,
                ]);

                DB::table('saas_subscriptions')->where('id', $sub->id)->update([
                    'status' => $targetSubStatus,
                    'restricted_at' => $targetSubStatus === 'restricted' ? $now : $sub->restricted_at,
                    'restriction_reason' => $isDispute ? 'Billing dispute recorded.' : 'Subscription payment refunded.',
                    'entitlement_revision' => ((int) $sub->entitlement_revision) + 1,
                    'updated_at' => $now,
                ]);

                if ($targetSubStatus === 'suspended') {
                    DB::table('tbl_companies')->where('id', $companyId)->update(['lifecycle_status' => 'suspended', 'is_active' => 0]);
                }

                DB::table('saas_subscription_events')->insert([
                    'company_id' => $companyId,
                    'subscription_id' => $sub->id,
                    'event_type' => 'saas.'.$eventType,
                    'from_status' => (string) $sub->status,
                    'to_status' => $targetSubStatus,
                    'payload_json' => json_encode(['invoice_number' => $invoiceNumber, 'amount_minor' => $amountMinor], JSON_UNESCAPED_SLASHES),
                    'created_at' => $now,
                ]);

                $this->entitlements->invalidateCache($companyId, (int) $sub->entitlement_revision);

                return ['status' => $targetSubStatus, 'invoice_status' => $targetInvoiceStatus];
            }

            return ['ignored' => true, 'event_type' => $eventType];
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function applyCapturedPayment(
        string $provider,
        string $providerAccount,
        string $environment,
        ?string $providerPaymentId,
        int $amountMinor,
        string $currency,
        object $invoice,
        object $sub,
    ): array {
        $now = now();
        $companyId = (int) $invoice->company_id;

        if ($providerPaymentId === null) {
            throw new RuntimeException('Captured payment event requires provider payment_id.', 422);
        }

        try {
            DB::table('saas_payment_attempts')->insert([
                'invoice_id' => $invoice->id,
                'company_id' => $companyId,
                'provider' => $provider,
                'provider_account' => $providerAccount,
                'environment' => $environment,
                'provider_payment_id' => $providerPaymentId,
                'amount_minor' => $amountMinor,
                'currency_code' => $currency,
                'status' => 'captured',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (QueryException) {
            return ['duplicate_payment' => true, 'provider_payment_id' => $providerPaymentId];
        }

        $newPaidMinor = ((int) $invoice->paid_minor) + $amountMinor;
        $totalMinor = (int) $invoice->total_minor;
        $invoiceStatus = $newPaidMinor >= $totalMinor ? 'paid' : 'partially_paid';

        DB::table('saas_invoices')
            ->where('id', $invoice->id)
            ->update([
                'paid_minor' => $newPaidMinor,
                'status' => $invoiceStatus,
                'paid_at' => $invoiceStatus === 'paid' ? $now : null,
                'updated_at' => $now,
            ]);

        if ($invoiceStatus === 'paid') {
            $oldRev = (int) $sub->entitlement_revision;
            $baseEnd = $sub->current_period_end ? Carbon::parse((string) $sub->current_period_end) : $now;
            $newEnd = $baseEnd->greaterThan($now) ? $baseEnd->addDays(30) : $now->copy()->addDays(30);

            DB::table('saas_subscriptions')
                ->where('id', $sub->id)
                ->update([
                    'status' => 'active',
                    'provider' => $provider,
                    'grace_ends_at' => null,
                    'restricted_at' => null,
                    'restriction_reason' => null,
                    'current_period_start' => $now,
                    'current_period_end' => $newEnd,
                    'entitlement_revision' => $oldRev + 1,
                    'updated_at' => $now,
                ]);

            DB::table('tbl_companies')
                ->where('id', $companyId)
                ->update([
                    'is_active' => 1,
                    'lifecycle_status' => 'active',
                ]);

            DB::table('saas_subscription_events')->insert([
                'company_id' => $companyId,
                'subscription_id' => $sub->id,
                'event_type' => 'saas.payment.captured',
                'from_status' => (string) $sub->status,
                'to_status' => 'active',
                'payload_json' => json_encode([
                    'invoice_number' => $invoice->invoice_number,
                    'provider_payment_id' => $providerPaymentId,
                    'overpaid' => $newPaidMinor > $totalMinor,
                ], JSON_UNESCAPED_SLASHES),
                'created_at' => $now,
            ]);

            DB::table('zolo_outbox_events')->insert([
                'company_id' => $companyId,
                'aggregate_type' => 'saas_subscription',
                'aggregate_id' => $sub->id,
                'event_type' => 'saas.subscription.activated',
                'payload' => json_encode([
                    'subscription_id' => $sub->id,
                    'invoice_number' => $invoice->invoice_number,
                    'overpaid_minor' => max(0, $newPaidMinor - $totalMinor),
                ], JSON_UNESCAPED_SLASHES),
                'status' => 'pending',
                'available_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $this->entitlements->invalidateCache($companyId, $oldRev);
        }

        return [
            'invoice_number' => $invoice->invoice_number,
            'invoice_status' => $invoiceStatus,
            'paid_minor' => $newPaidMinor,
            'overpaid' => $newPaidMinor > $totalMinor,
        ];
    }

    private function verifySignature(string $provider, Request $request, string $rawBody): void
    {
        $secret = match ($provider) {
            'stripe' => (string) config('zolo.saas_billing.stripe_secret'),
            'razorpay' => (string) config('zolo.saas_billing.razorpay_secret'),
            'paypal' => (string) config('zolo.saas_billing.paypal_webhook_id'),
            default => throw new RuntimeException('Unsupported SaaS billing provider.', 404),
        };

        if ($secret === '') {
            throw new RuntimeException('SaaS billing webhook secret is not configured.', 503);
        }

        if ($provider === 'stripe') {
            $sigHeader = (string) $request->header('Stripe-Signature', '');
            $parts = [];
            foreach (explode(',', $sigHeader) as $item) {
                [$k, $v] = array_pad(explode('=', trim($item), 2), 2, '');
                $parts[$k] = $v;
            }
            $ts = $parts['t'] ?? '';
            $v1 = $parts['v1'] ?? '';
            if ($ts === '' || $v1 === '' || abs(time() - (int) $ts) > 300) {
                throw new RuntimeException('Invalid or stale Stripe SaaS webhook signature.', 401);
            }
            $expected = hash_hmac('sha256', "{$ts}.{$rawBody}", $secret);
            if (! hash_equals($expected, $v1)) {
                throw new RuntimeException('Stripe SaaS webhook signature mismatch.', 401);
            }

            return;
        }

        $headerSig = (string) ($request->header('X-Razorpay-Signature') ?: $request->header('X-Zolo-Saas-Signature', ''));
        $expected = hash_hmac('sha256', $rawBody, $secret);
        if ($headerSig === '' || ! hash_equals($expected, $headerSig)) {
            throw new RuntimeException('SaaS webhook signature verification failed.', 401);
        }
    }
}
