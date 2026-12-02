<?php

namespace App\Domain\Payments\Contracts;

interface PaymentGatewayInterface
{
    public function provider(): string;

    /**
     * @param  array<string, mixed>  $credentials
     * @param  array<string, mixed>  $intent
     * @return array<string, mixed>
     */
    public function createCheckout(array $credentials, array $intent): array;

    /**
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $credentials
     * @return array<string, mixed>
     */
    public function verifyWebhookSignature(string $payload, array $headers, array $credentials): array;

    /**
     * @param  array<string, mixed>  $credentials
     * @return array<string, mixed>
     */
    public function verifyTransactionStatus(array $credentials, string $externalReference): array;

    /**
     * @param  array<string, mixed>  $credentials
     * @return array<string, mixed>
     */
    public function refund(array $credentials, string $externalTransactionId, string $amount, string $currency, string $reason): array;
}
