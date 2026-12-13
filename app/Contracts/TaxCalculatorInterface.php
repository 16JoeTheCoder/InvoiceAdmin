<?php

namespace App\Contracts;

use App\Enums\TrxCode;

/** PMK 131/2024 VAT maths. All amounts are 2-decimal strings computed via MoneyMath. */
interface TaxCalculatorInterface
{
    /**
     * tax_base = qty x unit_price - discount (discount is an absolute line amount).
     *
     * @return array{tax_base: string, other_tax_base: string, vat_rate: string, vat_amount: string, line_total: string}
     */
    public function calculateLine(string|int $qty, string $unitPrice, string $discount, TrxCode|string $trxCode, bool $taxable = true): array;

    /**
     * Header totals; other_tax_base / vat are computed on the summed DPP (not the sum of rounded lines).
     *
     * @param  iterable<array{qty: string|int, unit_price: string, discount?: string|null, taxable?: bool}>  $lines
     * @return array{subtotal: string, discount_total: string, dpp_tax_base: string, other_tax_base: string, vat_rate: string, vat_amount: string, grand_total: string, lines: list<array{tax_base: string, other_tax_base: string, vat_rate: string, vat_amount: string, line_total: string}>}
     */
    public function calculateInvoiceTotals(iterable $lines, TrxCode|string $trxCode): array;
}
