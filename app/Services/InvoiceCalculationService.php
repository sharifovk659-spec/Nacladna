<?php

namespace App\Services;

/**
 * Pure arithmetic for invoice totals and debts.
 *
 * All inputs/outputs are decimal strings with 2 fractional digits.
 * No float. No DB calls. Deterministic and side-effect free.
 */
class InvoiceCalculationService
{
    public const SCALE = 2;

    /** Apply a payment amount to an invoice's (paid, total) pair. Returns [new_paid, new_debt, new_status]. */
    public static function applyPayment(string $total, string $paidBefore, string $amount): array
    {
        $total     = self::normalize($total);
        $paidBefore = self::normalize($paidBefore);
        $amount    = self::normalize($amount);

        $newPaid = bcadd($paidBefore, $amount, self::SCALE);
        $newDebt = bcsub($total, $newPaid, self::SCALE);
        if (bccomp($newDebt, '0', self::SCALE) < 0) {
            $newDebt = '0.00';
        }

        $status = match (true) {
            bccomp($newDebt, '0', self::SCALE) <= 0 => 'paid',
            bccomp($newPaid, '0', self::SCALE) > 0  => 'partial',
            default                                 => 'unpaid',
        };

        return [$newPaid, $newDebt, $status];
    }

    /** True when `amount` strictly exceeds `maxDebt`. */
    public static function isOverpayment(string $amount, string $maxDebt): bool
    {
        return bccomp(self::normalize($amount), self::normalize($maxDebt), self::SCALE) > 0;
    }

    /** True when `amount` is zero or negative. */
    public static function isNonPositive(string $amount): bool
    {
        return bccomp(self::normalize($amount), '0', self::SCALE) <= 0;
    }

    /** Normalise any numeric-like scalar into a fixed-scale decimal string. */
    public static function normalize(mixed $v): string
    {
        if (is_string($v)) {
            $v = trim(str_replace([' ', ','], ['', '.'], $v));
            if ($v === '' || !preg_match('/^-?\d+(\.\d+)?$/', $v)) {
                return '0.00';
            }
            return bcadd($v, '0', self::SCALE);
        }
        if (is_int($v) || is_float($v)) {
            return number_format((float)$v, self::SCALE, '.', '');
        }
        return '0.00';
    }
}
