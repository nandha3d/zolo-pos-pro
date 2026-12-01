<?php

namespace Tests\Unit;

use App\Domain\Finance\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    public function test_fixed_precision_arithmetic_avoids_float_drift(): void
    {
        $this->assertSame('0.30', Money::add('0.10', '0.20'));
        $this->assertSame('19.99', Money::sub('20.00', '0.01'));
        $this->assertSame('33.34', Money::mul('11.113', '3'));
        $this->assertSame('33.33', Money::div('100.00', '3'));
        $this->assertSame('18.00', Money::percentage('200.00', '9'));
        $this->assertTrue(Money::equals('10.00', '10.000'));
    }

    public function test_division_by_zero_throws_exception(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::div('10.00', '0');
    }
}
