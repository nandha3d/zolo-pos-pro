<?php

namespace App\Domain\Payments\Adapters;

use App\Domain\Finance\Support\Money;
use App\Domain\Payments\Contracts\PaymentGatewayInterface;
use App\Domain\Payments\Exceptions\InvalidPaymentSignatureException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Stripe\Exception\SignatureVerificationException;
use Stripe\WebhookSignature;

final class StripeGatewayAdapter implements PaymentGatewayInterface
{
    public function provider(): string
    {
        return 'stripe';
    }

    public function createCheckout(array $credentials, array $intent): array
    {
        $secretKey = (string) ($credentials['secret_key'] ?? '');
        if ($secretKey === '') {
            throw new RuntimeException('Stripe secret_key is not configured.');
        }

        $currency = strtolower((string) ($intent['currency'] ?? 'usd'));
        $minorAmount = (int) Money::mul((string) $intent['amount'], '100', 0);

        $response = Http::withToken($secretKey)
            ->asForm()
            ->timeout(15)
            ->post('https://api.stripe.com/v1/checkout/sessions', [
                'mode' => 'payment',
                'success_url' => (string) $intent['success_url'],
                'cancel_url' => (string) $intent['cancel_url'],
                'client_reference_id' => (string) $intent['reference_type'].':'.(string) $intent['reference_id'],
                'line_items[0][quantity]' => 1,
                'line_items[0][price_data][currency]' => $currency,
                'line_items[0][price_data][unit_amount]' => $minorAmount,
                'line_items[0][price_data][product_data][name]' => (string) ($intent['description'] ?? 'Zolo POS Payment'),
                'metadata[company_id]' => (string) $intent['company_id'],
                'metadata[outlet_id]' => (string) ($intent['outlet_id'] ?? 0),
                'metadata[reference_type]' => (string) $intent['reference_type'],
                'metadata[reference_id]' => (string) $intent['reference_id'],
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Stripe checkout creation failed: '.$response->status());
        }

        $body = $response->json();

        return [
            'provider' => 'stripe',
            'session_id' => (string) ($body['id'] ?? ''),
            'checkout_url' => (string) ($body['url'] ?? ''),
            'status' => (string) ($body['payment_status'] ?? 'unpaid'),
        ];
    }

    public function verifyWebhookSignature(string $payload, array $headers, array $credentials): array
    {
        $webhookSecret = (string) ($credentials['webhook_secret'] ?? '');
        $sigHeader = (string) ($headers['stripe-signature'] ?? '');

        if ($webhookSecret === '' || $sigHeader === '') {
            throw new InvalidPaymentSignatureException('Missing Stripe signature header or webhook secret.');
        }

        try {
            WebhookSignature::verifyHeader($payload, $sigHeader, $webhookSecret, 300);
        } catch (SignatureVerificationException $e) {
            throw new InvalidPaymentSignatureException('Invalid Stripe webhook signature: '.$e->getMessage(), $e);
        }

        $decoded = json_decode($payload, true);
        if (! is_array($decoded)) {
            throw new InvalidPaymentSignatureException('Malformed Stripe webhook JSON payload.');
        }

        $obj = $decoded['data']['object'] ?? [];
        $meta = is_array($obj['metadata'] ?? null) ? $obj['metadata'] : [];
        $minorAmount = $obj['amount_total'] ?? $obj['amount_received'] ?? $obj['amount'] ?? 0;

        return [
            'event_id' => (string) ($decoded['id'] ?? ''),
            'event_type' => (string) ($decoded['type'] ?? ''),
            'company_id' => isset($meta['company_id']) ? (int) $meta['company_id'] : null,
            'outlet_id' => isset($meta['outlet_id']) ? (int) $meta['outlet_id'] : null,
            'reference_type' => (string) ($meta['reference_type'] ?? 'sale'),
            'reference_id' => isset($meta['reference_id']) ? (int) $meta['reference_id'] : 0,
            'amount' => Money::div((string) $minorAmount, '100', 4),
            'currency' => strtoupper((string) ($obj['currency'] ?? '')),
            'payment_status' => (string) ($obj['payment_status'] ?? $obj['status'] ?? ''),
            'transaction_id' => (string) ($obj['payment_intent'] ?? $obj['id'] ?? ''),
            'raw' => $decoded,
        ];
    }

    public function verifyTransactionStatus(array $credentials, string $externalReference): array
    {
        $secretKey = (string) ($credentials['secret_key'] ?? '');
        if ($secretKey === '') {
            throw new RuntimeException('Stripe secret_key is not configured.');
        }

        $response = Http::withToken($secretKey)
            ->timeout(15)
            ->get('https://api.stripe.com/v1/checkout/sessions/'.urlencode($externalReference));

        if (! $response->successful()) {
            throw new RuntimeException('Stripe verification failed: '.$response->status());
        }

        $body = $response->json();

        return [
            'paid' => ($body['payment_status'] ?? '') === 'paid',
            'status' => (string) ($body['payment_status'] ?? 'unknown'),
            'amount' => Money::div((string) ($body['amount_total'] ?? 0), '100', 4),
            'currency' => strtoupper((string) ($body['currency'] ?? '')),
            'transaction_id' => (string) ($body['payment_intent'] ?? $externalReference),
        ];
    }

    public function refund(array $credentials, string $externalTransactionId, string $amount, string $currency, string $reason): array
    {
        $secretKey = (string) ($credentials['secret_key'] ?? '');
        if ($secretKey === '') {
            throw new RuntimeException('Stripe secret_key is not configured.');
        }

        $response = Http::withToken($secretKey)
            ->asForm()
            ->timeout(15)
            ->post('https://api.stripe.com/v1/refunds', [
                'payment_intent' => $externalTransactionId,
                'amount' => (int) Money::mul($amount, '100', 0),
                'reason' => 'requested_by_customer',
                'metadata[note]' => $reason,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Stripe refund failed: '.$response->status());
        }

        $body = $response->json();

        return [
            'refund_id' => (string) ($body['id'] ?? ''),
            'status' => (string) ($body['status'] ?? 'pending'),
        ];
    }
}
