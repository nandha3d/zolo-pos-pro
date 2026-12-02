<?php

namespace App\Domain\Payments\Adapters;

use App\Domain\Finance\Support\Money;
use App\Domain\Payments\Contracts\PaymentGatewayInterface;
use App\Domain\Payments\Exceptions\InvalidPaymentSignatureException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class PayPalGatewayAdapter implements PaymentGatewayInterface
{
    public function provider(): string
    {
        return 'paypal';
    }

    public function createCheckout(array $credentials, array $intent): array
    {
        $token = $this->fetchAccessToken($credentials);
        $base = $this->baseUrl($credentials);

        $response = Http::withToken($token)
            ->timeout(15)
            ->post("{$base}/v2/checkout/orders", [
                'intent' => 'CAPTURE',
                'purchase_units' => [[
                    'reference_id' => (string) $intent['reference_type'].':'.(string) $intent['reference_id'],
                    'custom_id' => json_encode([
                        'company_id' => (int) $intent['company_id'],
                        'outlet_id' => (int) ($intent['outlet_id'] ?? 0),
                        'reference_type' => (string) $intent['reference_type'],
                        'reference_id' => (int) $intent['reference_id'],
                    ], JSON_THROW_ON_ERROR),
                    'amount' => [
                        'currency_code' => strtoupper((string) ($intent['currency'] ?? 'USD')),
                        'value' => Money::normalize((string) $intent['amount'], 2),
                    ],
                ]],
                'application_context' => [
                    'return_url' => (string) $intent['success_url'],
                    'cancel_url' => (string) $intent['cancel_url'],
                ],
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('PayPal order creation failed: '.$response->status());
        }

        $body = $response->json();
        $approveUrl = '';
        foreach ($body['links'] ?? [] as $link) {
            if (($link['rel'] ?? '') === 'approve') {
                $approveUrl = (string) ($link['href'] ?? '');
                break;
            }
        }

        return [
            'provider' => 'paypal',
            'session_id' => (string) ($body['id'] ?? ''),
            'checkout_url' => $approveUrl,
            'status' => (string) ($body['status'] ?? 'CREATED'),
        ];
    }

    public function verifyWebhookSignature(string $payload, array $headers, array $credentials): array
    {
        $hmacSecret = (string) ($credentials['webhook_hmac_secret'] ?? '');
        $hmacSig = (string) ($headers['x-paypal-hmac-sha256'] ?? '');
        $webhookId = (string) ($credentials['webhook_id'] ?? '');
        $transmissionSig = (string) ($headers['paypal-transmission-sig'] ?? '');

        $decoded = json_decode($payload, true);
        if (! is_array($decoded)) {
            throw new InvalidPaymentSignatureException('Malformed PayPal webhook JSON.');
        }

        $verified = false;

        if ($hmacSecret !== '' && $hmacSig !== '') {
            $expected = hash_hmac('sha256', $payload, $hmacSecret);
            $verified = hash_equals($expected, $hmacSig);
        } elseif ($webhookId !== '' && $transmissionSig !== '') {
            $token = $this->fetchAccessToken($credentials);
            $base = $this->baseUrl($credentials);
            $verifyRes = Http::withToken($token)->timeout(15)->post("{$base}/v1/notifications/verify-webhook-signature", [
                'auth_algo' => (string) ($headers['paypal-auth-algo'] ?? ''),
                'cert_url' => (string) ($headers['paypal-cert-url'] ?? ''),
                'transmission_id' => (string) ($headers['paypal-transmission-id'] ?? ''),
                'transmission_sig' => $transmissionSig,
                'transmission_time' => (string) ($headers['paypal-transmission-time'] ?? ''),
                'webhook_id' => $webhookId,
                'webhook_event' => $decoded,
            ]);
            $verified = $verifyRes->successful() && ($verifyRes->json('verification_status') === 'SUCCESS');
        }

        if (! $verified) {
            throw new InvalidPaymentSignatureException('Invalid PayPal webhook signature.');
        }

        $resource = is_array($decoded['resource'] ?? null) ? $decoded['resource'] : [];
        $custom = json_decode((string) ($resource['custom_id'] ?? '{}'), true);
        if (! is_array($custom)) {
            $custom = [];
        }
        $amountObj = $resource['amount'] ?? ($resource['purchase_units'][0]['amount'] ?? []);

        return [
            'event_id' => (string) ($decoded['id'] ?? ''),
            'event_type' => (string) ($decoded['event_type'] ?? ''),
            'company_id' => isset($custom['company_id']) ? (int) $custom['company_id'] : null,
            'outlet_id' => isset($custom['outlet_id']) ? (int) $custom['outlet_id'] : null,
            'reference_type' => (string) ($custom['reference_type'] ?? 'sale'),
            'reference_id' => isset($custom['reference_id']) ? (int) $custom['reference_id'] : 0,
            'amount' => Money::normalize((string) ($amountObj['value'] ?? $amountObj['total'] ?? '0'), 4),
            'currency' => strtoupper((string) ($amountObj['currency_code'] ?? $amountObj['currency'] ?? '')),
            'payment_status' => (string) ($resource['status'] ?? ''),
            'transaction_id' => (string) ($resource['id'] ?? ''),
            'raw' => $decoded,
        ];
    }

    public function verifyTransactionStatus(array $credentials, string $externalReference): array
    {
        $token = $this->fetchAccessToken($credentials);
        $base = $this->baseUrl($credentials);

        $response = Http::withToken($token)
            ->timeout(15)
            ->get("{$base}/v2/checkout/orders/".urlencode($externalReference));

        if (! $response->successful()) {
            throw new RuntimeException('PayPal order check failed: '.$response->status());
        }

        $body = $response->json();
        $unit = $body['purchase_units'][0]['amount'] ?? [];

        return [
            'paid' => in_array((string) ($body['status'] ?? ''), ['COMPLETED', 'APPROVED'], true)
                && (string) ($body['status'] ?? '') === 'COMPLETED',
            'status' => (string) ($body['status'] ?? 'UNKNOWN'),
            'amount' => Money::normalize((string) ($unit['value'] ?? '0'), 4),
            'currency' => strtoupper((string) ($unit['currency_code'] ?? '')),
            'transaction_id' => $externalReference,
        ];
    }

    public function refund(array $credentials, string $externalTransactionId, string $amount, string $currency, string $reason): array
    {
        $token = $this->fetchAccessToken($credentials);
        $base = $this->baseUrl($credentials);

        $response = Http::withToken($token)
            ->timeout(15)
            ->post("{$base}/v2/payments/captures/".urlencode($externalTransactionId).'/refund', [
                'amount' => [
                    'value' => Money::normalize($amount, 2),
                    'currency_code' => strtoupper($currency),
                ],
                'note_to_payer' => $reason,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('PayPal refund failed: '.$response->status());
        }

        $body = $response->json();

        return [
            'refund_id' => (string) ($body['id'] ?? ''),
            'status' => (string) ($body['status'] ?? 'PENDING'),
        ];
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    private function baseUrl(array $credentials): string
    {
        return ($credentials['mode'] ?? 'sandbox') === 'live'
            ? 'https://api-m.paypal.com'
            : 'https://api-m.sandbox.paypal.com';
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    private function fetchAccessToken(array $credentials): string
    {
        $clientId = (string) ($credentials['client_id'] ?? '');
        $secret = (string) ($credentials['client_secret'] ?? '');
        if ($clientId === '' || $secret === '') {
            throw new RuntimeException('PayPal client_id/client_secret are not configured.');
        }

        $response = Http::withBasicAuth($clientId, $secret)
            ->asForm()
            ->timeout(15)
            ->post($this->baseUrl($credentials).'/v1/oauth2/token', [
                'grant_type' => 'client_credentials',
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('PayPal OAuth failed: '.$response->status());
        }

        return (string) $response->json('access_token');
    }
}
