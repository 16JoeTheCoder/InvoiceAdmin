<?php

namespace App\Services;

use App\Contracts\TaxCalculatorInterface;
use App\Enums\TrxCode;
use App\Support\MoneyMath as M;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * One pricing pipeline for the invoice form, the PDF and the books.
 *
 *  1. Prices that include PPN are turned into DPP prices (÷1.11 for code 04, ÷1.12 for 01).
 *  2. Line discount (% or Rp), then the invoice discount (% or Rp) is spread over the lines,
 *     because the Faktur carries discounts per line.
 *  3. A typed final price (target) moves the invoice discount: the solver picks the whole-rupiah DPP
 *     whose DPP + PPN lands closest to the target. The list price never changes.
 *  4. Rounding touches only the commercial total (rounding_adjustment), never DPP or PPN.
 */
class PricingEngine
{
    public const MODES = ['half_up', 'down', 'up'];

    public const STEPS = ['0.01', '1', '100', '1000'];

    public function __construct(protected TaxCalculatorInterface $tax) {}

    /** PPN as a share of DPP: 0.11 for 04, 0.12 for 01, 0 for 08 or untaxed. */
    public static function effectiveRate(TrxCode|string $code, bool $taxable = true): string
    {
        $code = $code instanceof TrxCode ? $code : TrxCode::from($code);

        return match (true) {
            ! $taxable, $code === TrxCode::Exempt => '0',
            $code === TrxCode::Full => '0.12',
            default => '0.11',
        };
    }

    /**
     * @param  list<array{qty: int|string, unit_price: string|int, discount_percent?: string|int|null, line_discount?: string|int|null, taxable?: bool, cost?: string|null}>  $lines
     * @param  array{trx_code?: TrxCode|string, invoice_discount_type?: ?string, invoice_discount_value?: string|int|null, target_total?: string|int|null, price_includes_tax?: bool, rounding_step?: ?string, rounding_mode?: ?string, max_discount_percent?: string|int|null}  $opts
     * @return array{lines: list<array<string, mixed>>, subtotal: string, line_discount_total: string, invoice_discount: string, discount_total: string, dpp_tax_base: string, other_tax_base: string, vat_rate: string, vat_amount: string, exact_total: string, rounding_adjustment: string, grand_total: string, discount_percent: string, warnings: list<array{code: string, level: string, message: string}>}
     */
    public function price(array $lines, array $opts = []): array
    {
        $code = $opts['trx_code'] ?? TrxCode::Standard;
        $code = $code instanceof TrxCode ? $code : TrxCode::from((string) $code);
        $inclusive = (bool) ($opts['price_includes_tax'] ?? false);
        $warnings = [];

        // 1–2. Net each line before the invoice discount.
        $rows = [];
        foreach (array_values($lines) as $i => $line) {
            $qty = (int) ($line['qty'] ?? 0);
            $taxable = (bool) ($line['taxable'] ?? true);
            $factor = M::add('1', self::effectiveRate($code, $taxable));
            $entered = M::round($line['unit_price'] ?? 0);
            $unit = $inclusive ? M::div($entered, $factor) : $entered;
            $gross = M::mul($unit, (string) $qty);
            $pct = self::num($line['discount_percent'] ?? null);
            $lineDiscount = $pct !== null
                ? M::percent($gross, $pct)
                : M::round(self::num($line['line_discount'] ?? null) ?? '0');
            if ($inclusive && $pct === null) {
                $lineDiscount = M::div($lineDiscount, $factor);
            }
            if (M::gt($lineDiscount, $gross)) {
                $warnings[] = self::warn('line_discount_too_big', 'danger', 'Line '.($i + 1).': discount is larger than the line.');
                $lineDiscount = $gross;
            }
            $rows[] = [
                'qty' => $qty,
                'entered_unit_price' => $entered,
                'unit_price' => $unit,
                'gross' => $gross,
                'discount_percent' => $pct,
                'line_discount' => $lineDiscount,
                'after' => M::sub($gross, $lineDiscount),
                'taxable' => $taxable,
                'factor' => $factor,
                'cost' => self::num($line['cost'] ?? null),
            ];
        }

        $subtotal = M::sum(array_column($rows, 'gross'));
        $afterLines = M::sum(array_column($rows, 'after'));

        // Invoice-level discount as typed.
        $type = $opts['invoice_discount_type'] ?? null;
        $value = self::num($opts['invoice_discount_value'] ?? null);
        $invoiceDiscount = match (true) {
            $value === null || $type === null => '0.00',
            $type === 'percent' => M::percent($afterLines, $value),
            $inclusive => M::div($value, self::blendedFactor($rows)),
            default => M::round($value),
        };

        // Inclusive prices: the payable is what the customer saw (inclusive figures), so aim for it.
        $target = self::num($opts['target_total'] ?? null);
        if ($target === null && $inclusive && $rows !== []) {
            $incl = '0';
            foreach ($rows as $r) {
                $incl = M::add($incl, M::mul($r['after'], $r['factor']));
            }
            $typed = $value === null || $type === null ? '0' : $value;
            $target = M::sub(M::round($incl), $type === 'percent' ? M::percent(M::round($incl), $typed) : $typed);
            $target = M::round($target, 0);
        }

        if (M::gt($invoiceDiscount, $afterLines)) {
            $warnings[] = self::warn('discount_too_big', 'danger', 'The invoice discount is larger than the lines.');
            $invoiceDiscount = $afterLines;
        }

        // 3. Final price drives the discount.
        $hitTarget = false;
        if ($target !== null && $rows !== []) {
            [$invoiceDiscount, $solveWarning] = $this->solve($rows, $code, $afterLines, $target);
            $hitTarget = $solveWarning === null;
            if ($solveWarning) {
                $warnings[] = $solveWarning;
            }
        }

        $computed = $this->compute($rows, $code, $invoiceDiscount);
        $exact = $computed['grand_total'];

        // 4. Rounding on the commercial total only.
        $grand = $hitTarget
            ? M::round($target)
            : self::roundTo($exact, $opts['rounding_step'] ?? '0.01', $opts['rounding_mode'] ?? 'half_up');
        $adjustment = M::sub($grand, $exact);
        if ($hitTarget && ! M::lt(M::abs($adjustment), '1')) {
            $warnings[] = self::warn('rounding_large', 'warning', 'Reaching this final price needs '.M::idr($adjustment, true).' of rounding.');
        }

        $discountTotal = $computed['discount_total'];
        $discountPercent = M::isZero($subtotal) ? '0.00' : M::round(M::of($discountTotal)->multipliedBy(100)->dividedBy(M::of($subtotal), 2, RoundingMode::HalfUp));
        $max = self::num($opts['max_discount_percent'] ?? null);
        if ($max !== null && M::gt($discountPercent, $max)) {
            $warnings[] = self::warn('discount_over_limit', 'warning', "Total discount is {$discountPercent}%, above your {$max}% limit.");
        }

        $outLines = [];
        foreach ($rows as $i => $r) {
            $share = $computed['shares'][$i];
            $net = M::sub($r['after'], $share);
            if ($r['cost'] !== null && $r['qty'] > 0 && M::lt(M::div($net, (string) $r['qty']), $r['cost'])) {
                $warnings[] = self::warn('below_cost', 'warning', 'Line '.($i + 1).' sells below cost after discount.');
            }
            $outLines[] = [
                'qty' => $r['qty'],
                'unit_price' => $r['unit_price'],
                'entered_unit_price' => $r['entered_unit_price'],
                'discount_percent' => $r['discount_percent'],
                'line_discount' => M::round($r['line_discount']),
                'invoice_discount_share' => $share,
                'discount' => M::add($r['line_discount'], $share),
            ] + $computed['tax_lines'][$i];
        }

        return [
            'lines' => $outLines,
            'subtotal' => $subtotal,
            'line_discount_total' => M::sum(array_column($rows, 'line_discount')),
            'invoice_discount' => M::round($invoiceDiscount),
            'discount_total' => $discountTotal,
            'dpp_tax_base' => $computed['dpp_tax_base'],
            'other_tax_base' => $computed['other_tax_base'],
            'vat_rate' => $computed['vat_rate'],
            'vat_amount' => $computed['vat_amount'],
            'exact_total' => $exact,
            'rounding_adjustment' => $adjustment,
            'grand_total' => $grand,
            'discount_percent' => $discountPercent,
            'warnings' => $warnings,
        ];
    }

    public static function roundTo(string $value, ?string $step, ?string $mode): string
    {
        $step = in_array($step, self::STEPS, true) ? $step : '0.01';
        $mode = match ($mode) {
            'down' => RoundingMode::Down,
            'up' => RoundingMode::Up,
            default => RoundingMode::HalfUp,
        };
        $stepD = BigDecimal::of($step);

        return M::round(M::of($value)->dividedBy($stepD, 0, $mode)->multipliedBy($stepD));
    }

    /** @return array{0: string, 1: ?array{code: string, level: string, message: string}} [invoice discount, warning] */
    protected function solve(array $rows, TrxCode $code, string $afterLines, string $target): array
    {
        $full = $this->compute($rows, $code, '0')['grand_total'];
        if (M::gt($target, $full)) {
            return ['0.00', self::warn('target_above_list', 'warning', 'Final price is above the list total ('.M::idr($full, true).'). Raise the unit price instead.')];
        }

        // Effective PPN share of DPP for this mix of lines.
        $taxableAfter = '0';
        foreach ($rows as $r) {
            if ($r['taxable']) {
                $taxableAfter = M::add($taxableAfter, $r['after']);
            }
        }
        $share = M::isZero($afterLines) ? '0' : M::of($taxableAfter)->dividedBy(M::of($afterLines), 10, RoundingMode::HalfUp);
        $factor = M::of('1')->plus(M::of(self::effectiveRate($code))->multipliedBy($share));
        $guess = M::of($target)->dividedBy($factor, 0, RoundingMode::Down);

        $best = null;
        for ($d = -2; $d <= 3; $d++) {
            $dpp = $guess->plus($d);
            if ($dpp->isNegative() || $dpp->isGreaterThan(M::of($afterLines))) {
                continue;
            }
            $discount = M::sub($afterLines, $dpp);
            $total = $this->compute($rows, $code, $discount)['grand_total'];
            $gap = M::of($total)->minus(M::of($target))->abs();
            if ($best === null || $gap->isLessThan($best[1]) || ($gap->isEqualTo($best[1]) && M::lt($total, $target))) {
                $best = [$discount, $gap];
            }
        }

        if ($best === null) {
            return ['0.00', self::warn('target_unreachable', 'danger', 'This final price cannot be reached with these lines.')];
        }

        return [M::round($best[0]), null];
    }

    /** @return array{shares: list<string>, tax_lines: list<array<string, string>>, discount_total: string, dpp_tax_base: string, other_tax_base: string, vat_rate: string, vat_amount: string, grand_total: string} */
    protected function compute(array $rows, TrxCode $code, string $invoiceDiscount): array
    {
        $shares = $rows === [] ? [] : array_values(M::allocate($invoiceDiscount, array_column($rows, 'after')));
        $totals = $this->tax->calculateInvoiceTotals(array_map(fn ($r, $i) => [
            'qty' => $r['qty'],
            'unit_price' => $r['unit_price'],
            'discount' => M::add($r['line_discount'], $shares[$i]),
            'taxable' => $r['taxable'],
        ], $rows, array_keys($rows)), $code);

        return [
            'shares' => $shares,
            'tax_lines' => $totals['lines'],
            'discount_total' => $totals['discount_total'],
            'dpp_tax_base' => $totals['dpp_tax_base'],
            'other_tax_base' => $totals['other_tax_base'],
            'vat_rate' => $totals['vat_rate'],
            'vat_amount' => $totals['vat_amount'],
            'grand_total' => $totals['grand_total'],
        ];
    }

    protected static function blendedFactor(array $rows): string
    {
        $after = M::sum(array_column($rows, 'after'));
        if (M::isZero($after)) {
            return '1';
        }
        $incl = '0';
        foreach ($rows as $r) {
            $incl = M::add($incl, M::mul($r['after'], $r['factor']));
        }

        return (string) M::of($incl)->dividedBy(M::of($after), 10, RoundingMode::HalfUp);
    }

    protected static function num(mixed $value): ?string
    {
        if ($value === null || $value === '' || ! is_numeric(str_replace(',', '.', (string) $value))) {
            return null;
        }

        return str_replace(',', '.', (string) $value);
    }

    /** @return array{code: string, level: string, message: string} */
    protected static function warn(string $code, string $level, string $message): array
    {
        return ['code' => $code, 'level' => $level, 'message' => $message];
    }
}
