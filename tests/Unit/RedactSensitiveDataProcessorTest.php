<?php

namespace Tests\Unit;

use App\Infrastructure\Logging\RedactSensitiveDataProcessor;
use DateTimeImmutable;
use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\TestCase;

final class RedactSensitiveDataProcessorTest extends TestCase
{
    public function test_redacts_sensitive_keys_and_bearer_secrets(): void
    {
        $processor = new RedactSensitiveDataProcessor;

        $record = new LogRecord(
            datetime: new DateTimeImmutable,
            channel: 'test',
            level: Level::Info,
            message: 'Auth attempt',
            context: [
                'email' => 'cashier@zolo.test',
                'password' => 'Secret123!',
                'login_pin' => '9876',
                'nested' => [
                    'stripe_secret' => 'sk_test_123456',
                    'header' => 'Bearer abc.def.ghi',
                ],
            ],
            extra: [],
        );

        $redacted = $processor($record);

        $this->assertSame('cashier@zolo.test', $redacted->context['email']);
        $this->assertSame('[REDACTED]', $redacted->context['password']);
        $this->assertSame('[REDACTED]', $redacted->context['login_pin']);
        $this->assertSame('[REDACTED]', $redacted->context['nested']['stripe_secret']);
        $this->assertSame('[REDACTED]', $redacted->context['nested']['header']);
    }
}
