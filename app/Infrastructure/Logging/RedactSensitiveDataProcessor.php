<?php

namespace App\Infrastructure\Logging;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/**
 * Redacts credentials, PINs, tokens, payment card fields, and PII secrets before logs hit disk.
 */
final class RedactSensitiveDataProcessor implements ProcessorInterface
{
    private const array SENSITIVE_KEYS = [
        'password',
        'password_confirmation',
        'old_password',
        'new_password',
        'login_pin',
        'old_pin',
        'new_pin',
        'token',
        'access_token',
        'refresh_token',
        'api_key',
        'secret',
        'client_secret',
        'authorization',
        'cookie',
        'card',
        'card_number',
        'cvv',
        'pan',
        'smtp_details',
        'payment_settings',
        'sms_details',
        'whatsapp_app_key',
        'whatsapp_authkey',
        'stripe_secret',
        'razorpay_secret',
    ];

    public function __invoke(LogRecord $record): LogRecord
    {
        $context = $this->redactArray($record->context);
        $extra = $this->redactArray($record->extra);

        return $record->with(context: $context, extra: $extra);
    }

    /**
     * @param  array<string|int, mixed>  $data
     * @return array<string|int, mixed>
     */
    public function redactArray(array $data): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            $lower = strtolower((string) $key);
            if ($this->isSensitiveKey($lower)) {
                $out[$key] = '[REDACTED]';

                continue;
            }

            if (is_array($value)) {
                $out[$key] = $this->redactArray($value);
            } elseif (is_string($value)) {
                $out[$key] = $this->redactInlineSecrets($value);
            } else {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    private function isSensitiveKey(string $lowerKey): bool
    {
        foreach (self::SENSITIVE_KEYS as $sensitive) {
            if (str_contains($lowerKey, $sensitive)) {
                return true;
            }
        }

        return false;
    }

    private function redactInlineSecrets(string $value): string
    {
        return (string) preg_replace(
            '/\b(Bearer\s+[A-Za-z0-9\-._~+\/]+=*|sk_(?:live|test)_[A-Za-z0-9]+|rk_(?:live|test)_[A-Za-z0-9]+)\b/i',
            '[REDACTED]',
            $value
        );
    }
}
