<?php

namespace App\Support\Pdf;

use InvalidArgumentException;

class PdfNumberFormatter
{
    public static function money(string $value): string
    {
        return self::format($value, 2);
    }

    public static function quantity(string $value): string
    {
        return self::format($value, 3);
    }

    private static function format(string $value, int $scale): string
    {
        if (! preg_match('/^([+-]?)(\d+)(?:\.(\d+))?$/', $value, $matches)) {
            throw new InvalidArgumentException('A valid decimal string is required.');
        }

        $negative = $matches[1] === '-';
        $integer = $matches[2];
        $fraction = $matches[3] ?? '';
        $kept = str_pad(substr($fraction, 0, $scale), $scale, '0');
        $roundingDigit = (int) ($fraction[$scale] ?? '0');

        if ($roundingDigit >= 5) {
            $increment = '0.'.str_repeat('0', $scale - 1).'1';
            $rounded = bcadd($integer.'.'.$kept, $increment, $scale);
            [$integer, $kept] = explode('.', $rounded);
        }

        $integer = ltrim($integer, '0') ?: '0';
        $integer = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $integer);
        $isZero = $integer === '0' && trim($kept, '0') === '';

        return ($negative && ! $isZero ? '-' : '').$integer.'.'.$kept;
    }
}
