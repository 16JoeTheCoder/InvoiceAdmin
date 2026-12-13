<?php

namespace App\Services;

use App\Contracts\TaxCalculatorInterface;
use App\Enums\TrxCode;
use App\Support\MoneyMath as M;

/**
 * PMK 131/2024 + PER-12/PJ/2026:
 *  04: other_tax_base = round(DPP x 11/12, 2); VAT = round(other_tax_base x 12%, 2)  (effective 11%)
 *  01: other_tax_base = DPP;                    VAT = round(DPP x 12%, 2)
 *  08: VAT = 0
 */
class TaxCalculatorService implements TaxCalculatorInterface
{
    public const VAT_RATE = '12';

    public function calculateLine(string|int $qty, string $unitPrice, string $discount, TrxCode|string $trxCode, bool $taxable = true): array
    {
        $taxBase = M::sub(M::mul($unitPrice, (string) $qty), $discount ?: '0');
        [$other, $vat] = $this->vatFor($taxBase, $trxCode, $taxable);

        return [
            'tax_base' => $taxBase,
            'other_tax_base' => $other,
            'vat_rate' => $this->rateFor($trxCode, $taxable),
            'vat_amount' => $vat,
            'line_total' => $taxBase,
        ];
    }

    public function calculateInvoiceTotals(iterable $lines, TrxCode|string $trxCode): array
    {
        $gross = [];
        $discounts = [];
        $taxableBase = [];
        $computed = [];
        foreach ($lines as $line) {
            $taxable = (bool) ($line['taxable'] ?? true);
            $discount = (string) ($line['discount'] ?? '0') ?: '0';
            $row = $this->calculateLine($line['qty'], (string) $line['unit_price'], $discount, $trxCode, $taxable);
            $computed[] = $row;
            $gross[] = M::mul((string) $line['unit_price'], (string) $line['qty']);
            $discounts[] = $discount;
            if ($taxable) {
                $taxableBase[] = $row['tax_base'];
            }
        }

        $subtotal = M::sum($gross);
        $discountTotal = M::sum($discounts);
        $dpp = M::sub($subtotal, $discountTotal);
        [$other, $vat] = $this->vatFor(M::sum($taxableBase), $trxCode, true);

        return [
            'subtotal' => $subtotal,
            'discount_total' => $discountTotal,
            'dpp_tax_base' => $dpp,
            'other_tax_base' => $other,
            'vat_rate' => $this->rateFor($trxCode, true),
            'vat_amount' => $vat,
            'grand_total' => M::add($dpp, $vat),
            'lines' => $computed,
        ];
    }

    /** @return array{0: string, 1: string} [other_tax_base, vat_amount] */
    protected function vatFor(string $taxBase, TrxCode|string $trxCode, bool $taxable): array
    {
        $code = $trxCode instanceof TrxCode ? $trxCode : TrxCode::from($trxCode);
        if (! $taxable || $code === TrxCode::Exempt) {
            return [$code === TrxCode::Standard ? M::ratio($taxBase, 11, 12) : M::round($taxBase), M::round(0)];
        }
        $other = $code === TrxCode::Standard ? M::ratio($taxBase, 11, 12) : M::round($taxBase);

        return [$other, M::percent($other, self::VAT_RATE)];
    }

    protected function rateFor(TrxCode|string $trxCode, bool $taxable): string
    {
        $code = $trxCode instanceof TrxCode ? $trxCode : TrxCode::from($trxCode);

        return (! $taxable || $code === TrxCode::Exempt) ? '0.00' : M::round(self::VAT_RATE);
    }
}
