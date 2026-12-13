<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Exact decimal arithmetic for every financial figure (no PHP floats).
 * Inputs: numeric strings / ints / BigDecimal. Outputs: strings with fixed scale (default 2).
 * Rounding is HALF_UP, matching DJP's round(x, 2).
 */
final class MoneyMath
{
    public const SCALE = 2;

    public static function of(string|int|BigDecimal|null $value): BigDecimal
    {
        if ($value instanceof BigDecimal) {
            return $value;
        }

        $value = trim((string) ($value ?? '0'));

        return BigDecimal::of($value === '' ? '0' : $value);
    }

    public static function round(string|int|BigDecimal|null $value, int $scale = self::SCALE): string
    {
        return (string) self::of($value)->toScale($scale, RoundingMode::HalfUp);
    }

    public static function add(string|int|BigDecimal|null ...$values): string
    {
        $sum = BigDecimal::zero();
        foreach ($values as $v) {
            $sum = $sum->plus(self::of($v));
        }

        return self::round($sum);
    }

    /** @param iterable<string|int|BigDecimal|null> $values */
    public static function sum(iterable $values): string
    {
        $sum = BigDecimal::zero();
        foreach ($values as $v) {
            $sum = $sum->plus(self::of($v));
        }

        return self::round($sum);
    }

    public static function sub(string|int|BigDecimal|null $a, string|int|BigDecimal|null $b): string
    {
        return self::round(self::of($a)->minus(self::of($b)));
    }

    public static function mul(string|int|BigDecimal|null $a, string|int|BigDecimal|null $b, int $scale = self::SCALE): string
    {
        return self::round(self::of($a)->multipliedBy(self::of($b)), $scale);
    }

    public static function div(string|int|BigDecimal|null $a, string|int|BigDecimal|null $b, int $scale = self::SCALE): string
    {
        $divisor = self::of($b);
        if ($divisor->isZero()) {
            return self::round(0, $scale);
        }

        return (string) self::of($a)->dividedBy($divisor, $scale, RoundingMode::HalfUp);
    }

    /** a * numerator / denominator with a single final rounding (e.g. DPP x 11 / 12). */
    public static function ratio(string|int|BigDecimal|null $a, int|string $numerator, int|string $denominator, int $scale = self::SCALE): string
    {
        return (string) self::of($a)->multipliedBy(self::of($numerator))
            ->dividedBy(self::of($denominator), $scale, RoundingMode::HalfUp);
    }

    /** value x percent / 100, e.g. percent('1000000', '12') = '120000.00'. */
    public static function percent(string|int|BigDecimal|null $value, string|int|BigDecimal|null $percent, int $scale = self::SCALE): string
    {
        return (string) self::of($value)->multipliedBy(self::of($percent))
            ->dividedBy(100, $scale, RoundingMode::HalfUp);
    }

    public static function compare(string|int|BigDecimal|null $a, string|int|BigDecimal|null $b): int
    {
        return self::of($a)->compareTo(self::of($b));
    }

    public static function eq(string|int|BigDecimal|null $a, string|int|BigDecimal|null $b): bool
    {
        return self::compare($a, $b) === 0;
    }

    public static function gt(string|int|BigDecimal|null $a, string|int|BigDecimal|null $b): bool
    {
        return self::compare($a, $b) > 0;
    }

    public static function lt(string|int|BigDecimal|null $a, string|int|BigDecimal|null $b): bool
    {
        return self::compare($a, $b) < 0;
    }

    public static function isZero(string|int|BigDecimal|null $a): bool
    {
        return self::of($a)->isZero();
    }

    public static function neg(string|int|BigDecimal|null $a): string
    {
        return self::round(self::of($a)->negated());
    }

    public static function abs(string|int|BigDecimal|null $a): string
    {
        return self::round(self::of($a)->abs());
    }

    public static function max(string|int|BigDecimal|null $a, string|int|BigDecimal|null $b): string
    {
        return self::gt($a, $b) ? self::round($a) : self::round($b);
    }

    /**
     * Split $total across $weights proportionally; the rounding remainder goes to the largest weight
     * so the parts always sum exactly to $total.
     *
     * @param  array<array-key, string|int|BigDecimal>  $weights
     * @return array<array-key, string>
     */
    public static function allocate(string|int|BigDecimal|null $total, array $weights): array
    {
        $total = self::of($total);
        $weightSum = BigDecimal::zero();
        foreach ($weights as $w) {
            $weightSum = $weightSum->plus(self::of($w));
        }
        if ($weights === [] || $weightSum->isZero()) {
            return array_map(fn () => self::round(0), $weights);
        }

        $parts = [];
        $allocated = BigDecimal::zero();
        $largestKey = array_key_first($weights);
        foreach ($weights as $key => $w) {
            if (self::of($w)->isGreaterThan(self::of($weights[$largestKey]))) {
                $largestKey = $key;
            }
            $part = $total->multipliedBy(self::of($w))->dividedBy($weightSum, self::SCALE, RoundingMode::HalfUp);
            $parts[$key] = $part;
            $allocated = $allocated->plus($part);
        }
        $parts[$largestKey] = $parts[$largestKey]->plus($total->minus($allocated));

        return array_map(fn (BigDecimal $p) => self::round($p), $parts);
    }

    /** Indonesian display format: Rp 1.250.000 (decimals shown only when non-zero, or when $decimals = true). */
    public static function idr(string|int|BigDecimal|null $value, bool $decimals = false, bool $symbol = true): string
    {
        $v = self::of($value)->toScale(2, RoundingMode::HalfUp);
        $negative = $v->isNegative();
        [$int, $frac] = explode('.', (string) $v->abs());
        $formatted = strrev(implode('.', str_split(strrev($int), 3)));
        if ($decimals || $frac !== '00') {
            $formatted .= ','.$frac;
        }

        return ($negative ? '-' : '').($symbol ? 'Rp '.$formatted : $formatted);
    }

    /** Plain 2-decimal string for XML / CSV (e.g. 9166666.67). */
    public static function plain(string|int|BigDecimal|null $value): string
    {
        return self::round($value);
    }
}
