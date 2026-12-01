<?php

namespace App\Domain\Payments\Adapters;

use App\Domain\Finance\Support\Money;
use App\Domain\Payments\Contracts\PaymentGatewayInterface;
use App\Domain\Payments\Exceptions\InvalidPaymentSignatureException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class RazorpayGatewayAdapter implements PaymentGatewayInterface
{
    public function provider(): string
    {
        return 'razorpay';
    }

    public function createCheckout(array $credentials, array $intent): array
    {
        $keyId = (string) ($credentials['key_id'] ?? '');
        $keySecret = (string) ($credentials['key_secret'] ?? '');
        if ($keyId === '' || $keySecret === '') {
            throw new RuntimeException('Razorpay key_id/key_secret are not configured.');
        }

        $paise = (int) Money::mul((string) $intent['amount'], '100', 0);

        $response = Http::withBasicAuth($keyId, $keySecret)
            ->timeout(15)
            ->post('https://api.razorpay.com/v1/orders', [
                'amount' => $paise,
                'currency' => strtoupper((string) ($intent['currency'] ?? 'INR')),
                'receipt' => (string) $intent['reference_type'].':'.(string) $intent['reference_id'],
                'notes' => [
                    'company_id' => (string) $intent['company_id'],
                    'outlet_id' => (string) ($intent['outlet_id'] ?? 0),
                    'reference_type' => (string) $intent['reference_type'],
                    'reference_id' => (string) $intent['reference_id'],
                ],
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Razorpay order creation failed: '.$response->status());
        }

        $body = $response->json();

        return [
            'provider' => 'razorpay',
            'session_id' => (string) ($body['id'] ?? ''),
            'checkout_url' => '',
            'status' => (string) ($body['status'] ?? 'created'),
        ];
    }

    public function verifyWebhookSignature(string $payload, array $headers, array $credentials): array
    {
        $webhookSecret = (string) ($credentials['webhook_secret'] ?? '');
        $sig = (string) ($headers['x-razorpay-signature'] ?? '');

        if ($webhookSecret === '' || $sig === '') {
            throw new InvalidPaymentSignatureException('Missing Razorpay webhook signature or secret.');
        }

        $expected = hash_hmac('sha256', $payload, $webhookSecret);
        if (! hash_equals($expected, $sig)) {
            throw new InvalidPaymentSignatureException('Invalid Razorpay webhook signature.');
        }

        $decoded = json_decode($payload, true);
        if (! is_array($decoded)) {
            throw new InvalidPaymentSignatureException('Malformed Razorpay webhook JSON.');
        }

        $entity = $decoded['payload']['payment']['entity'] ?? ($decoded['payload']['order']['entity'] ?? []);
        $notes = is_array($entity['notes'] ?? null) ? $entity['notes'] : [];

        return [
            'event_id' => (string) ($decoded['event_id'] ?? ($headers['x-razorpay-event-id'] ?? ($entity['id'] ?? ''))),
            'event_type' => (string) ($decoded['event'] ?? ''),
            'company_id' => isset($notes['company_id']) ? (int) $notes['company_id'] : null,
            'outlet_id' => isset($notes['outlet_id']) ? (int) $notes['outlet_id'] : null,
            'reference_type' => (string) ($notes['reference_type'] ?? 'sale'),
            'reference_id' => isset($notes['reference_id']) ? (int) $notes['reference_id'] : 0,
            'amount' => Money::div((string) ($entity['amount'] ?? 0), '100', 4),
            'currency' => strtoupper((string) ($entity['currency'] ?? '')),
            'payment_status' => (string) ($entity['status'] ?? ''),
            'transaction_id' => (string) ($entity['id'] ?? ''),
            'raw' => $decoded,
        ];
    }

    public function verifyTransactionStatus(array $credentials, string $externalReference): array
    {
        $keyId = (string) ($credentials['key_id'] ?? '');
        $keySecret = (string) ($credentials['key_secret'] ?? '');
        if ($keyId === '' || $keySecret === '') {
            throw new RuntimeException('Razorpay credentials are not configured.');
        }

        $response = Http::withBasicAuth($keyId, $keySecret)
            ->timeout(15)
            ->get('https://api.razorpay.com/v1/orders/'.urlencode($externalReference));

        if (! $response->successful()) {
            throw new RuntimeException('Razorpay order verification failed: '.$response->status());
        }

        $body = $response->json();

        return [
            'paid' => ($body['status'] ?? '') === 'paid',
            'status' => (string) ($body['status'] ?? 'unknown'),
            'amount' => Money::div((string) ($body['amount'] ?? 0), '100', 4),
            'currency' => strtoupper((string) ($body['currency'] ?? '')),
            'transaction_id' => $externalReference,
        ];
    }

    public function refund(array $credentials, string $externalTransactionId, string $amount, string $currency, string $reason): array
    {
        $keyId = (string) ($credentials['key_id'] ?? '');
        $keySecret = (string) ($credentials['key_secret'] ?? '');
        if ($keyId === '' || $keySecret === '') {
            throw new RuntimeException('Razorpay credentials are not configured.');
        }

        $response = Http::withBasicAuth($keyId, $keySecret)
            ->timeout(15)
            ->post('https://api.razorpay.com/v1/payments/'.urlencode($externalTransactionId).'/refund', [
                'amount' => (int) Money::mul($amount, '100', 0),
                'notes' => ['reason' => $reason],
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Razorpay refund failed: '.$response->status());
        }

        $body = $response->json();

        return [
            'refund_id' => (string) ($body['id'] ?? ''),
            'status' => (string) ($body['status'] ?? 'processed'),
        ];
    }
}
