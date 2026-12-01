<?php

namespace App\Domain\Finance\Support;

use InvalidArgumentException;

/**
 * Fixed-precision decimal monetary calculator backed by ext-bcmath.
 * Avoids IEEE-754 floating-point drift across order, tax, and register totals.
 */
final class Money
{
    private const int INTERNAL_SCALE = 6;

    public static function normalize(int|float|string|null $value, int $scale = 2): string
    {
        if ($value === null || $value === '') {
            return self::formatZero($scale);
        }

        $str = trim((string) $value);
        if (! is_numeric($str)) {
            throw new InvalidArgumentException("Invalid monetary amount: {$str}");
        }

        return self::round($str, $scale);
    }

    public static function add(int|float|string $a, int|float|string $b, int $scale = 2): string
    {
        $sum = bcadd(self::toInternal($a), self::toInternal($b), self::INTERNAL_SCALE);

        return self::round($sum, $scale);
    }

    public static function sub(int|float|string $a, int|float|string $b, int $scale = 2): string
    {
        $diff = bcsub(self::toInternal($a), self::toInternal($b), self::INTERNAL_SCALE);

        return self::round($diff, $scale);
    }

    public static function mul(int|float|string $a, int|float|string $b, int $scale = 2): string
    {
        $prod = bcmul(self::toInternal($a), self::toInternal($b), self::INTERNAL_SCALE);

        return self::round($prod, $scale);
    }

    public static function div(int|float|string $a, int|float|string $b, int $scale = 2): string
    {
        $divisor = self::toInternal($b);
        if (bccomp($divisor, '0', self::INTERNAL_SCALE) === 0) {
            throw new InvalidArgumentException('Division by zero in monetary calculation.');
        }

        $quot = bcdiv(self::toInternal($a), $divisor, self::INTERNAL_SCALE);

        return self::round($quot, $scale);
    }

    public static function percentage(int|float|string $amount, int|float|string $percent, int $scale = 2): string
    {
        $raw = bcmul(self::toInternal($amount), bcdiv(self::toInternal($percent), '100', self::INTERNAL_SCALE), self::INTERNAL_SCALE);

        return self::round($raw, $scale);
    }

    public static function compare(int|float|string $a, int|float|string $b, int $scale = 2): int
    {
        return bccomp(self::normalize($a, $scale), self::normalize($b, $scale), $scale);
    }

    public static function equals(int|float|string $a, int|float|string $b, int $scale = 2): bool
    {
        return self::compare($a, $b, $scale) === 0;
    }

    public static function round(string $value, int $scale = 2): string
    {
        if ($scale < 0) {
            throw new InvalidArgumentException('Scale must be non-negative.');
        }

        $str = self::toInternal($value);
        $negative = str_starts_with($str, '-');
        if ($negative) {
            $str = substr($str, 1);
        }

        $half = '0.'.str_repeat('0', $scale).'5';
        $adjusted = bcadd($str, $half, self::INTERNAL_SCALE);
        $dotPos = strpos($adjusted, '.');
        if ($dotPos === false) {
            $rounded = $scale > 0 ? $adjusted.'.'.str_repeat('0', $scale) : $adjusted;
        } else {
            $intPart = substr($adjusted, 0, $dotPos);
            $fracPart = substr($adjusted, $dotPos + 1, $scale);
            $fracPart = str_pad($fracPart, $scale, '0');
            $rounded = $scale > 0 ? $intPart.'.'.$fracPart : $intPart;
        }

        if ($negative && bccomp($rounded, '0', $scale) !== 0) {
            return '-'.$rounded;
        }

        return $rounded;
    }

    private static function toInternal(int|float|string $value): string
    {
        $str = trim((string) $value);
        if (! is_numeric($str)) {
            throw new InvalidArgumentException("Invalid numeric value: {$str}");
        }

        return bcadd($str, '0', self::INTERNAL_SCALE);
    }

    private static function formatZero(int $scale): string
    {
        return $scale > 0 ? '0.'.str_repeat('0', $scale) : '0';
    }
}
