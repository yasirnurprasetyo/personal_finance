<?php

namespace App\Support;

class DecimalAmount
{
    private const DECIMAL_PATTERN = '/^\d{1,18}(\.\d{1,2})?$/';

    /**
     * Parse dan normalisasi nominal non-negatif berpresisi 2 desimal (NUMERIC(20,2))
     * tanpa operasi aritmatika floating-point. Mengembalikan null bila tidak valid.
     */
    public static function parse(mixed $value): ?string
    {
        if (is_int($value)) {
            if ($value < 0) {
                return null;
            }

            $raw = (string) $value;

            return preg_match(self::DECIMAL_PATTERN, $raw) === 1
                ? bcadd($raw, '0.00', 2)
                : null;
        }

        if (is_float($value)) {
            if (! is_finite($value) || $value < 0) {
                return null;
            }

            $formatted = sprintf('%.6F', $value);
            $raw = str_contains($formatted, '.')
                ? rtrim(rtrim($formatted, '0'), '.')
                : $formatted;

            return preg_match(self::DECIMAL_PATTERN, $raw) === 1
                ? bcadd($raw, '0.00', 2)
                : null;
        }

        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '' || preg_match(self::DECIMAL_PATTERN, $trimmed) !== 1) {
                return null;
            }

            return bcadd($trimmed, '0.00', 2);
        }

        return null;
    }

    public static function isPositive(string $amount): bool
    {
        return bccomp($amount, '0.00', 2) === 1;
    }

    public static function isZero(string $amount): bool
    {
        return bccomp($amount, '0.00', 2) === 0;
    }

    public static function add(string $left, string $right): string
    {
        return bcadd($left, $right, 2);
    }

    public static function equals(string $left, string $right): bool
    {
        return bccomp($left, $right, 2) === 0;
    }
}
