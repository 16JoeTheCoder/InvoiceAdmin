<?php

namespace Tests\Unit;

use App\Services\PricingEngine;
use App\Services\TaxCalculatorService;
use PHPUnit\Framework\TestCase;

class PricingEngineTest extends TestCase
{
    private function engine(): PricingEngine
    {
        return new PricingEngine(new TaxCalculatorService);
    }

    private function sample(): array
    {
        return [['qty' => 2, 'unit_price' => '2950450']];
    }

    public function test_sample_invoice_with_ten_percent_discount(): void
    {
        $r = $this->engine()->price($this->sample(), ['trx_code' => '04', 'invoice_discount_type' => 'percent', 'invoice_discount_value' => '10']);

        $this->assertSame('5900900.00', $r['subtotal']);
        $this->assertSame('590090.00', $r['discount_total']);
        $this->assertSame('5310810.00', $r['dpp_tax_base']);
        $this->assertSame('4868242.50', $r['other_tax_base']);
        $this->assertSame('584189.10', $r['vat_amount']);
        $this->assertSame('5894999.10', $r['grand_total']);
        $this->assertSame('0.00', $r['rounding_adjustment']);
    }

    public function test_final_price_moves_the_discount_not_the_list_price(): void
    {
        $r = $this->engine()->price($this->sample(), ['trx_code' => '04', 'target_total' => '5895000']);

        $this->assertSame('2950450.00', $r['lines'][0]['unit_price']);
        $this->assertSame('5310811.00', $r['dpp_tax_base']);
        $this->assertSame('4868243.42', $r['other_tax_base']);
        $this->assertSame('584189.21', $r['vat_amount']);
        $this->assertSame('5895000.21', $r['exact_total']);
        $this->assertSame('-0.21', $r['rounding_adjustment']);
        $this->assertSame('5895000.00', $r['grand_total']);
        $this->assertSame('590089.00', $r['discount_total']);
        $this->assertSame([], $r['warnings']);
    }

    public function test_invoice_discount_is_spread_over_lines(): void
    {
        $r = $this->engine()->price([
            ['qty' => 1, 'unit_price' => '300000'],
            ['qty' => 1, 'unit_price' => '100000'],
        ], ['trx_code' => '04', 'invoice_discount_type' => 'amount', 'invoice_discount_value' => '40000']);

        $this->assertSame('30000.00', $r['lines'][0]['invoice_discount_share']);
        $this->assertSame('10000.00', $r['lines'][1]['invoice_discount_share']);
        $this->assertSame('360000.00', $r['dpp_tax_base']);
    }

    public function test_line_discount_percent_and_code_01(): void
    {
        $r = $this->engine()->price([['qty' => 4, 'unit_price' => '250000', 'discount_percent' => '5']], ['trx_code' => '01']);

        $this->assertSame('50000.00', $r['lines'][0]['line_discount']);
        $this->assertSame('950000.00', $r['dpp_tax_base']);
        $this->assertSame('114000.00', $r['vat_amount']);
        $this->assertSame('1064000.00', $r['grand_total']);
    }

    public function test_prices_that_include_ppn_land_on_the_inclusive_total(): void
    {
        $r = $this->engine()->price([['qty' => 2, 'unit_price' => '1110000']], ['trx_code' => '04', 'price_includes_tax' => true]);

        $this->assertSame('1000000.00', $r['lines'][0]['unit_price']);
        $this->assertSame('2220000.00', $r['grand_total']);
        $this->assertTrue(abs((float) $r['rounding_adjustment']) < 1);
    }

    public function test_rounding_only_touches_the_commercial_total(): void
    {
        $r = $this->engine()->price($this->sample(), [
            'trx_code' => '04', 'invoice_discount_type' => 'percent', 'invoice_discount_value' => '10',
            'rounding_step' => '1000', 'rounding_mode' => 'down',
        ]);

        $this->assertSame('584189.10', $r['vat_amount']);
        $this->assertSame('5894000.00', $r['grand_total']);
        $this->assertSame('-999.10', $r['rounding_adjustment']);
    }

    public function test_exempt_code_has_no_ppn(): void
    {
        $r = $this->engine()->price([['qty' => 1, 'unit_price' => '500000']], ['trx_code' => '08']);

        $this->assertSame('0.00', $r['vat_amount']);
        $this->assertSame('500000.00', $r['grand_total']);
    }

    public function test_warnings_are_soft(): void
    {
        $engine = $this->engine();

        $above = $engine->price($this->sample(), ['trx_code' => '04', 'target_total' => '9000000']);
        $this->assertSame('target_above_list', $above['warnings'][0]['code']);
        $this->assertSame('0.00', $above['discount_total']);

        $cost = $engine->price([['qty' => 1, 'unit_price' => '100000', 'cost' => '95000', 'discount_percent' => '10']], ['trx_code' => '04', 'max_discount_percent' => '5']);
        $codes = array_column($cost['warnings'], 'code');
        $this->assertContains('below_cost', $codes);
        $this->assertContains('discount_over_limit', $codes);
    }

    public function test_round_to_steps(): void
    {
        $this->assertSame('1235.00', PricingEngine::roundTo('1234.50', '1', 'half_up'));
        $this->assertSame('1200.00', PricingEngine::roundTo('1249.99', '100', 'half_up'));
        $this->assertSame('2000.00', PricingEngine::roundTo('1000.01', '1000', 'up'));
    }
}
